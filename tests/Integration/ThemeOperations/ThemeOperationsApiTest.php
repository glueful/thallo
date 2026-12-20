<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeOperations;

use Glueful\Application;
use Glueful\Cache\CacheStore;
use PHPUnit\Framework\Attributes\DataProvider;
use Thallo\Core\Tests\Integration\ThemeChanges\ThemesApi;
use Thallo\Core\Tests\Integration\ThemeReplacement\ReplacedThemes;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\ThemeFixture;
use Thallo\Render\Themes\Store\ThemeLease;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeConfirmations;

/** Replacing a theme, going back and deleting one over the admin API: through the kernel, with real permissions. */
final class ThemeOperationsApiTest extends AppTestCase
{
    use ReplacedThemes;
    use ThemesApi;

    /** @var array{uuid: string, headers: array<string,string>} */
    private array $ada;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ada = $this->signIn('theme-owner', ['templates.manage', 'content.manage']);
    }

    protected function tearDown(): void
    {
        $this->choose(null);
        $this->removeWhatWasSent();
        parent::tearDown();
    }

    public function testAThemeIsReplacedAndPutBack(): void
    {
        $name = $this->copiedByHand('by hand');
        $review = $this->replacing($name, 'new');
        self::assertSame(['replace', $name, true, null], [
            $review['action'], $review['destination'], $review['installable'], $review['taken'],
        ]);
        self::assertSame([], $review['goes_live_on']);

        $body = ['review' => $review['token']];
        $said = $this->said(422, $this->ada, 'POST', "/themes/{$name}/replace", $body + ['trust' => 'true']);
        self::assertSame('trust', $said['reason']);
        self::assertSame('by hand', $this->homeOf($name));

        $body += ['trust' => true];
        $done = $this->said(200, $this->ada, 'POST', "/themes/{$name}/replace", $body);
        self::assertSame(['theme', 'themes', 'notice'], array_keys($done));
        self::assertSame($name, $done['theme']);
        self::assertContains($name, $done['themes']);
        self::assertSame('new', $this->homeOf($name));
        $card = $this->card($name);
        self::assertSame(['installed', true, "themes/{$name}/"], [
            $card['source'], $card['has_previous'], $card['hidden_folder'],
        ]);
        // The answer never came, so it is sent again: the same answer, and no second change.
        self::assertSame($done, $this->said(200, $this->ada, 'POST', "/themes/{$name}/replace", $body));
        self::assertSame($card['revision'], $this->card($name)['revision']);
        $this->assertAudited($name, 'theme.replaced', ['live_at_once' => false]);

        $review = $this->reviewOf($name, 'restore');
        self::assertSame(['restore', $name], [$review['action'], $review['destination']]);
        $body = ['review' => $review['token']];
        $done = $this->said(200, $this->ada, 'POST', "/themes/{$name}/restore", $body);
        self::assertSame($name, $done['theme']);
        self::assertSame('by hand', $this->homeOf($name));
        $back = $this->card($name);
        self::assertSame(['folder', true, null], [$back['source'], $back['has_previous'], $back['hidden_folder']]);
        self::assertSame($done, $this->said(200, $this->ada, 'POST', "/themes/{$name}/restore", $body));
        self::assertSame($back['revision'], $this->card($name)['revision'], 'it was put back once');
    }

    public function testAThemeIsDeleted(): void
    {
        $name = $this->copiedByHand('by hand');
        $review = $this->reviewOf($name, 'delete');
        self::assertSame(['delete', $name, true, []], [
            $review['action'], $review['destination'], $review['installable'], $review['in_use'],
        ]);
        self::assertStringContainsString("themes/{$name}", $review['notices'][0]);

        $body = ['review' => $review['token']];
        $done = $this->said(200, $this->ada, 'DELETE', "/themes/{$name}", $body);
        self::assertSame(['theme', 'themes', 'left_behind'], array_keys($done));
        self::assertSame([$name, null], [$done['theme'], $done['left_behind']]);
        self::assertNotContains($name, $done['themes']);
        self::assertDirectoryDoesNotExist($this->themeDir($name));
        $row = $this->assertAudited($name, 'theme.deleted', []);
        self::assertSame($this->ada['uuid'], $row['actor_uuid'] ?? $row['user_uuid'] ?? null);

        self::assertSame($done, $this->said(200, $this->ada, 'DELETE', "/themes/{$name}", $body));
        $this->assertAudited($name, 'theme.deleted', []);
        // It says nothing of a later theme with that name, and does it no harm.
        ThemeFixture::write($this->themeDir($name), $name);
        $said = $this->said(409, $this->ada, 'DELETE', "/themes/{$name}", $body);
        self::assertSame(['changed', null], [$said['reason'], $said['review']]);
        self::assertDirectoryExists($this->themeDir($name));
    }

    /** A page or a job reads it: the theme is deleted, and not all of its files are. */
    public function testWhatADeleteLeavesBehindIsSaid(): void
    {
        $theme = $this->installNamed('one');
        $review = $this->reviewOf($theme->name, 'delete');
        $lease = ThemeLease::hold($theme->dir);
        $body = ['review' => $review['token']];
        try {
            $done = $this->said(200, $this->ada, 'DELETE', "/themes/{$theme->name}", $body);
            self::assertStringContainsString('still on the server', $done['left_behind']);
            self::assertSame($done, $this->said(200, $this->ada, 'DELETE', "/themes/{$theme->name}", $body));
            self::assertNotContains($theme->name, $done['themes']);
        } finally {
            $lease?->release();
        }
    }

    /** Another process did it, after this one had looked at the theme. */
    public function testWhatBecameOfAConfirmationIsLookedUpAfresh(): void
    {
        $name = $this->copiedByHand('old');
        $mine = new ThemeResolver($this->themesDir(), $this->smallDefault());
        $confirmations = new ThemeConfirmations($mine, $this->container()->get(CacheStore::class));
        $look = static fn (): array => [$mine->names(), $mine->resolve($name)?->revision];
        [$token, $user] = [$this->replacing($name, 'new')['token'], $this->ada['uuid']];
        $look();
        $this->said(200, $this->ada, 'POST', "/themes/{$name}/replace", ['review' => $token, 'trust' => true]);
        self::assertNotNull($confirmations->made($token, $user, 'replace'));
        $token = $this->reviewOf($name, 'delete')['token'];
        $mine->forget(); // a lease on its version would keep that on the disk
        $mine->names();
        $this->said(200, $this->ada, 'DELETE', "/themes/{$name}", ['review' => $token]);
        self::assertSame(['name' => $name, 'left_behind' => null], $confirmations->deleted($token, $user));
        self::assertNull($confirmations->deleted($token, 'eve'));
    }

    /** One from before names had a limit, or that somebody copied to the server. */
    public function testAThemeWithALongerNameGoesOnWorkingWithoutEdits(): void
    {
        $name = str_pad($this->free(), 80, 'a');
        $this->installed[] = $name;
        $this->themeDirs[] = $this->themeDir($name);
        ThemeFixture::write($this->themeDir($name), $name);
        file_put_contents($this->themeDir($name) . '/templates/index.twig', 'old');

        foreach (['index.twig', 'custom.css'] as $path) {
            $said = $this->said(422, $this->ada, 'PUT', "/templates/{$path}?theme={$name}", ['source' => 'x']);
            self::assertStringContainsString('longer than 64 characters', $said['message']);
            $version = "/templates/{$path}/versions/" . str_repeat('a', 12) . "/restore?theme={$name}";
            self::assertSame($said['message'], $this->said(422, $this->ada, 'POST', $version)['message']);
        }
        $this->choose($name);
        self::assertSame('old', $this->homeOf($name));
        $this->said(200, $this->ada, 'GET', "/themes/{$name}/download/check");
        $live = ['trust' => true, 'live' => true];
        $token = $this->replacing($name, 'new')['token'];
        $this->said(200, $this->ada, 'POST', "/themes/{$name}/replace", ['review' => $token] + $live);
        self::assertSame('new', $this->homeOf($name));
        $token = $this->reviewOf($name, 'restore')['token'];
        $this->said(200, $this->ada, 'POST', "/themes/{$name}/restore", ['review' => $token] + $live);
        self::assertSame('old', $this->homeOf($name));
        $this->choose(null);
        $token = $this->reviewOf($name, 'delete')['token'];
        $this->said(200, $this->ada, 'DELETE', "/themes/{$name}", ['review' => $token]);
        self::assertNull($this->now($name));
        $audited = $this->connection()->table('audit_logs')->where(['target_label' => $name])->get();
        self::assertEqualsCanonicalizing(
            ['theme.replaced', 'theme.restored', 'theme.deleted'],
            array_column($audited, 'action'),
        );
    }

    /** @return iterable<string, array{string, string, array<string,mixed>}> */
    public static function confirmations(): iterable
    {
        yield 'replace' => ['replace', 'POST /replace', ['trust' => true, 'live' => true]];
        yield 'restore' => ['restore', 'POST /restore', ['live' => true]];
        yield 'delete' => ['delete', 'DELETE ', []];
    }

    /** @param array<string,mixed> $boxes */
    #[DataProvider('confirmations')]
    public function testATokenIsForItsOwnThemeAndAction(string $action, string $route, array $boxes): void
    {
        [$name, $other] = [$this->twice(), $this->twice()];
        [$method, $path] = explode(' ', $route);
        $was = [$this->stateOf($name), $this->stateOf($other)];
        $reviews = ['replace' => $this->replacing($other, 'x')];
        foreach (['restore', 'delete'] as $one) {
            $reviews[$one] = $this->reviewOf($other, $one);
        }
        // Of another theme, and then of this one and for something else.
        $wrong = [[$name, $reviews[$action]['token']]];
        foreach (array_diff_key($reviews, [$action => 0]) as $review) {
            $wrong[] = [$other, $review['token']];
        }
        foreach ($wrong as [$theme, $token]) {
            $said = $this->said(422, $this->ada, $method, "/themes/{$theme}{$path}", ['review' => $token] + $boxes);
            self::assertSame(['invalid', null], [$said['reason'], $said['review']]);
            self::assertStringContainsString('Nothing was changed', $said['message']);
        }
        self::assertSame($was, [$this->stateOf($name), $this->stateOf($other)]);
        // None of them is spent.
        $body = ['review' => $reviews[$action]['token']] + $boxes;
        $this->said(200, $this->ada, $method, "/themes/{$other}{$path}", $body);
        // Spent, it is still for no other.
        $this->said(422, $this->ada, $method, "/themes/{$name}{$path}", $body);
        self::assertSame($was[0], $this->stateOf($name));
    }

    /** @param array<string,mixed> $boxes */
    #[DataProvider('confirmations')]
    public function testATokenThatIsNoLongerGoodStartsAgain(string $action, string $route, array $boxes): void
    {
        $eve = $this->signIn('theme-owner-two', ['templates.manage']);
        $name = $this->twice();
        [$method, $path] = explode(' ', $route);
        $path = "/themes/{$name}{$path}";
        $was = $this->stateOf($name);
        $review = $action === 'replace' ? $this->replacing($name, 'x') : $this->reviewOf($name, $action);
        $tokens = [[$eve, $review['token']], [$this->ada, str_repeat('a', 32)], [$this->ada, '../x']];
        foreach ($tokens as [$who, $token]) {
            $said = $this->said(409, $who, $method, $path, ['review' => $token] + $boxes);
            self::assertSame(['changed', null], [$said['reason'], $said['review']]);
        }
        foreach ([null, '', 'no json', [], ['review' => ['x']], ['review' => ''], $boxes] as $body) {
            self::assertSame('invalid', $this->said(422, $this->ada, $method, $path, $body)['reason']);
        }
        $file = "{$this->incoming()}/reviews/{$review['token']}.json";
        $old = preg_replace('/"created":\d+/', '"created":' . (time() - 3601), (string) file_get_contents($file));
        file_put_contents($file, $old);
        $said = $this->said(409, $this->ada, $method, $path, ['review' => $review['token']] + $boxes);
        self::assertSame(['changed', null], [$said['reason'], $said['review']]);
        self::assertSame($was, $this->stateOf($name));
    }

    /** @param array<string,mixed> $boxes */
    #[DataProvider('confirmations')]
    public function testAStaleConfirmationGetsANewReview(string $action, string $route, array $boxes): void
    {
        $name = $this->twice();
        [$method, $path] = explode(' ', $route);
        $path = "/themes/{$name}{$path}";
        $review = $action === 'replace' ? $this->replacing($name, 'mine') : $this->reviewOf($name, $action);
        $this->replaceWith($name, 'of somebody else');
        $was = $this->stateOf($name);
        $said = $this->said(409, $this->ada, $method, $path, ['review' => $review['token']] + $boxes);
        self::assertSame('changed', $said['reason']);
        self::assertStringContainsString('replaced by someone else', $said['message']);
        self::assertSame([$action, $name], [$said['review']['action'], $said['review']['destination']]);
        self::assertNotSame($review['token'], $said['review']['token']);
        self::assertSame($was, $this->stateOf($name));
        $this->said(200, $this->ada, $method, $path, ['review' => $said['review']['token']] + $boxes);
        self::assertNotSame($was, $this->stateOf($name));
    }

    public function testALiveThemeTakesTheLiveBox(): void
    {
        $name = $this->copiedByHand('old');
        $this->choose($name);
        foreach (['replace' => ['trust' => true], 'restore' => []] as $action => $boxes) {
            $review = $action === 'replace' ? $this->replacing($name, 'new') : $this->reviewOf($name, $action);
            self::assertCount(1, $review['goes_live_on']);
            $was = $this->stateOf($name);
            $body = ['review' => $review['token']] + $boxes;
            foreach ([[], ['live' => 'true'], ['live' => 1]] as $live) {
                $said = $this->said(422, $this->ada, 'POST', "/themes/{$name}/{$action}", $body + $live);
                self::assertSame(['live', ['this site'], null], [$said['reason'], $said['list'], $said['review']]);
            }
            self::assertSame($was, $this->stateOf($name));
            $this->said(200, $this->ada, 'POST', "/themes/{$name}/{$action}", $body + ['live' => true]);
        }
        self::assertSame('old', $this->homeOf($name));
    }

    public function testAThemeInUseIsNotDeleted(): void
    {
        $name = $this->copiedByHand('x');
        $early = $this->reviewOf($name, 'delete');
        $this->choose($name);
        $review = $this->reviewOf($name, 'delete');
        self::assertSame([false, ['It is the chosen theme of this site.']], [
            $review['installable'], $review['in_use'],
        ]);
        $said = $this->said(422, $this->ada, 'DELETE', "/themes/{$name}", ['review' => $review['token']]);
        self::assertSame(['in_use', $review['in_use']], [$said['reason'], $said['list']]);
        // Chosen after the review was opened.
        $said = $this->said(409, $this->ada, 'DELETE', "/themes/{$name}", ['review' => $early['token']]);
        self::assertSame($review['in_use'], $said['review']['in_use']);
        self::assertFalse($said['review']['installable']);
        self::assertDirectoryExists($this->themeDir($name));
    }

    public function testWhatCannotBeReviewedSaysWhy(): void
    {
        $name = $this->copiedByHand('x');
        $upload = $this->uploaded($this->ada)['upload'];
        $free = $this->free();
        foreach (['replace' => ['upload' => $upload], 'restore' => null, 'delete' => null] as $action => $body) {
            $said = $this->said(422, $this->ada, 'POST', "/themes/default/{$action}/review", $body);
            self::assertSame('invalid', $said['reason']);
            self::assertStringContainsString('Thallo\'s own theme', $said['message']);
            $said = $this->said(422, $this->ada, 'POST', "/themes/{$free}/{$action}/review", $body);
            self::assertSame("There is no theme called \"{$free}\".", $said['message']);
            foreach (['a.b', '..', '-x', 'a%2Fb', 'a%00', "{$name}%20"] as $bad) {
                $answer = $this->send($this->ada, 'POST', "/themes/{$bad}/{$action}/review", $body);
                self::assertContains($answer->getStatusCode(), [404, 405], $bad);
            }
            $long = str_repeat('a', 201);
            $said = $this->said(422, $this->ada, 'POST', "/themes/{$long}/{$action}/review", $body);
            self::assertStringContainsString('200 characters at most', $said['message']);
        }
        $said = $this->said(422, $this->ada, 'POST', "/themes/{$name}/restore/review");
        self::assertStringContainsString('no previous version', $said['message']);

        $path = "/themes/{$name}/replace/review";
        foreach ([null, [], ['upload' => ['x']], ['upload' => '']] as $body) {
            self::assertSame('invalid', $this->said(422, $this->ada, 'POST', $path, $body)['reason']);
        }
        $eve = $this->signIn('theme-owner-two', ['templates.manage']);
        foreach ([[$eve, $upload], [$this->ada, str_repeat('a', 32)], [$this->ada, '../../themes']] as [$who, $id]) {
            $said = $this->said(404, $who, 'POST', $path, ['upload' => $id]);
            self::assertSame('gone', $said['reason']);
        }
    }

    public function testAThemeWithProblemsDoesNotReplaceOne(): void
    {
        $name = $this->copiedByHand('x');
        $review = $this->replacing($name, '{{ a|raw }}');
        self::assertFalse($review['installable']);
        $body = ['review' => $review['token'], 'trust' => true];
        $said = $this->said(422, $this->ada, 'POST', "/themes/{$name}/replace", $body);
        self::assertSame('problems', $said['reason']);
        self::assertStringContainsString('templates/index.twig', $said['list'][0]);

        // An edit that needs a part that the new one does not have, where visitors see it.
        $this->edit($name, 'index.twig', "{% include 'part.twig' %}");
        $this->choose($name);
        $review = $this->replacing($name, 'new');
        $body = ['review' => $review['token'], 'trust' => true, 'live' => true];
        $said = $this->said(422, $this->ada, 'POST', "/themes/{$name}/replace", $body);
        self::assertSame('conflict', $said['reason']);
        self::assertStringContainsString('index.twig', $said['list'][0]);
        self::assertStringContainsString('(in this site)', $said['list'][0]);
        self::assertSame('x', $this->homeOf($name));
    }

    /** A card may be called so, and what the server keeps of it is in small letters. */
    public function testAThemeWithCapitalsIsFoundAsItsCardIsCalled(): void
    {
        $small = $this->free();
        $name = 'Pin' . $small;
        $this->installed[] = strtolower($name);
        $this->themeDirs[] = $this->themeDir($name);
        ThemeFixture::write($this->themeDir($name), $name);
        self::assertArrayHasKey($name, $this->cards());

        $review = $this->replacing($name, 'new');
        $body = ['review' => $review['token'], 'trust' => true];
        $done = $this->said(200, $this->ada, 'POST', "/themes/{$name}/replace", $body);
        self::assertSame($name, $done['theme'], 'as the list has it');
        self::assertContains($name, $done['themes']);
        self::assertSame($done, $this->said(200, $this->ada, 'POST', "/themes/{$name}/replace", $body));
        self::assertSame("themes/{$name}/", $this->card($name)['hidden_folder']);
        $body = ['review' => $this->reviewOf($name, 'restore')['token']];
        $this->said(200, $this->ada, 'POST', "/themes/{$name}/restore", $body);
        $body = ['review' => $this->reviewOf($name, 'delete')['token']];
        $this->said(200, $this->ada, 'DELETE', "/themes/{$name}", $body);
        self::assertArrayNotHasKey($name, $this->cards());
        self::assertDirectoryDoesNotExist($this->themeDir($name));
    }

    /** Names that are also a word in the address of another route. */
    public function testAThemeMayBeCalledAsARouteIs(): void
    {
        foreach (['uploads', 'duplicate'] as $name) {
            if (file_exists($this->themeDir($name))) {
                self::markTestSkipped("This site has a theme called {$name}.");
            }
            $this->installed[] = $name;
            $this->themeDirs[] = $this->themeDir($name);
            ThemeFixture::write($this->themeDir($name), $name);
            $body = ['review' => $this->replacing($name, 'new')['token'], 'trust' => true];
            $this->said(200, $this->ada, 'POST', "/themes/{$name}/replace", $body);
            $body = ['review' => $this->reviewOf($name, 'restore')['token']];
            $this->said(200, $this->ada, 'POST', "/themes/{$name}/restore", $body);
            $body = ['review' => $this->reviewOf($name, 'delete')['token']];
            $this->said(200, $this->ada, 'DELETE', "/themes/{$name}", $body);
            self::assertDirectoryDoesNotExist($this->themeDir($name));
        }
    }

    /** One whose folder was removed by hand cannot be gone back to. */
    public function testACardOffersOnlyAPreviousVersionThatIsThere(): void
    {
        $name = $this->installNamed('one')->name;
        self::assertSame([false, null], [$this->card($name)['has_previous'], $this->card($name)['hidden_folder']]);
        $first = $this->versionsOnDisk($name)[0];
        $this->replaceWith($name, 'two');
        self::assertTrue($this->card($name)['has_previous']);
        exec('rm -rf ' . escapeshellarg("{$this->themesDir()}/.installed/{$name}/{$first}"));
        self::assertFalse($this->card($name)['has_previous']);
    }

    /** @return iterable<string, array{string, string, array<string,mixed>}> */
    public static function routes(): iterable
    {
        $id = str_repeat('a', 32);
        yield 'review of a replacement' => ['POST', '/themes/x/replace/review', ['upload' => $id]];
        yield 'replace' => ['POST', '/themes/x/replace', ['review' => $id, 'trust' => true]];
        yield 'review of going back' => ['POST', '/themes/x/restore/review', []];
        yield 'restore' => ['POST', '/themes/x/restore', ['review' => $id]];
        yield 'review of deleting' => ['POST', '/themes/x/delete/review', []];
        yield 'delete' => ['DELETE', '/themes/x', ['review' => $id]];
    }

    /** @param array<string,mixed> $body */
    #[DataProvider('routes')]
    public function testEachRouteAsksForTemplatesManage(string $method, string $path, array $body): void
    {
        $bob = $this->signIn('settings-only', ['content.manage']);
        self::assertSame(403, $this->send($bob, $method, $path, $body)->getStatusCode());
        self::assertSame(401, $this->send(null, $method, $path, $body)->getStatusCode());
        $answer = json_decode((string) $this->send($this->ada, $method, $path, $body)->getContent(), true);
        self::assertContains($answer['error']['details']['reason'], ['invalid', 'gone', 'changed']);
        $app = new Application(self::bootAppWithConfigOverride('render', ['db_templates' => false]));
        self::assertSame(405, $this->send($this->ada, $method, $path, $body, app: $app)->getStatusCode());
    }

    /** @return array<string,mixed> a review of putting a theme that says this in its place */
    private function replacing(string $name, string $says): array
    {
        $upload = $this->uploaded($this->ada, $this->zip(['templates/index.twig' => $says]))['upload'];
        return $this->said(200, $this->ada, 'POST', "/themes/{$name}/replace/review", ['upload' => $upload])['review'];
    }

    /** @return array<string,mixed> */
    private function reviewOf(string $name, string $action): array
    {
        return $this->said(200, $this->ada, 'POST', "/themes/{$name}/{$action}/review")['review'];
    }

    /** A theme with a previous version. */
    private function twice(): string
    {
        $name = $this->installNamed('one')->name;
        $this->replaceWith($name, 'two');
        return $name;
    }

    /** @return array<string,mixed>|null what its record says */
    private function stateOf(string $name): ?array
    {
        $record = $this->recordOf($name);
        return $record === null ? null : json_decode((string) json_encode($record->toArray()), true);
    }

    /** @return array<string,array<string,mixed>> */
    private function cards(): array
    {
        return array_column($this->said(200, $this->ada, 'GET', '/themes')['cards'], null, 'name');
    }

    /** @return array<string,mixed> */
    private function card(string $name): array
    {
        return $this->cards()[$name];
    }
}
