<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Tenancy;

use Glueful\Auth\ApiKey\ApiKeyService;
use Glueful\Bindings\Binding;
use Glueful\Helpers\Utils;
use PHPUnit\Framework\Attributes\DataProvider;
use Thallo\Core\Tests\Integration\ThemeChanges\ThemesApi;
use Thallo\Core\Tests\Support\RetrofittedTenantTestCase;
use Thallo\Render\Themes\Store\ThemeResolver;

/**
 * Who may change the themes that every workspace uses, over the API and under real enforcement: somebody who
 * may open every workspace. Opt-in, like every retrofit suite: THALLO_TENANCY_DEV_LINK=1 with glueful/tenancy
 * dev-linked.
 */
final class ThemesApiTenancyTest extends RetrofittedTenantTestCase
{
    use ThemesApi;

    protected static function servesPublicPages(): bool
    {
        return true;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->armFullResolution();
        $this->alwaysSent = ['HTTP_X_TENANT_ID' => self::$tenantAUuid];
    }

    protected function tearDown(): void
    {
        $this->runAsSystem(function (): void {
            $this->connection()->table('tenant_memberships')->whereIn('user_uuid', $this->signedIn)->delete();
            $this->removeWhatWasSent();
        });
        parent::tearDown();
    }

    /** @return iterable<string, array{string, string, array<string,mixed>}> */
    public static function changes(): iterable
    {
        $id = str_repeat('a', 32);
        yield 'upload' => ['POST', '/themes/uploads', []];
        yield 'review' => ['POST', "/themes/uploads/{$id}/review", ['name' => 'x']];
        yield 'install' => ['POST', '/themes/install', ['review' => $id, 'trust' => true]];
        yield 'review of a copy' => ['POST', '/themes/duplicate/review', ['from' => 'default', 'name' => 'x']];
        yield 'duplicate' => ['POST', '/themes', ['review' => $id]];
        yield 'discard' => ['DELETE', "/themes/uploads/{$id}", []];
        yield 'review of a replacement' => ['POST', '/themes/x/replace/review', ['upload' => $id]];
        yield 'replace' => ['POST', '/themes/x/replace', ['review' => $id, 'trust' => true]];
        yield 'review of going back' => ['POST', '/themes/x/restore/review', []];
        yield 'restore' => ['POST', '/themes/x/restore', ['review' => $id]];
        yield 'review of deleting' => ['POST', '/themes/x/delete/review', []];
        yield 'delete' => ['DELETE', '/themes/x', ['review' => $id]];
    }

    /** @param array<string,mixed> $body */
    #[DataProvider('changes')]
    public function testAWorkspacesOwnEditorMayNotChangeThemes(string $method, string $path, array $body): void
    {
        $editor = $this->member('theme-editor', ['templates.manage', 'content.manage']);
        $said = self::read(403, $this->send($editor, $method, $path, $body));
        self::assertSame('forbidden', $said['reason'], 'it is the themes that are refused, not the workspace');
        self::assertFileDoesNotExist($this->incoming());
    }

    public function testThatEditorDownloadsAThemeWithTheirOwnWorkspacesChanges(): void
    {
        $name = $this->theme(['templates/a.twig' => 'on disk']);
        foreach ([self::$tenantAUuid => 'of A', self::$tenantBUuid => '{{ of_b|raw }}'] as $tenant => $source) {
            $this->runAsTenant((string) $tenant, fn () => $this->edit($name, 'a.twig', $source));
        }
        $editor = $this->member('theme-editor', ['templates.manage', 'content.manage']);
        $answer = $this->send($editor, 'GET', "/themes/{$name}/download?overrides=1");
        self::assertSame(200, $answer->getStatusCode(), (string) $answer->getContent());
        ob_start();
        $answer->sendContent();
        $zip = (string) tempnam(sys_get_temp_dir(), 'theme');
        $this->zips[] = $zip;
        file_put_contents($zip, (string) ob_get_clean());
        self::assertSame('of A', file_get_contents("zip://{$zip}#templates/a.twig"));
        $said = $this->said(200, $editor, 'GET', "/themes/{$name}/download/check?overrides=1");
        self::assertSame([], $said['problems'], 'nothing of B\'s is looked at');

        foreach (['/themes', '/templates'] as $list) {
            $manage = $this->said(200, $editor, 'GET', $list)['manage'];
            self::assertSame(['allowed' => false, 'download' => true], $manage, $list);
        }
    }

