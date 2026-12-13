<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeChanges;

use PHPUnit\Framework\Attributes\DataProvider;
use Thallo\Contracts\Delivery\PreviewThemeValidator;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Integration\Themes\InstalledThemes;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\ThemeFixture;
use Thallo\Render\RenderContextExtension;
use Thallo\Render\Templates\TemplateLinter;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\Templates\ThemeCloner;
use Thallo\Render\Themes\Check\TemplateGraph;
use Thallo\Render\Themes\Check\ThemeCheck;
use Thallo\Render\Themes\Check\ThemeLoadCheck;
use Thallo\Render\Themes\OverrideCheck;
use Thallo\Render\Themes\Store\ThemeCleanup;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeReview;
use Thallo\Render\Themes\ThemeReviews;
use Thallo\Render\Themes\ThemeUploads;
use Thallo\Render\Themes\ThemeUsage;
use Thallo\Render\Themes\WorkspaceUse;
use Thallo\Tenancy\System\SystemFlags;

/** What an owner is shown before a theme is installed or copied, and what their confirmation is tied to. */
final class ThemeReviewTest extends AppTestCase
{
    use InstalledThemes;

    private const ADA = 'ada-uuid';

    /** A small theme in place of the shipped one, which takes a moment to read. */
    private ?string $default = null;

    protected function tearDown(): void
    {
        exec('chmod -R u+rwX ' . escapeshellarg($this->themesDir()) . ' && rm -rf '
            . escapeshellarg($this->themesDir() . '/.incoming'));
        $this->removeInstalledThemes();
        $this->container()->get(SettingsStore::class)->clearCache();
        parent::tearDown();
    }

    public function testAReviewNamesProblemsConflictsAndScripts(): void
    {
        $name = $this->free();
        $this->edit($name, 'entry/page.twig', "{% include 'partials/mine.twig' %}");
        $upload = $this->upload([
            'templates/index.twig' => "<main>\n{% include 'gone.twig' %}<p onclick=\"x()\"></p>",
            'templates/blocks/shortcode.twig' => 'left out',
            'assets/menu.js' => 'x',
        ], ['title' => 'Aurora', 'author' => 'Studio North']);
        $review = $this->reviews()->install($upload, self::ADA, $name)->toArray();

        self::assertFalse($review['installable']);
        self::assertSame(
            ['templates/index.twig', 2, 'include target "gone.twig" does not exist.'],
            array_slice(array_values($review['check']['problems'][0]), 0, 3),
        );
        self::assertSame(['assets/menu.js', 'templates/index.twig'], array_column($review['check']['scripts'], 'file'));
        self::assertSame(['templates/blocks/shortcode.twig'], $review['left_out']);
        self::assertSame(['Aurora', 'Studio North'], [$review['card']['title'], $review['card']['author']]);
        self::assertSame([['entry/page.twig', false]], array_map(
            static fn (array $row): array => [$row['file'], $row['refuses']],
            $review['conflicts'],
        ));
        $nobody = ['uuid' => null, 'name' => null, 'active' => true, 'chose' => false, 'live' => false];
        self::assertSame(
            [['workspace' => $nobody, 'files' => ['entry/page.twig'], 'more' => 0]],
            $review['overridden'],
        );
        self::assertSame(
            ['install', $name, null, null, [], []],
            [
                $review['action'], $review['destination'], $review['source'], $review['reserved'], $review['uses'],
                $review['goes_live_on'],
            ],
        );
    }

    public function testAGoodThemeUnderAFreeNameMayBeInstalled(): void
    {
        $name = $this->free();
        $review = $this->reviews()->install($this->upload(), self::ADA, $name);
        self::assertTrue($review->installable());
        self::assertSame([], $review->goesLiveOn);
        self::assertNull($this->changed($review));
        self::assertEquals($review, $this->reviews()->find($review->token, self::ADA, 'install'));
        self::assertSame(0600, fileperms($this->fileOf($review)) & 0777);
    }

    /** Installing it would change the site at once, so whoever confirms has to say so. */
    public function testANameThatIsChosenIsReservedAndGoesLive(): void
    {
        $name = $this->free();
        $this->choose(strtoupper($name));
        $this->edit(strtoupper($name), 'entry/page.twig', "{% include 'partials/mine.twig' %}");
        $review = $this->reviews()->install($this->upload(), self::ADA, $name);
        $shown = $review->toArray();

        self::assertCount(1, $review->goesLiveOn);
        self::assertSame(['default', $name], [$review->goesLiveOn[0]->before, $review->goesLiveOn[0]->after]);
        self::assertSame(['default', $name], [
            $shown['goes_live_on'][0]['before'], $shown['goes_live_on'][0]['after'],
        ]);
        self::assertFalse($shown['reserved']['render_theme']);
        self::assertCount(1, $shown['reserved']['workspaces']);
        self::assertFalse($review->installable(), 'the edit needs a file that the theme does not have');

        $this->choose(null);
        $shown = $this->reviews($name)->install($this->upload(), self::ADA, $name)->toArray();
        self::assertSame(['render_theme' => true, 'workspaces' => []], $shown['reserved']);
        self::assertCount(1, $shown['goes_live_on']);
    }

