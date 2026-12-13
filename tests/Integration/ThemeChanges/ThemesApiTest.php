<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeChanges;

use Glueful\Application;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Thallo\Contracts\Themes\ThemeChangeBusy;
use Thallo\Contracts\Themes\ThemeChangeLockLost;
use Thallo\Contracts\Themes\ThemeChangeLockUnavailable;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Render\Http\ThemeRefusals;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeReviews;

/**
 * Uploading, reviewing, installing, duplicating and downloading a theme over the admin API, as the admin asks:
 * through the kernel, with a key and real permissions.
 */
final class ThemesApiTest extends AppTestCase
{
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
        $this->removeWhatWasSent();
        parent::tearDown();
    }

    public function testAThemeIsUploadedReviewedAndInstalled(): void
    {
        $name = $this->free();
        $sent = $this->uploaded($this->ada, $this->zip(name: 'My Theme!'));
        self::assertSame(['upload', 'review'], array_keys($sent));
        self::assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $sent['upload']);
        self::assertSame(['install', 'my-theme'], [$sent['review']['action'], $sent['review']['destination']]);

        $one = $this->reviewed($this->ada, $sent['upload'], $name);
        $two = $this->reviewed($this->ada, $sent['upload'], $name);
        self::assertNotSame($one['token'], $two['token']);
        self::assertTrue($two['installable']);

        $done = $this->said(200, $this->ada, 'POST', '/themes/install', ['review' => $two['token'], 'trust' => true]);
        self::assertSame($name, $done['theme']);
        self::assertContains($name, $done['themes']);
        self::assertSame('installed', $this->container()->get(ThemeResolver::class)->resolve($name)?->source);

        $card = $this->card($name);
        self::assertSame(['installed', false, null], [$card['source'], $card['has_previous'], $card['hidden_folder']]);
        self::assertMatchesRegularExpression('/\A[0-9a-f]{16}\z/', $card['revision']);
    }

    /** @return iterable<string, array{mixed, string}> what the manifest calls it, and the name to start with */
    public static function manifestNames(): iterable
    {
        yield 'one that may be used' => ['aurora_2', 'aurora_2'];
        yield 'capitals and spaces' => ['  Aurora  North ', 'aurora-north'];
        yield 'the shipped one' => ['default', 'default-theme'];
        yield 'the shipped one in capitals' => ['Default', 'default-theme'];
        yield 'a path' => ['../../etc/passwd', 'etc-passwd'];
        yield 'nothing that can be kept' => ['テーマ', 'my-theme'];
        yield 'too long' => [str_repeat('a', 300), str_repeat('a', 64)];
    }

    #[DataProvider('manifestNames')]
    public function testTheFirstReviewHasANameThatMayBeUsed(string $name, string $first): void
    {
        self::assertSame($first, $this->uploaded($this->ada, $this->zip(name: $name))['review']['destination']);
    }

    public function testTrustIsAskedFor(): void
    {
        $name = $this->free();
        $token = $this->reviewed($this->ada, $this->uploaded($this->ada)['upload'], $name)['token'];
        foreach ([[], ['trust' => false], ['trust' => 'true'], ['trust' => 1]] as $trust) {
            $said = $this->said(422, $this->ada, 'POST', '/themes/install', ['review' => $token] + $trust);
            self::assertSame('trust', $said['reason']);
            self::assertStringContainsString('trust', $said['message']);
        }
        self::assertNull($this->container()->get(ThemeResolver::class)->resolve($name));
    }

    /** @return iterable<string, array{string, string|array<string,mixed>}> */
    public static function confirmationsWithoutAToken(): iterable
    {
        foreach (['/themes/install', '/themes'] as $path) {
            yield "{$path}: nothing" => [$path, ''];
            yield "{$path}: no JSON" => [$path, '{"review":'];
            yield "{$path}: a text" => [$path, '"abc"'];
            yield "{$path}: no token" => [$path, ['trust' => true]];
            yield "{$path}: a list" => [$path, ['trust' => true, 'review' => ['a']]];
            yield "{$path}: an empty token" => [$path, ['trust' => true, 'review' => '']];
        }
    }

    /** @param string|array<string,mixed> $body */
    #[DataProvider('confirmationsWithoutAToken')]
    public function testAConfirmationHasAToken(string $path, string|array $body): void
    {
        $said = $this->said(422, $this->ada, 'POST', $path, $body);
        self::assertSame('invalid', $said['reason']);
        self::assertNull($said['review']);
    }

    /** What the admin sent until now. */
    public function testDuplicateNoLongerTakesANameAndASource(): void
    {
        $name = $this->free();
        $said = $this->said(422, $this->ada, 'POST', '/themes', ['name' => $name, 'from' => 'default']);
        self::assertSame('invalid', $said['reason']);
        self::assertStringContainsString('/themes/duplicate/review', $said['message']);
        self::assertStringContainsString('Reload', $said['message']);
        self::assertDirectoryDoesNotExist($this->themeDir($name));
    }

    /** Only the token says what is made. */
    public function testAConfirmationCannotSayMoreThanItsReview(): void
    {
        [$name, $other, $source] = [$this->free(), $this->free(), $this->theme()];
        $token = $this->reviewed($this->ada, $this->uploaded($this->ada)['upload'], $name)['token'];
        $done = $this->said(200, $this->ada, 'POST', '/themes/install', [
            'review' => $token, 'trust' => true, 'name' => $other, 'destination' => $other, 'source' => $source,
            'action' => 'duplicate',
        ]);
        self::assertSame($name, $done['theme']);
        self::assertNull($this->container()->get(ThemeResolver::class)->resolve($other));
    }

    public function testATokenThatIsNotGoodStartsAgain(): void
    {
        $eve = $this->signIn('theme-owner-two', ['templates.manage', 'content.manage']);
        $name = $this->free();
        $upload = $this->uploaded($this->ada)['upload'];
        $install = $this->reviewed($this->ada, $upload, $name)['token'];
        $copy = $this->copyReview($this->theme(), $name)['token'];

        foreach (
            [
                'unknown' => [$this->ada, '/themes/install', str_repeat('a', 32)],
                'no token at all' => [$this->ada, '/themes/install', '../../../etc/passwd'],
                'of another user' => [$eve, '/themes/install', $install],
                'of a copy' => [$this->ada, '/themes/install', $copy],
                'of an install' => [$this->ada, '/themes', $install],
            ] as $case => [$who, $path, $token]
        ) {
            $said = $this->said(409, $who, 'POST', $path, ['review' => $token, 'trust' => true, 'live' => true]);
            self::assertSame(['changed', null], [$said['reason'], $said['review']], $case);
            self::assertStringContainsString('start again', strtolower($said['message']), $case);
            self::assertStringNotContainsString($name, $said['message'], $case);
        }
        self::assertNull($this->container()->get(ThemeResolver::class)->resolve($name));

        // Nor is another user's upload there for anybody else.
        $said = $this->said(404, $eve, 'POST', "/themes/uploads/{$upload}/review", ['name' => $name]);
        self::assertSame('gone', $said['reason']);
        $this->said(200, $eve, 'DELETE', "/themes/uploads/{$upload}");
        self::assertSame($name, $this->reviewed($this->ada, $upload, $name)['destination']);
    }

    /** The answer to the first one never came. */
    public function testAConfirmationSentAgainSaysThatTheThemeIsThere(): void
    {
        $name = $this->free();
        $token = $this->reviewed($this->ada, $this->uploaded($this->ada)['upload'], $name)['token'];
        $body = ['review' => $token, 'trust' => true];
        $first = $this->said(200, $this->ada, 'POST', '/themes/install', $body);
        self::assertSame($first, $this->said(200, $this->ada, 'POST', '/themes/install', $body));

        $copy = $this->free();
        $body = ['review' => $this->copyReview($name, $copy)['token']];
        $first = $this->said(200, $this->ada, 'POST', '/themes', $body);
        self::assertSame($copy, $first['theme']);
        self::assertSame($first, $this->said(200, $this->ada, 'POST', '/themes', $body));

        // It has been taken away since.
        exec('rm -rf ' . escapeshellarg($this->themeDir($copy)));
        $said = $this->said(409, $this->ada, 'POST', '/themes', $body);
        self::assertSame(['changed', null], [$said['reason'], $said['review']]);
        // It is for whoever confirmed it, and for what they confirmed.
        $eve = $this->signIn('theme-owner-two', ['templates.manage']);
        $said = $this->said(409, $eve, 'POST', '/themes/install', ['review' => $token, 'trust' => true]);
        self::assertStringNotContainsString($name, $said['message']);
        $this->said(409, $this->ada, 'POST', '/themes', ['review' => $token]);
    }

    public function testAStaleConfirmationGetsANewReview(): void
    {
        $name = $this->free();
        $upload = $this->uploaded($this->ada)['upload'];
        $was = $this->reviewed($this->ada, $upload, $name);
        $this->choose($name);
        $body = ['review' => $was['token'], 'trust' => true, 'live' => true];
        $said = $this->said(409, $this->ada, 'POST', '/themes/install', $body);
        self::assertSame('changed', $said['reason']);
        self::assertStringContainsString('would now use', $said['message']);
        self::assertNotSame($was['token'], $said['review']['token']);
        self::assertCount(1, $said['review']['goes_live_on']);
        self::assertNull($this->container()->get(ThemeResolver::class)->resolve($name));

        // Nobody has said that it may go live; then they do, with the same review.
        $body = ['review' => $said['review']['token'], 'trust' => true];
        $refused = $this->said(422, $this->ada, 'POST', '/themes/install', $body + ['live' => 'true']);
        self::assertSame(['live', ['this site'], null], [$refused['reason'], $refused['list'], $refused['review']]);
        $done = $this->said(200, $this->ada, 'POST', '/themes/install', $body + ['live' => true]);
        self::assertSame($name, $done['theme']);
    }

    /** The new review cannot be made: what it is for went as well. */
    public function testAStaleConfirmationWhoseUploadIsGone(): void
    {
        $upload = $this->uploaded($this->ada)['upload'];
        $token = $this->reviewed($this->ada, $upload, $this->free())['token'];
        $this->said(200, $this->ada, 'DELETE', "/themes/uploads/{$upload}");
        $this->said(200, $this->ada, 'DELETE', "/themes/uploads/{$upload}");
        $said = $this->said(409, $this->ada, 'POST', '/themes/install', ['review' => $token, 'trust' => true]);
        self::assertSame(['changed', null], [$said['reason'], $said['review']]);
        self::assertStringContainsString('Upload the theme again', $said['message']);
        $said = $this->said(404, $this->ada, 'POST', "/themes/uploads/{$upload}/review", ['name' => 'x']);
        self::assertStringContainsString('Upload the theme again', $said['message']);
    }

    public function testEachRefusalHasItsReason(): void
    {
        $taken = $this->theme();
        $upload = $this->uploaded($this->ada)['upload'];
        $install = fn (string $token): array => $this
            ->said(422, $this->ada, 'POST', '/themes/install', ['review' => $token, 'trust' => true, 'live' => true]);

        $review = $this->reviewed($this->ada, $upload, $taken);
        self::assertFalse($review['installable']);
        self::assertStringContainsString($taken, $review['taken']);
        self::assertSame('taken', $install($review['token'])['reason']);

        $bad = $this->uploaded($this->ada, $this->zip(['templates/b.twig' => '{{ a|raw }}']))['upload'];
        $review = $this->reviewed($this->ada, $bad, $this->free());
        self::assertFalse($review['installable']);
        $said = $install($review['token']);
        self::assertSame('problems', $said['reason']);
        self::assertStringContainsString('templates/b.twig', $said['list'][0]);

        foreach (['default', 'Not A Name', '', '../x', str_repeat('a', 65)] as $name) {
            $path = "/themes/uploads/{$upload}/review";
            self::assertSame('invalid', $this->said(422, $this->ada, 'POST', $path, ['name' => $name])['reason']);
        }
        $long = ['name' => str_repeat('a', 65)];
        $said = $this->said(422, $this->ada, 'POST', "/themes/uploads/{$upload}/review", $long);
        self::assertStringContainsString('64 characters at most', $said['message']);
        $said = $this->said(422, $this->ada, 'POST', '/themes/duplicate/review', $long + ['source' => 'default']);
        self::assertStringContainsString('64 characters at most', $said['message']);
        $said = $this->said(422, $this->ada, 'POST', "/themes/uploads/{$upload}/review", ['name' => ['a']]);
        self::assertSame('invalid', $said['reason']);
    }

    /** What stops a change from outside it, and what of that is for an owner to read. */
    public function testWhatIsNoRefusalOfTheThemeHasItsStatusToo(): void
    {
        $path = $this->themesDir() . '/.installed/x';
        $refusals = new ThemeRefusals($this->container()->get(ThemeReviews::class), $this->themesDir());
        foreach (
            [
                [new ThemeChangeBusy(), 409, 'busy', 'Another theme change is running'],
                [new ThemeChangeLockLost(new \RuntimeException($path)), 503, 'lock', 'Nothing was changed'],
                [new ThemeChangeLockUnavailable(new \RuntimeException($path)), 503, 'lock', 'Nothing was changed'],
                [new ThemeConfigError("cannot read {$path}"), 500, 'server', 'Nothing was changed'],
                [new \RuntimeException("cannot write {$path}"), 422, 'unwritable', 'could not write the theme'],
            ] as [$e, $status, $reason, $says]
        ) {
            $answer = $refusals->answer($e);
            $said = self::read($status, $answer);
            self::assertSame([$reason, [], null], [$said['reason'], $said['list'], $said['review']]);
            self::assertStringContainsStringIgnoringCase($says, $said['message']);
            self::assertStringNotContainsString(
                $this->themesDir(),
                (string) json_encode(json_decode((string) $answer->getContent()), JSON_UNESCAPED_SLASHES),
            );
        }
        $this->expectExceptionObject($fault = new \LogicException('ours'));
        $refusals->answer($fault);
    }

    public function testDuplicateFollowsItsReview(): void
    {
        [$source, $name] = [$this->theme(['templates/mine.twig' => 'mine']), $this->free()];
        $review = $this->copyReview($source, $name);
        self::assertSame(['duplicate', $source, $name], [$review['action'], $review['source'], $review['destination']]);
        $done = $this->said(200, $this->ada, 'POST', '/themes', ['review' => $review['token'], 'live' => false]);
        self::assertSame($name, $done['theme']);
        self::assertStringEqualsFile($this->themeDir($name) . '/templates/mine.twig', 'mine');
        self::assertSame('folder', $this->card($name)['source']);

        $path = '/themes/duplicate/review';
        $said = $this->said(422, $this->ada, 'POST', $path, ['from' => 'no-such', 'name' => $this->free()]);
        self::assertSame('invalid', $said['reason']);
        $this->said(422, $this->ada, 'POST', $path, ['name' => $this->free()]);
        $this->said(422, $this->ada, 'POST', $path, ['from' => '../themes', 'name' => $this->free()]);
    }

    /** @return iterable<string, array{string, int, string, \Closure(self): mixed}> */
    public static function badFiles(): iterable
    {
        $broken = static fn (int $error): \Closure
            => static fn (): UploadedFile => new UploadedFile(__FILE__, 'theme.zip', 'application/zip', $error);
        $limit = round(min(UploadedFile::getMaxFilesize(), 20971520) / 1048576, 1) . ' MB';
        yield 'none' => ['no_file', 422, 'zip', static fn (): array => []];
        yield 'several' => ['invalid', 422, 'one', static fn (self $t): array => [$t->zip(), $t->zip()]];
        yield 'no zip' => ['invalid', 422, 'not a zip', static fn (): UploadedFile
            => new UploadedFile(__FILE__, 'theme.zip', 'application/zip', test: true)];
        yield 'over upload_max_filesize' => ['too_large', 413, $limit, $broken(UPLOAD_ERR_INI_SIZE)];
        yield 'over the form\'s limit' => ['too_large', 413, $limit, $broken(UPLOAD_ERR_FORM_SIZE)];
        yield 'half of it' => ['no_file', 422, 'again', $broken(UPLOAD_ERR_PARTIAL)];
        yield 'an empty field' => ['no_file', 422, 'zip', $broken(UPLOAD_ERR_NO_FILE)];
        yield 'no temporary folder' => ['server', 500, 'server', $broken(UPLOAD_ERR_NO_TMP_DIR)];
        yield 'a full disk' => ['server', 500, 'server', $broken(UPLOAD_ERR_CANT_WRITE)];
        yield 'an extension of PHP' => ['server', 500, 'server', $broken(UPLOAD_ERR_EXTENSION)];
    }

    /** @param \Closure(self): mixed $file */
    #[DataProvider('badFiles')]
    public function testAFileThatCannotBeTaken(string $reason, int $status, string $says, \Closure $file): void
    {
        $files = array_filter(['file' => $file($this)]);
        $said = self::read($status, $this->send($this->ada, 'POST', '/themes/uploads', files: $files));
        self::assertSame($reason, $said['reason']);
        self::assertStringContainsString($says, $said['message']);
        self::assertSame([], glob($this->incoming() . '/*'));
    }

    /** Past post_max_size PHP gives the page no file and no field: only the length says what happened. */
    public function testABodyThatPhpDroppedIsTooLarge(): void
    {
        $said = self::read(413, $this->send($this->ada, 'POST', '/themes/uploads', headers: [
            'CONTENT_TYPE' => 'multipart/form-data; boundary=x',
            'CONTENT_LENGTH' => '99999999999',
        ]));
        self::assertSame('too_large', $said['reason']);
        $limit = round(min(UploadedFile::getMaxFilesize(), 20971520) / 1048576, 1) . ' MB';
        self::assertStringContainsString($limit, $said['message']);
    }

    public function testAZipOverThalosOwnLimitIsTooLarge(): void
    {
        $app = new Application(self::bootAppWithConfigOverride('render', ['themes' => ['max_zip_bytes' => 100]]));
        $answer = $this->send($this->ada, 'POST', '/themes/uploads', files: ['file' => $this->zip()], app: $app);
        self::assertSame('too_large', self::read(413, $answer)['reason']);
    }

    /** A zip that a stranger made, refused by what is in it, with nothing kept. */
    public function testAZipWithSomethingElseInIt(): void
    {
        $zip = $this->zip(['templates/../../evil.php' => '<?php']);
        $said = self::read(422, $this->send($this->ada, 'POST', '/themes/uploads', files: ['file' => $zip]));
        self::assertSame('invalid', $said['reason']);
        self::assertSame([], glob($this->incoming() . '/*'));
    }

    /** @return iterable<string, array{string, string, array<string,mixed>}> every route that changes themes */
    public static function routes(): iterable
    {
        $id = str_repeat('a', 32);
        yield 'upload' => ['POST', '/themes/uploads', []];
        yield 'review' => ['POST', "/themes/uploads/{$id}/review", ['name' => 'x']];
        yield 'install' => ['POST', '/themes/install', ['review' => $id, 'trust' => true]];
        yield 'review of a copy' => ['POST', '/themes/duplicate/review', ['from' => 'default', 'name' => 'x']];
        yield 'duplicate' => ['POST', '/themes', ['review' => $id]];
        yield 'discard' => ['DELETE', "/themes/uploads/{$id}", []];
        yield 'download' => ['GET', '/themes/default/download', []];
        yield 'download check' => ['GET', '/themes/default/download/check', []];
        yield 'download of none' => ['GET', '/themes/no-such/download', []];
    }

    /** @param array<string,mixed> $body */
    #[DataProvider('routes')]
    public function testEachRouteAsksForTemplatesManage(string $method, string $path, array $body): void
    {
        $bob = $this->signIn('settings-only', ['content.manage']);
        self::assertSame(403, $this->send($bob, $method, $path, $body)->getStatusCode());
        self::assertSame(401, $this->send(null, $method, $path, $body)->getStatusCode());
    }

    /** @param array<string,mixed> $body */
    #[DataProvider('routes')]
    public function testEachRouteGoesWithTheDatabaseTemplates(string $method, string $path, array $body): void
    {
        $app = new Application(self::bootAppWithConfigOverride('render', ['db_templates' => false]));
        // The page that a visitor would ask for by such a path may only be read.
        $status = $method === 'GET' ? 404 : 405;
        self::assertSame($status, $this->send($this->ada, $method, $path, $body, app: $app)->getStatusCode());
    }

    public function testWhatIsSaidOfManagingThemes(): void
    {
        $this->theme();
        $manage = $this->said(200, $this->ada, 'GET', '/themes')['manage'];
        self::assertSame(['allowed', 'download', 'writable', 'reason', 'max_bytes', 'command'], array_keys($manage));
        self::assertSame([true, true, true, null], [
            $manage['allowed'], $manage['download'], $manage['writable'], $manage['reason'],
        ]);
        self::assertSame($manage, $this->said(200, $this->ada, 'GET', '/templates')['manage']);
        self::assertSame((int) min(UploadedFile::getMaxFilesize(), 20971520), $manage['max_bytes']);
        self::assertStringStartsWith('php glueful render:theme:install ', $manage['command']);

        $bob = $this->signIn('settings-only', ['content.manage']);
        $seen = $this->said(200, $bob, 'GET', '/themes');
        self::assertSame(['allowed' => false, 'download' => false], $seen['manage']);
        self::assertSame(['pack', null, false, null], array_values(array_intersect_key(
            $seen['cards'][0],
            array_flip(['source', 'revision', 'has_previous', 'hidden_folder']),
        )));
    }

    public function testACardSaysWhatItsRecordHas(): void
    {
        $first = $this->installed();
        $this->put($first->name, 'theme.json', '{}');
        $this->themeDirs[] = $this->themeDir($first->name);
        $card = $this->card($first->name);
        self::assertSame([$first->revision, false, "themes/{$first->name}/"], [
            $card['revision'], $card['has_previous'], $card['hidden_folder'],
        ]);
        $second = $this->replaced($first, []);
        $card = $this->card($first->name);
        self::assertSame([$second->revision, true], [$card['revision'], $card['has_previous']]);
    }

    /** @return iterable<string, array{string, string}> */
    public static function closedFolders(): iterable
    {
        yield 'themes/' => ['', '"themes"'];
        yield 'what waits' => ['/.incoming-' . posix_geteuid(), '"themes/.incoming-' . posix_geteuid() . '"'];
        yield 'reviews' => [
            '/.incoming-' . posix_geteuid() . '/reviews', '"themes/.incoming-' . posix_geteuid() . '/reviews"',
        ];
        yield 'the installed ones' => ['/.installed', '"themes/.installed"'];
    }

    #[DataProvider('closedFolders')]
    public function testAFolderThatCannotBeWrittenIsNamed(string $folder, string $named): void
    {
        $name = $this->free();
        $upload = $this->uploaded($this->ada)['upload'];
        $token = $this->reviewed($this->ada, $upload, $name)['token'];
        $this->installed();
        if ($folder === '') {
            exec('rm -rf ' . escapeshellarg($this->incoming())); // which can still be written to
        }
        $path = $this->themesDir() . $folder;
        $rights = (int) fileperms($path) & 0777;
        $before = $this->everything();
        chmod($path, 0555);
        if (is_writable($path)) {
            chmod($path, $rights);
            self::markTestSkipped('This user is not held back by file permissions.');
        }
        try {
            $manage = $this->said(200, $this->ada, 'GET', '/themes')['manage'];
            self::assertFalse($manage['writable']);
            self::assertStringContainsString($named, $manage['reason']);
            self::assertStringNotContainsString('nothing was changed', $manage['reason']);
            self::assertSame($before, $this->everything(), 'asking changes nothing on the disk');
            $bob = $this->signIn('settings-only', ['content.manage']);
            $seen = $this->said(200, $bob, 'GET', '/themes');
            self::assertSame(['allowed' => false, 'download' => false], $seen['manage']);

            if ($folder !== '/.installed') {
                $answer = $this->send($this->ada, 'POST', '/themes/uploads', files: ['file' => $this->zip()]);
            } else {
                $body = ['review' => $token, 'trust' => true];
                $answer = $this->send($this->ada, 'POST', '/themes/install', $body);
            }
            $said = self::read(422, $answer);
            self::assertSame('unwritable', $said['reason']);
            self::assertStringContainsString($named, $said['message']);
        } finally {
            chmod($path, $rights);
        }
        self::assertNull($this->container()->get(ThemeResolver::class)->resolve($name));
    }

    /** A folder there is none of yet is made by whoever needs it, and not by looking. */
    public function testAskingMakesNoFolder(): void
    {
        self::assertDirectoryDoesNotExist($this->incoming());
        $before = $this->everything();
        self::assertTrue($this->said(200, $this->ada, 'GET', '/themes')['manage']['writable']);
        self::assertSame($before, $this->everything());
        self::assertFalse($this->container()->get(ThemeIncoming::class)->isUsable());
    }

    public function testAThemeIsDownloaded(): void
    {
        $name = $this->theme(['templates/a.twig' => 'on disk']);
        $this->edit($name, 'a.twig', 'edited');
        $asked = ['' => 'on disk', '?overrides=0' => 'on disk', '?overrides[]=1' => 'on disk'];
        $asked += ['?overrides=1' => 'edited'];
        foreach ($asked as $query => $is) {
            $answer = $this->send($this->ada, 'GET', "/themes/{$name}/download{$query}");
            self::assertSame(200, $answer->getStatusCode());
            self::assertSame('application/zip', $answer->headers->get('Content-Type'));
            self::assertSame("attachment; filename={$name}-1.0.0.zip", $answer->headers->get('Content-Disposition'));
            self::assertStringContainsString('no-store', (string) $answer->headers->get('Cache-Control'));
            self::assertStringContainsString('private', (string) $answer->headers->get('Cache-Control'));
            self::assertNotSame([], self::temporary());
            ob_start();
            $answer->sendContent();
            $zip = (string) ob_get_clean();
            self::assertSame((string) strlen($zip), $answer->headers->get('Content-Length'));
            unset($answer);
            gc_collect_cycles();
            self::assertSame([], self::temporary(), 'nothing stays in the temporary folder');

            $path = (string) tempnam(sys_get_temp_dir(), 'theme');
            $this->zips[] = $path;
            file_put_contents($path, $zip);
            $read = new \ZipArchive();
            self::assertTrue($read->open($path));
            self::assertSame($is, $read->getFromName('templates/a.twig'));
            $read->close();
        }
        $answer = $this->send($this->ada, 'HEAD', "/themes/{$name}/download");
        self::assertSame(200, $answer->getStatusCode());
        self::assertSame('', (string) $answer->getContent());
        unset($answer);
        gc_collect_cycles();
        self::assertSame([], self::temporary());
    }

    public function testWhatADownloadLeavesOutIsSaidFirst(): void
    {
        $files = ['templates/a.twig' => '{{ a|raw }}'];
        for ($i = 0; $i < 502; $i++) {
            $files["assets/{$i}.php"] = '';
        }
        $name = $this->theme($files);
        $this->edit($name, 'a.twig', 'x');
        $this->edit($name, 'custom.css', '.mine {}');
        $path = "/themes/{$name}/download/check";
        $said = $this->said(200, $this->ada, 'GET', $path);
        self::assertSame(['left_out', 'problems', 'more'], array_keys($said));
        self::assertCount(500, $said['left_out']);
        self::assertSame(['left_out' => 2, 'problems' => 0], $said['more']);
        self::assertSame(['file', 'line', 'message', 'refuses'], array_keys($said['problems'][0]));
        self::assertSame('templates/a.twig', $said['problems'][0]['file']);

        $said = $this->said(200, $this->ada, 'GET', "{$path}?overrides=1");
        self::assertSame([], $said['problems'], 'it is the edited one that is checked');
        self::assertSame(3, $said['more']['left_out']);
        self::assertSame([], self::temporary());
    }

    /** An administrator of the site's settings cannot have it, and nobody can have what is not there. */
    public function testADownloadOfNothing(): void
    {
        foreach (['/themes/no-such/download', '/themes/no-such/download/check'] as $path) {
            $said = $this->said(404, $this->ada, 'GET', $path);
            self::assertStringContainsString('no such theme', $said['message']);
        }
        foreach (['/themes/../download', '/themes/.installed/download', '/themes/a%2Fb/download'] as $path) {
            $this->said(404, $this->ada, 'GET', $path);
        }
    }

    public function testADownloadThatFailsLeavesNothing(): void
    {
        $name = $this->theme();
        $file = $this->themeDir($name);
        chmod($file, 0311);
        if (is_readable($file)) {
            self::markTestSkipped('This user is not held back by file permissions.');
        }
        foreach (['', '/check'] as $path) {
            $answer = $this->send($this->ada, 'GET', "/themes/{$name}/download{$path}");
            self::assertSame(500, $answer->getStatusCode(), (string) $answer->getContent());
            self::assertStringContainsString('could not make the zip', (string) $answer->getContent());
        }
        chmod($file, 0755);
        self::assertSame([], self::temporary());
    }

    /** @return list<string> */
    private static function temporary(): array
    {
        return glob(sys_get_temp_dir() . '/thallo-theme-zip-*') ?: [];
    }

    /** @return list<string> */
    private function everything(): array
    {
        clearstatcache(true);
        $found = [];
        foreach (['', '/.installed', '/.incoming-' . posix_geteuid()] as $folder) {
            foreach (@scandir($this->themesDir() . $folder) ?: [] as $entry) {
                $path = "{$this->themesDir()}{$folder}/{$entry}";
                $found[] = "{$folder}/{$entry} " . (int) @filemtime($path);
            }
        }
        return array_values(array_filter($found, static fn (string $f): bool => !str_contains($f, '/..')));
    }

    /** @return array<string,mixed> */
    private function card(string $name): array
    {
        return array_column($this->said(200, $this->ada, 'GET', '/themes')['cards'], null, 'name')[$name];
    }

    /** @return array<string,mixed> */
    private function copyReview(string $from, string $name): array
    {
        $body = ['from' => $from, 'name' => $name];
        return $this->said(200, $this->ada, 'POST', '/themes/duplicate/review', $body)['review'];
    }
}