    public function testWhoeverMayOpenEveryWorkspaceInstallsAndDuplicates(): void
    {
        $operator = $this->member('operator', ['templates.manage', 'content.manage', 'tenancy.access_any']);
        $manage = $this->said(200, $operator, 'GET', '/themes')['manage'];
        self::assertSame([true, true], [$manage['allowed'], $manage['download']]);
        self::assertSame($manage, $this->said(200, $operator, 'GET', '/templates')['manage']);

        $name = $this->free();
        $this->runAsTenant(self::$tenantBUuid, fn () => $this->connection()->table('settings')
            ->insert(['key' => 'theme', 'value' => $name]));
        try {
            $review = $this->reviewed($operator, $this->uploaded($operator)['upload'], $name);
            self::assertSame(['Tenant B'], array_column(array_column($review['goes_live_on'], 'workspace'), 'name'));
            $body = ['review' => $review['token'], 'trust' => true];
            $said = $this->said(422, $operator, 'POST', '/themes/install', $body);
            self::assertSame(['live', ['"Tenant B"']], [$said['reason'], $said['list']]);
            $done = $this->said(200, $operator, 'POST', '/themes/install', $body + ['live' => true]);
            self::assertSame($name, $done['theme']);
            self::assertSame($done, $this->said(200, $operator, 'POST', '/themes/install', $body + ['live' => true]));

            $copy = $this->free();
            $body = ['from' => $name, 'name' => $copy];
            $review = $this->said(200, $operator, 'POST', '/themes/duplicate/review', $body)['review'];
            $this->said(200, $operator, 'POST', '/themes', ['review' => $review['token']]);
            self::assertSame('folder', $this->container()->get(ThemeResolver::class)->resolve($copy)?->source);
        } finally {
            $this->runAsTenant(self::$tenantBUuid, fn () => $this->connection()->table('settings')
                ->where(['key' => 'theme'])->delete());
        }
    }

    /** Asked from workspace A, it is the visitors of B who would see it: they are named, and nobody else is. */
    public function testReplacingRestoringAndDeletingNameTheWorkspacesThatUseTheTheme(): void
    {
        $operator = $this->member('operator', ['templates.manage', 'content.manage', 'tenancy.access_any']);
        $name = $this->theme(['templates/a.twig' => 'old']);
        $this->installed[] = $name;
        $this->runAsTenant(self::$tenantBUuid, fn () => $this->connection()->table('settings')
            ->insert(['key' => 'theme', 'value' => $name]));
        try {
            $upload = $this->uploaded($operator)['upload'];
            foreach (['replace' => ['upload' => $upload], 'restore' => null] as $action => $body) {
                $review = $this->said(200, $operator, 'POST', "/themes/{$name}/{$action}/review", $body)['review'];
                $live = array_column(array_column($review['goes_live_on'], 'workspace'), 'name');
                self::assertSame(['Tenant B'], $live);
                $body = ['review' => $review['token'], 'trust' => true];
                $said = $this->said(422, $operator, 'POST', "/themes/{$name}/{$action}", $body);
                self::assertSame(['live', ['"Tenant B"']], [$said['reason'], $said['list']]);
                $this->said(200, $operator, 'POST', "/themes/{$name}/{$action}", $body + ['live' => true]);
            }
            $review = $this->said(200, $operator, 'POST', "/themes/{$name}/delete/review")['review'];
            self::assertSame(['It is the chosen theme of "Tenant B".'], $review['in_use']);
            $body = ['review' => $review['token']];
            $said = $this->said(422, $operator, 'DELETE', "/themes/{$name}", $body);
            self::assertSame(['in_use', $review['in_use']], [$said['reason'], $said['list']]);
        } finally {
            $this->runAsTenant(self::$tenantBUuid, fn () => $this->connection()->table('settings')
                ->where(['key' => 'theme'])->delete());
        }
        $said = $this->said(409, $operator, 'DELETE', "/themes/{$name}", $body);
        self::assertSame([], $said['review']['in_use']);
        $this->said(200, $operator, 'DELETE', "/themes/{$name}", ['review' => $said['review']['token']]);
        self::assertNull($this->container()->get(ThemeResolver::class)->resolve($name));
    }

    /**
     * @param list<string> $permissions
     * @return array{uuid: string, headers: array<string,string>} whose key is for workspace A
     */
    private function member(string $role, array $permissions): array
    {
        return $this->runAsSystem(function () use ($role, $permissions): array {
            $who = $this->signIn($role, $permissions);
            // With a role there that may do all that a workspace's own people may.
            $this->connection()->table('tenant_memberships')->insert([
                'uuid' => Utils::generateNanoID(12), 'tenant_uuid' => self::$tenantAUuid,
                'user_uuid' => $who['uuid'], 'role' => 'admin', 'status' => 'active',
                'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'),
            ]);
            $who['headers']['HTTP_X_API_KEY'] = (string) ApiKeyService::create($this->appContext(), [
                'user_uuid' => $who['uuid'], 'name' => $role, 'scopes' => ['*'],
                'binding' => new Binding('tenant', self::$tenantAUuid),
            ])['plain'];
            return $who;
        });
    }
}