    /** Nothing in .incoming has an address, and the owner has no use for where it is. */
    public function testItHoldsNoUrlIntoTheUpload(): void
    {
        $upload = $this->upload(
            [
                'screenshot.png' => self::png(),
                'templates/index.twig' => "{% include '" . $this->themesDir() . "/a.twig' %}",
            ],
            ['stylesheets' => ['assets/site.css', 'assets/gone.css']],
        );
        $review = $this->reviews()->install($upload, self::ADA, $this->free());
        $all = (string) json_encode($review->toArray(), JSON_UNESCAPED_SLASHES);

        self::assertStringNotContainsString('.incoming', $all);
        self::assertStringNotContainsString($upload, $all);
        self::assertStringNotContainsString($this->appContext()->getBasePath(), $all);
        self::assertStringNotContainsString('/_thallo', $all);
        self::assertDoesNotMatchRegularExpression('~"[a-z_]*(?:url|path|dir)"~', $all);
        self::assertStringStartsWith('data:image/png;base64,', (string) $review->toArray()['screenshot']);
        self::assertSame([], array_diff(
            ['token', 'card', 'check', 'conflicts', 'overridden', 'uses', 'reserved', 'goes_live_on', 'screenshot',
                'destination', 'action', 'installable'],
            array_keys($review->toArray()),
        ));
    }

    /** It looks like the owner's own text, so it is shown as one line without signs that cannot be seen. */
    public function testTheThemesOwnTextsAreOnlyText(): void
    {
        $upload = $this->upload([], [
            'title' => "Au\u{202E}rora\u{0007}\u{200B}",
            'author' => "<img src=x onerror=alert(1)>\n\u{2066}https://evil.example/app/themes",
            'description' => str_repeat('é', 5000),
        ]);
        $card = $this->reviews()->install($upload, self::ADA, $this->free())->toArray()['card'];

        self::assertSame('Au rora', $card['title']);
        self::assertSame('<img src=x onerror=alert(1)> https://evil.example/app/themes', $card['author']);
        self::assertSame(300, mb_strlen($card['description']));
    }

    public function testAnEndlessListOfProblemsIsCutShort(): void
    {
        $upload = $this->upload(['templates/index.twig' => "{% include '" . str_repeat('n', 5000) . "' %}"
            . str_repeat("\n{% include 'gone.twig' %}", 700)]);
        $check = $this->reviews()->install($upload, self::ADA, $this->free())->toArray()['check'];

        self::assertCount(500, $check['problems']);
        self::assertSame(['problems' => 201], $check['more']);
        self::assertSame(500, mb_strlen($check['problems'][0]['message']));
        self::assertLessThan(200_000, strlen((string) json_encode($check)));
    }

    #[DataProvider('whatIsNoImage')]
    public function testAFakePngIsNotShown(string $bytes): void
    {
        $upload = $this->upload(['screenshot.png' => $bytes]);
        self::assertNull($this->reviews()->install($upload, self::ADA, $this->free())->toArray()['screenshot']);
    }

    /** What follows the end of an image may be a page or a script. */
    #[DataProvider('images')]
    public function testARealImageIsShownToItsEndOnly(string $type, string $bytes): void
    {
        $upload = $this->upload(['screenshot.png' => $bytes . '<script>alert(1)</script>']);
        $shown = $this->reviews()->install($upload, self::ADA, $this->free())->toArray()['screenshot'];
        self::assertSame("data:{$type};base64," . base64_encode($bytes), $shown);
    }

