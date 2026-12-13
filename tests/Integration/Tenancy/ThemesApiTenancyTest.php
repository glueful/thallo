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