    /** @return iterable<string, array{string, string}> */
    public static function images(): iterable
    {
        yield 'PNG' => ['image/png', self::png()];
        // Drawn by GD, 24 by 16, and kept here: the server may not have it.
        yield 'JPEG' => ['image/jpeg', (string) base64_decode(
            '/9j/4AAQSkZJRgABAQEAYABgAAD//gA7Q1JFQVRPUjogZ2QtanBlZyB2MS4wICh1c2luZyBJSkcgSlBFRyB2OTApLCBxdWFs'
            . 'aXR5ID0gMjAK/9sAQwAoHB4jHhkoIyEjLSsoMDxkQTw3Nzx7WF1JZJGAmZaPgIyKoLTmw6Cq2q2KjMj/y9ru9f///5vB////'
            . '+v/m/f/4/9sAQwErLS08NTx2QUF2+KWMpfj4+Pj4+Pj4+Pj4+Pj4+Pj4+Pj4+Pj4+Pj4+Pj4+Pj4+Pj4+Pj4+Pj4+Pj4+Pj4'
            . '+Pj4/8AAEQgAEAAYAwEiAAIRAQMRAf/EAB8AAAEFAQEBAQEBAAAAAAAAAAABAgMEBQYHCAkKC//EALUQAAIBAwMCBAMFBQQE'
            . 'AAABfQECAwAEEQUSITFBBhNRYQcicRQygZGhCCNCscEVUtHwJDNicoIJChYXGBkaJSYnKCkqNDU2Nzg5OkNERUZHSElKU1RV'
            . 'VldYWVpjZGVmZ2hpanN0dXZ3eHl6g4SFhoeIiYqSk5SVlpeYmZqio6Slpqeoqaqys7S1tre4ubrCw8TFxsfIycrS09TV1tfY'
            . '2drh4uPk5ebn6Onq8fLz9PX29/j5+v/EAB8BAAMBAQEBAQEBAQEAAAAAAAABAgMEBQYHCAkKC//EALURAAIBAgQEAwQHBQQE'
            . 'AAECdwABAgMRBAUhMQYSQVEHYXETIjKBCBRCkaGxwQkjM1LwFWJy0QoWJDThJfEXGBkaJicoKSo1Njc4OTpDREVGR0hJSlNU'
            . 'VVZXWFlaY2RlZmdoaWpzdHV2d3h5eoKDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW'
            . '19jZ2uLj5OXm5+jp6vLz9PX29/j5+v/aAAwDAQACEQMRAD8ApWdpHPEWcsCGxwaLy0jgiDIWJLY5NV4riWFdsb4BOegoluJZ'
            . 'l2yPkA56Cs+WfNe+hpePLa2pFRRRWhmf/9k=',
            true
        )];
        yield 'WebP' => ['image/webp', (string) base64_decode(
            'UklGRmIAAABXRUJQVlA4IFYAAACwAwCdASoYABAAPzmEuVOvKKWisAgB4CcJbABTBNAAHHVknfGr+AD+6fkkkdn4VCW1e/up'
            . 'f6whGR9dfWltDHRyFWF/axoWPYW3/FT4Z4u6Z35FRZYAAA==',
            true
        )];
    }

    /** @return iterable<string, array{string}> */
    public static function whatIsNoImage(): iterable
    {
        yield 'an SVG' => ['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'];
        yield 'the head of a PNG on a page' => [substr(self::png(), 0, 33) . '<html><script>alert(1)</script></html>'];
        yield 'the head of a PNG and its end' => [substr(self::png(), 0, 33) . substr(self::png(), -12)];
        yield 'a GIF' => [(string) base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', true)];
        yield 'one of a billion pixels' => [self::png(40_000, 25_000)];
    }

    /** A second look, in this tab or another, is a review of its own. */
    public function testReviewingAgainLeavesTheFirstReviewAsItWas(): void
    {
        $reviews = $this->reviews();
        $name = $this->free();
        $first = $reviews->install($this->upload(), self::ADA, $name);
        $file = (string) file_get_contents($this->fileOf($first));
        $this->choose($name);
        $second = $reviews->again($first);

        self::assertNotSame($first->token, $second->token);
        self::assertSame([$first->upload, $name, 'install'], [$second->upload, $second->destination, $second->action]);
        self::assertCount(1, $second->goesLiveOn);
        self::assertSame($file, file_get_contents($this->fileOf($first)));
        self::assertEquals($first, $reviews->find($first->token, self::ADA, 'install'));
        self::assertNotNull($this->changed($first));
        self::assertNull($this->changed($second));
    }

    public function testATokenIsForOneUserOneActionAndOneHour(): void
    {
        $reviews = $this->reviews();
        $review = $reviews->install($this->upload(), self::ADA, $this->free());

        self::assertNotNull($reviews->find($review->token, self::ADA, 'install'));
        self::assertNull($reviews->find($review->token, 'eve-uuid', 'install'));
        self::assertNull($reviews->find($review->token, '', 'install'));
        self::assertNull($reviews->find($review->token, self::ADA, 'duplicate'));
        foreach (['', "../{$review->token}", "{$review->token}\n", "{$review->token}A", 'notes'] as $no) {
            self::assertNull($reviews->find($no, self::ADA, 'install'), $no);
        }
        foreach ([time() - 3599 => true, time() - 3600 => false, time() + 7200 => false] as $created => $isThere) {
            $this->store($review, ['created' => $created]);
            touch($this->fileOf($review), time() + 60);
            self::assertSame($isThere, $reviews->find($review->token, self::ADA, 'install') !== null);
        }
    }

    public function testAFileThatIsNoReviewIsNone(): void
    {
        $reviews = $this->reviews();
        $review = $reviews->install($this->upload(), self::ADA, $this->free());
        foreach (['', '{', 'null', '[]', '"x"', '{"token":"' . $review->token . '"}'] as $broken) {
            file_put_contents($this->fileOf($review), $broken);
            self::assertNull($reviews->find($review->token, self::ADA, 'install'), $broken);
        }
        // Another one's contents under this token.
        $other = $reviews->again($review);
        copy($this->fileOf($other), $this->fileOf($review));
        self::assertNull($reviews->find($review->token, self::ADA, 'install'));
    }

    public function testAUsedTokenIsGone(): void
    {
        $reviews = $this->reviews();
        $review = $reviews->install($this->upload(), self::ADA, $this->free());
        $again = $reviews->find($review->token, self::ADA, 'install');
        $reviews->used($review);

        self::assertNull($reviews->find($review->token, self::ADA, 'install'));
        self::assertNotNull($again);
        self::assertStringContainsString('already used', (string) $this->changed($again), 'found before it was used');
        $reviews->used($review);
    }

    public function testATakenNameANewRevisionAnEditedFolderANewUserAndANewOverrideEachChangeTheBinding(): void
    {
        $name = $this->free();
        $upload = $this->upload();
        $review = fn (): ThemeReview => $this->reviews()->install($upload, self::ADA, $name);

        $free = $review();
        $this->themeDirs[] = $this->themeDir($name);
        ThemeFixture::write($this->themeDir($name), $name);
        $this->assertChanged("Someone else made a theme called \"{$name}\"", $free);

        $folder = $review();
        self::assertStringContainsString('already a theme', (string) $folder->toArray()['taken']);
        self::assertFalse($folder->installable());
        $this->put($name, 'templates/index.twig', 'edited');
        $this->assertChanged("The files of \"{$name}\" were changed", $folder);

        $record = $this->record(ThemeRecord::installed($name, $this->version($name)));
        $installed = $review();
        $this->record($record->replacedBy($this->version($name)));
        $this->assertChanged("\"{$name}\" was replaced by someone else", $installed);

        $other = $this->free();
        $unused = $this->reviews()->install($upload, self::ADA, $other);
        $this->choose($other);
        $this->assertChanged("The site would now use \"{$other}\" as its theme.", $unused);

        $chosen = $this->reviews()->install($upload, self::ADA, $other);
        $this->edit($other, 'a.twig', 'one');
        $this->assertChanged("The Theme editor's changes to \"{$other}\" in this site", $chosen);
        $edited = $this->reviews()->install($upload, self::ADA, $other);
        $this->edit($other, 'a.twig', 'two');
        $this->assertChanged("The Theme editor's changes to \"{$other}\" in this site", $edited);

        $this->choose(null);
        $this->assertChanged("The site would no longer use \"{$other}\" as its theme.", $edited);
    }

    public function testAnAlteredUploadChangesTheBinding(): void
    {
        $upload = $this->upload(['templates/index.twig' => 'reviewed']);
        $review = $this->reviews()->install($upload, self::ADA, $this->free());
        $dir = (string) $this->container()->get(ThemeUploads::class)->dir($upload, self::ADA);
        self::assertNull($this->changed($review));

        file_put_contents($dir . '/templates/index.twig', 'REVIEWED');
        $this->assertChanged('The files of the upload are not the ones you reviewed.', $review);
        file_put_contents($dir . '/templates/index.twig', 'reviewed');
        self::assertNull($this->changed($review));
        symlink('/etc/hosts', $dir . '/assets/hosts.txt');
        $this->assertChanged('The files of the upload are not the ones you reviewed.', $review);
        unlink($dir . '/assets/hosts.txt');

        $this->container()->get(ThemeUploads::class)->discard($upload, self::ADA);
        $this->assertChanged('The upload is no longer there.', $review);
        $this->expectException(\InvalidArgumentException::class);
        $this->reviews()->again($review);
    }

    public function testAnEditedSourceChangesADuplicatesBinding(): void
    {
        $source = $this->theme(['templates/index.twig' => 'x']);
        $name = $this->free();
        $review = $this->reviews()->duplicate($source, self::ADA, $name);
        self::assertTrue($review->installable());
        self::assertSame([$source, null], [$review->source, $review->upload]);
        self::assertNull($this->changed($review));
        $this->put($source, 'templates/index.twig', 'y');
        $this->assertChanged("The files of \"{$source}\" were changed", $review);

        $record = $this->installed();
        $review = $this->reviews()->duplicate($record->name, self::ADA, $name);
        $this->replaced($record, []);
        $this->assertChanged("\"{$record->name}\" was replaced by someone else", $review);
    }

    /** Its own files are trusted as they are today, with links and templates an upload could not have. */
    public function testWhatCanBeCopiedTodayStillCan(): void
    {
        $source = $this->theme(['templates/index.twig' => "{{ nope() }}", 'assets/a.txt' => 'x']);
        symlink('a.txt', $this->themeDir($source) . '/assets/b.txt');
        $review = $this->reviews()->duplicate($source, self::ADA, $this->free())->toArray();
        self::assertNotSame([], $review['check']['problems']);
        self::assertTrue($review['installable']);

        $broken = $this->theme([], ['settings' => ['sidebar' => true]]);
        self::assertFalse($this->reviews()->duplicate($broken, self::ADA, $this->free())->installable());
        self::assertTrue($this->reviews()->duplicate('default', self::ADA, $this->free())->installable());
    }

    /**
     * Whatever is wrong with a theme of the site, Duplicate copies it or not as it did before there were
     * reviews, also when there is no time for the check.
     *
     * @param ?\Closure(string): void $spoil
     * @param array<string,string> $files
     * @param array<string,mixed> $json
     */
    #[DataProvider('sources')]
    public function testDuplicateCopiesWhatTheClonerCopies(
        bool $copies,
        array $files = [],
        array $json = [],
        ?\Closure $spoil = null,
    ): void {
        $source = $this->theme($files, $json);
        $dir = $this->themeDir($source);
        if ($spoil !== null) {
            $spoil($dir);
        }
        $name = $this->free();
        $inTime = $this->reviews()->duplicate($source, self::ADA, $name);
        $late = $this->reviews(seconds: 0.0)->duplicate($source, self::ADA, $name);
        $this->themeDirs[] = $this->themeDir($name);
        try {
            $this->container()->get(ThemeCloner::class)->clone($name, $source);
            $copied = true;
        } catch (\InvalidArgumentException) {
            $copied = false;
        }
        self::assertSame($copies, $copied);
        self::assertSame($copies, $inTime->installable());
        self::assertSame($copies, $late->installable());
        $problems = array_column($late->toArray()['check']['problems'], 'message');
        self::assertStringContainsString('too long', (string) end($problems), 'shown all the same');
        self::assertCount($copies ? 1 : 2, $problems, 'and why it cannot be copied');
        self::assertFalse($late->toArray()['check']['passes']);
    }

    /** @return iterable<string, array{0: bool, 1?: array<string,string>, 2?: array<string,mixed>, 3?: \Closure}> */
    public static function sources(): iterable
    {
        $sheet = ['stylesheets' => ['assets/site.css']];
        yield 'nothing' => [true];
        yield 'a template' => [true, ['templates/index.twig' => "{% include 'gone.twig' %}{{ nope() }}"]];
        yield 'too many styles to check' => [
            true, ['assets/site.css' => '/*' . str_repeat('x', 9 * 1024 * 1024) . '*/'], $sheet,
        ];
        yield 'a stylesheet that is not there' => [true, [], $sheet];
        yield 'a stylesheet that the site refuses' => [
            false, ['assets/site.css' => '@import url("other.css");'], $sheet,
        ];
        yield 'its settings' => [false, [], ['settings' => ['sidebar' => true]]];
        yield 'no templates' => [false, [], [], static function (string $dir): void {
            exec('rm -rf ' . escapeshellarg("{$dir}/templates"));
        }];
    }

    /** Not a byte of it could be copied, so there is nothing to review either. */
    public function testAFileThatCannotBeReadStopsBoth(): void
    {
        $source = $this->theme(['assets/site.css' => '.a {}'], ['stylesheets' => ['assets/site.css']]);
        $file = $this->themeDir($source) . '/assets/site.css';
        chmod($file, 0);
        if (is_readable($file)) {
            self::markTestSkipped('This user is not held back by file permissions.');
        }
        $refused = 0;
        foreach (
            [
                fn () => $this->reviews()->duplicate($source, self::ADA, $this->free()),
                fn () => $this->container()->get(ThemeCloner::class)->clone($this->free(), $source),
            ] as $copy
        ) {
            try {
                $copy();
            } catch (\InvalidArgumentException) {
                $refused++;
            }
        }
        self::assertSame(2, $refused);
    }

    /** The shipped theme was never checked before it was copied. */
    public function testTheShippedThemeIsCopiedWithNoTimeLeft(): void
    {
        self::assertTrue($this->reviews(seconds: 0.0)->duplicate('default', self::ADA, $this->free())->installable());
    }

    /** It leads nowhere today. A site that is set to it would go live on the copy without a word. */
    public function testDuplicateRefusesANameADanglingLinkLeadsTo(): void
    {
        $name = $this->free();
        $source = $this->theme();
        $before = $this->reviews()->duplicate($source, self::ADA, $name);
        $link = $this->free();
        $chain = $this->free();
        array_push($this->themeDirs, $this->themeDir($link), $this->themeDir($chain));
        symlink("../themes/{$name}/", $this->themeDir($link));
        symlink($this->themeDir($link), $this->themeDir($chain));

        $this->assertChanged('The links in the themes folder', $before);
        $review = $this->reviews()->duplicate($source, self::ADA, $name);
        self::assertStringContainsString('link', (string) $review->toArray()['taken']);
        self::assertCount(2, $review->binding()['there']['links']);
        // An install makes no folder for it to lead to.
        self::assertNull($this->reviews()->install($this->upload(), self::ADA, $name)->toArray()['taken']);
    }

    public function testANameInAnotherCaseAndABrokenRecordAreTaken(): void
    {
        $name = $this->free();
        $this->themeDirs[] = $this->themeDir(strtoupper($name));
        mkdir($this->themeDir(strtoupper($name)));
        $upload = $this->upload();
        self::assertNotNull($this->reviews()->install($upload, self::ADA, $name)->toArray()['taken']);

        $broken = $this->installed()->name;
        file_put_contents("{$this->themesDir()}/.installed/{$broken}.json", '{');
        $taken = (string) $this->reviews()->install($upload, self::ADA, $broken)->toArray()['taken'];
        self::assertStringContainsString('cannot be read', $taken);

        // The next change of a theme clears a deleted one away before it looks.
        $deleted = $this->installed();
        $this->record($deleted->markDeleted());
        $review = $this->reviews()->install($upload, self::ADA, $deleted->name);
        self::assertTrue($review->installable());
        unlink("{$this->themesDir()}/.installed/{$deleted->name}.json");
        self::assertNull($this->changed($review));
    }

    #[DataProvider('whatIsNoName')]
    public function testWhatCannotBeANameIsRefused(string $name): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->reviews()->install($this->upload(), self::ADA, $name);
    }

    /** @return iterable<string, array{string}> */
    public static function whatIsNoName(): iterable
    {
        yield 'the shipped one' => ['default'];
        yield 'nothing' => [''];
        yield 'a path' => ['../aurora'];
        yield 'capitals' => ['Aurora'];
        yield 'a hidden folder' => ['.incoming'];
        yield 'a line break after it' => ["aurora\n"];
        yield 'very long' => [str_repeat('a', 201)];
    }

    #[DataProvider('whatIsNoSource')]
    public function testOnlyAThemeThatIsThereCanBeCopied(string $from): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->reviews()->duplicate($from, self::ADA, $this->free());
    }

    /** @return iterable<string, array{string}> */
    public static function whatIsNoSource(): iterable
    {
        yield 'none' => ['no-such-theme'];
        yield 'a path' => ['../config'];
        yield 'what waits' => ['.incoming'];
    }

    public function testAnotherUsersUploadCannotBeReviewed(): void
    {
        $upload = $this->upload();
        $this->expectException(\InvalidArgumentException::class);
        $this->reviews()->install($upload, 'eve-uuid', $this->free());
    }

    public function testAThemeThatTakesTooLongToCheckCannotBeInstalled(): void
    {
        $review = $this->reviews(seconds: 0.0)->install($this->upload(), self::ADA, $this->free());
        self::assertFalse($review->installable());
        self::assertStringContainsString('too long', $review->toArray()['check']['problems'][0]['message']);
        self::assertCount(1, $review->toArray()['check']['problems']);
        self::assertNull($this->changed($review));
        $large = ['assets/site.css' => '/*' . str_repeat('x', 9 * 1024 * 1024) . '*/'];
        $review = $this->reviews()->install($this->upload($large, [
            'stylesheets' => ['assets/site.css'],
        ]), self::ADA, $this->free());
        self::assertFalse($review->installable());
    }

    /** Whoever confirms would put edits on the live site that nobody could check. */
    public function testEditsThatThereWasNoTimeForStopACopyOnlyWhereItGoesLive(): void
    {
        $source = $this->theme();
        $name = $this->free();
        $late = fn (): ThemeReview => $this->reviews(seconds: 0.0)->duplicate($source, self::ADA, $name);
        $this->edit($name, 'entry/page.twig', 'works');
        self::assertTrue($late()->installable(), 'nobody uses the theme');

        $this->choose($name);
        $review = $late();
        self::assertFalse($review->installable());
        $conflict = $review->toArray()['conflicts'][0];
        self::assertTrue($conflict['refuses']);
        self::assertStringContainsString('could not be checked', $conflict['message']);
        self::assertTrue($this->reviews()->duplicate($source, self::ADA, $name)->installable(), 'with time');

        (new TemplateRepository($this->connection()))->deactivate($name, 'entry/page.twig');
        self::assertTrue($late()->installable(), 'there is nothing to check');
    }

    /** A user who looks again and again has only their own oldest to lose. */
    public function testOneUsersReviewsNeverPushOutAnothers(): void
    {
        $reviews = $this->reviews();
        $review = $reviews->install($this->upload(), self::ADA, $this->free());
        $bobs = $this->plant($review, 'bob "the" builder', time() - 3000);
        $first = $this->plant($review, self::ADA, time() - 2000);
        for ($i = 0; $i < ThemeReviews::MOST_PER_USER; $i++) {
            $this->plant($review, self::ADA, time() - 1000 + $i);
        }
        $notes = dirname($this->fileOf($review)) . '/notes.txt';
        file_put_contents($notes, 'x');
        $next = $reviews->again($review);

        self::assertNotNull($reviews->find($bobs, 'bob "the" builder', 'install'));
        self::assertNull($reviews->find($first, self::ADA, 'install'));
        self::assertNotNull($reviews->find($review->token, self::ADA, 'install'), 'the newest but one');
        self::assertNotNull($reviews->find($next->token, self::ADA, 'install'));
        self::assertCount(ThemeReviews::MOST_PER_USER + 1, $this->kept());
        self::assertFileExists($notes);
    }

    /** Many users together: whoever has the most gives way. */
    public function testASiteKeepsOnlySoManyAndTakesFromWhoeverHasTheMost(): void
    {
        $reviews = $this->reviews();
        $review = $reviews->install($this->upload(), self::ADA, $this->free());
        $bobs = $this->plant($review, 'bob', time() - 3500);
        $most = [];
        for ($i = 0; $i < ThemeReviews::MOST_PER_USER; $i++) {
            $most[] = $this->plant($review, 'carol', time() - 3000 + $i);
        }
        for ($user = 0; count($this->kept()) < ThemeReviews::MOST; $user++) {
            for ($i = 0; $i < ThemeReviews::MOST_PER_USER - 1 && count($this->kept()) < ThemeReviews::MOST; $i++) {
                $this->plant($review, "user{$user}", time() - 3400 + $i);
            }
        }
        $reviews->again($review);

        self::assertCount(ThemeReviews::MOST, $this->kept());
        self::assertNotNull($reviews->find($bobs, 'bob', 'install'), 'the oldest of all');
        self::assertNull($reviews->find($most[0], 'carol', 'install'));
        self::assertNotNull($reviews->find($most[1], 'carol', 'install'));
    }

    /** The edit goes while the review is made. What it says of the workspaces is one moment's all the same. */
    public function testWhatIsShownOfTheWorkspacesIsWhatWasReadForTheBinding(): void
    {
        $name = $this->free();
        $this->choose($name);
        $this->edit($name, 'entry/page.twig', 'x');
        $review = $this->reviews(
            during: fn (): bool => (new TemplateRepository($this->connection()))
                ->deactivate($name, 'entry/page.twig'),
        )->install($this->upload(), self::ADA, $name);

        self::assertNotSame([], $review->binding()['workspaces'][0]['overrides']);
        self::assertSame(['entry/page.twig'], $review->toArray()['overridden'][0]['files'] ?? null);
        $this->assertChanged("The Theme editor's changes to", $review);
    }

    public function testItSaysHowManyConflictsAndEditsAreNotShown(): void
    {
        $name = $this->free();
        $this->edit($name, 'a.twig', str_repeat("{% include 'gone.twig' %}\n", 10));
        $few = $this->reviews()->install($this->upload(), self::ADA, $name)->toArray();
        self::assertSame([], $few['more']);
        self::assertSame(0, $few['overridden'][0]['more']);

        for ($i = 0; $i < 503; $i++) {
            $this->edit($name, "entry/e{$i}.twig", "{% include 'gone{$i}.twig' %}");
        }
        $many = $this->reviews()->install($this->upload(), self::ADA, $name)->toArray();
        self::assertCount(500, $many['conflicts']);
        self::assertGreaterThanOrEqual(3, $many['more']['conflicts']);
        self::assertCount(500, $many['overridden'][0]['files']);
        self::assertSame(4, $many['overridden'][0]['more']);
    }

    public function testAReviewWithADamagedPartIsNone(): void
    {
        $name = $this->free();
        $this->choose($name);
        $this->edit($name, 'a.twig', 'x');
        $review = $this->reviews()->install($this->upload(), self::ADA, $name);
        self::assertNotNull($this->reviews()->find($review->token, self::ADA, 'install'));
        $file = $this->fileOf($review);
        $stored = json_decode((string) file_get_contents($file), true);
        $reviews = $this->reviews();
        foreach (self::damages() as $place => $damage) {
            file_put_contents($file, json_encode($damage($stored)));
            self::assertNull($reviews->find($review->token, self::ADA, 'install'), $place);
        }
        file_put_contents($file, json_encode($stored));
        self::assertNotNull($reviews->find($review->token, self::ADA, 'install'));
    }

    /** @return iterable<string, \Closure(array<string,mixed>): array<string,mixed>> */
    private static function damages(): iterable
    {
        $places = [
            'binding', 'binding.upload', 'binding.upload.id', 'binding.upload.files', 'binding.source',
            'binding.there', 'binding.there.revision', 'binding.there.folders', 'binding.there.links',
            'binding.render_theme', 'binding.workspaces', 'binding.workspaces.0', 'binding.workspaces.0.uuid',
            'binding.workspaces.0.active', 'binding.workspaces.0.choice', 'binding.workspaces.0.before',
            'binding.workspaces.0.after', 'binding.workspaces.0.overrides', 'shown', 'shown.installable',
            'shown.taken', 'shown.uses', 'shown.uses.0', 'shown.uses.0.name', 'shown.goes_live_on',
            'shown.goes_live_on.0', 'shown.goes_live_on.0.workspace', 'shown.card', 'shown.check',
            'shown.conflicts', 'shown.overridden', 'shown.reserved', 'shown.screenshot', 'shown.left_out',
            'shown.more', 'goes_live_on', 'goes_live_on.0', 'goes_live_on.0.workspace',
            'goes_live_on.0.workspace.uuid', 'goes_live_on.0.before',
        ];
        foreach ($places as $place) {
            yield $place => static function (array $stored) use ($place): array {
                $at = &$stored;
                foreach (explode('.', $place) as $step) {
                    self::assertIsArray($at);
                    self::assertArrayHasKey($step, $at, $place);
                    $at = &$at[$step];
                }
                $at = 7;
                return $stored;
            };
        }
        foreach (['binding.there', 'binding.workspaces', 'shown.uses', 'shown.installable'] as $place) {
            yield "no {$place}" => static function (array $stored) use ($place): array {
                [$part, $key] = explode('.', $place);
                unset($stored[$part][$key]);
                return $stored;
            };
        }
    }

    /** The services as the site has them, over the shipped default theme. */
    public function testTheSitesOwnServicesReviewAnUpload(): void
    {
        $review = $this->container()->get(ThemeReviews::class)->install($this->upload(), self::ADA, $this->free());
        self::assertTrue($review->installable());
        self::assertSame([], $review->toArray()['check']['problems']);
    }

    /** With the lock it has there. */
    public function testTheSitesOwnCleanupFinishesADeletedTheme(): void
    {
        $deleted = $this->installed();
        $this->record($deleted->markDeleted());
        $lock = $this->container()->get(ThemeChangeLock::class);
        $lock->exclusive(fn () => $this->container()->get(ThemeCleanup::class)->run());
        self::assertFileDoesNotExist("{$this->themesDir()}/.installed/{$deleted->name}.json");
        self::assertDirectoryDoesNotExist("{$this->themesDir()}/.installed/{$deleted->name}");
        $this->expectException(\LogicException::class);
        $this->record($this->installed()->markDeleted());
        $this->container()->get(ThemeCleanup::class)->run();
    }

    /** As an operation asks: inside the lock, which also clears what was remembered. */
    private function changed(ThemeReview $review): ?string
    {
        return $this->container()->get(ThemeChangeLock::class)
            ->exclusive(fn (): ?string => $this->reviews()->changedSince($review));
    }

    private function assertChanged(string $says, ThemeReview $review): void
    {
        $why = (string) $this->changed($review);
        self::assertStringContainsString($says, $why);
        self::assertStringNotContainsString($this->themesDir(), $why);
    }

    /** @param ?\Closure(): mixed $during what happens once the edits are checked */
    private function reviews(
        string $renderTheme = 'default',
        float $seconds = 20.0,
        ?\Closure $during = null,
    ): ThemeReviews {
        $default = $this->themeDir($this->default ??= $this->theme(['templates/layout.twig' => 'x']));
        $themes = $this->container()->get(ThemeResolver::class);
        $usage = new ThemeUsage(
            $this->connection(),
            $this->container()->get(SystemFlags::class),
            $this->container()->get(PreviewThemeValidator::class),
            $themes,
            $renderTheme,
        );
        $graph = fn (): TemplateGraph => $this->container()->get(TemplateGraph::class);
        $graphOfEdits = static function () use ($graph, $during): TemplateGraph {
            $during === null ?: $during();
            return $graph();
        };
        return new ThemeReviews(
            $this->themesDir(),
            $this->container()->get(ThemeIncoming::class),
            $this->container()->get(ThemeUploads::class),
            $themes,
            $usage,
            new ThemeCheck(
                $this->container()->get(ThemeLoadCheck::class),
                new TemplateLinter($this->container()->get(RenderContextExtension::class)),
                $graph(),
                [],
                $default,
            ),
            new OverrideCheck($usage, $themes, $graphOfEdits, [], $default, static fn (): string => ''),
            $seconds,
        );
    }

    /**
     * @param array<string,string> $files
     * @param array<string,mixed> $json
     */
    private function upload(array $files = [], array $json = []): string
    {
        $path = tempnam(sys_get_temp_dir(), 'theme');
        self::assertIsString($path);
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        $files += [
            'theme.json' => ThemeFixture::json('whatever', $json),
            'templates/a.twig' => 'a',
            'assets/site.css' => '.a {}',
        ];
        foreach ($files as $file => $contents) {
            $zip->addFromString($file, $contents);
        }
        $zip->close();
        try {
            return $this->container()->get(ThemeUploads::class)->stage($path, self::ADA);
        } finally {
            unlink($path);
        }
    }

    /** A name nothing has. */
    private function free(): string
    {
        return 'free' . bin2hex(random_bytes(4));
    }

    private function choose(?string $theme): void
    {
        $this->container()->get(SettingsStore::class)->putMany(['theme' => $theme]);
    }

    private function edit(string $theme, string $path, string $source): void
    {
        (new TemplateRepository($this->connection()))->save($theme, $path, $source, null);
    }

    private function fileOf(ThemeReview $review): string
    {
        return "{$this->themesDir()}/.incoming/reviews/{$review->token}.json";
    }

    /** A copy of a stored review that another user has, or had some time ago. */
    private function plant(ThemeReview $review, string $user, int $created): string
    {
        $token = bin2hex(random_bytes(16));
        $stored = ['token' => $token, 'user' => $user, 'created' => $created] + $review->toStored();
        file_put_contents(dirname($this->fileOf($review)) . "/{$token}.json", json_encode($stored));
        return $token;
    }

    /** @return list<string> */
    private function kept(): array
    {
        return glob("{$this->themesDir()}/.incoming/reviews/*.json") ?: [];
    }

    /** @param array<string,mixed> $changes */
    private function store(ThemeReview $review, array $changes): void
    {
        $file = $this->fileOf($review);
        file_put_contents($file, json_encode(
            $changes + json_decode((string) file_get_contents($file), true),
        ));
    }

    /** One pixel, or a file that says it has so many. */
    private static function png(int $width = 1, int $height = 1): string
    {
        $chunk = static fn (string $type, string $data): string
            => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
        return "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
            . $chunk('IDAT', (string) gzcompress("\0\xFF\0\0")) . $chunk('IEND', '');
    }
}
