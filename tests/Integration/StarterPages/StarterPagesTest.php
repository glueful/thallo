<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\StarterPages;

use Glueful\Application;
use Glueful\Helpers\Utils;
use Glueful\Storage\StorageManager;
use Glueful\Validation\ValidationException;
use Psr\Log\AbstractLogger;
use Thallo\Core\Content\Http\DTOs\Responses\Patterns\StarterPageData;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Contracts\Capability\Capability;
use Thallo\Contracts\Capability\CapabilityAvailability;
use Thallo\Contracts\Capability\CapabilityRegistry;
use Thallo\Contracts\ThemeBlocks\ThemeInEffect;
use Thallo\Core\Content\Http\Controllers\PatternController;
use Thallo\Core\Content\Patterns\PatternLibrary;
use Thallo\Core\Content\Patterns\StarterPageInserter;
use Thallo\Core\Content\Patterns\StarterPageNotReady;
use Thallo\Core\Content\Patterns\ThemePages;
use Thallo\Core\Content\Validation\FieldValidator;
use Thallo\Core\Tests\Integration\ThemeBlocksLive\ChangesOfTheme;
use Thallo\Core\Tests\Integration\ThemeReplacement\ReplacedThemes;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Render\Themes\Store\ThemeRecords;

/** A theme's starter pages in the Templates library, and the copy the editor inserts. */
final class StarterPagesTest extends AppTestCase
{
    use ChangesOfTheme;
    use ReplacedThemes {
        ReplacedThemes::choose insteadof ChangesOfTheme;
    }

    /** @var list<string> what the logger was told */
    private array $logged = [];

    protected function tearDown(): void
    {
        foreach ($this->installed as $name) {
            @unlink("{$this->themesDir()}/.installed/{$name}.waiting.json");
        }
        $this->removeReviewedThemes();
        $this->connection()->table('media_meta')->where('id', '>', 0)->delete();
        $this->container()->get(Request::class)->attributes->remove('user');
        parent::tearDown();
    }

    private static function png(int $red, int $green, int $blue): string
    {
        $image = imagecreatetruecolor(4, 4);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, $red, $green, $blue));
        ob_start();
        imagepng($image);
        return (string) ob_get_clean();
    }

    /** @param array<string,mixed> $page */
    private static function json(array $page): string
    {
        return json_encode(['format' => 1] + $page, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /** @return array<string,mixed> a page with the theme's own blocks, a nested one, and two pictures */
    private static function home(array $more = []): array
    {
        return $more + [
            'label' => 'Shop home',
            'category' => 'Shop',
            'description' => 'A home for a shop.',
            'preview' => 'img/a.png',
            'placeholders' => [['at' => [2, 'data', 'caption'], 'kind' => 'link', 'label' => 'Where it goes']],
            'blocks' => [
                ['type' => 'shop_note', 'data' => ['text' => 'Welcome'], 'settings' => []],
                ['type' => 'shop_box', 'data' => ['inner' => [
                    ['type' => 'image', 'data' => ['image' => ['theme_asset' => 'img/a.png', 'alt' => 'Red']],
                        'settings' => []],
                ]], 'settings' => []],
                ['type' => 'image', 'data' => [
                    'image' => ['theme_asset' => 'img/b.png', 'alt' => 'Blue'], 'caption' => '',
                ], 'settings' => []],
                ['type' => 'image', 'data' => ['image' => ['theme_asset' => 'img/a.png', 'alt' => 'Red again']],
                    'settings' => []],
            ],
        ];
    }

    /** @return array<string,string> a theme with two blocks of its own, two pictures and its home page */
    private static function shop(array $pages = []): array
    {
        return [
            'blocks/shop_note.json' => self::json([
                'label' => 'Note', 'fields' => [['name' => 'text', 'type' => 'string']],
            ]),
            'templates/blocks/shop_note.twig' => '[N:{{ data.text }}]',
            'blocks/shop_box.json' => self::json([
                'label' => 'Box', 'fields' => [['name' => 'inner', 'type' => 'blocks']],
            ]),
            'templates/blocks/shop_box.twig' => "<i{{ slot_attrs('inner') }}>{{ blocks(data.inner|default([])) }}</i>",
            'assets/img/a.png' => self::png(200, 0, 0),
            'assets/img/b.png' => self::png(0, 0, 200),
        ] + array_map(self::json(...), $pages + ['pages/home.json' => self::home()]);
    }

    private function live(array $files): string
    {
        $this->replaceWorld();
        // The request of the editor who asks: an upload records who made it, from this app's request.
        Utils::setContext($this->appContext());
        $this->container()->get(Request::class)->attributes->set('user', ['uuid' => self::ADA]);
        $name = $this->installed($files)->name;
        $answer = $this->save(['theme' => $name]);
        self::assertSame(200, $answer->getStatusCode(), (string) $answer->getContent());
        $this->nextRequest();
        return $name;
    }

    /** @return list<array<string,mixed>> */
    private function published(string $entry): array
    {
        $fields = json_decode((string) $this->row(
            'entry_versions',
            ['uuid' => $this->publishedVersionUuid($entry)],
        )['fields'], true, flags: JSON_THROW_ON_ERROR);
        return $fields['body'];
    }

    /** @param array<string,string> $files */
    private function replaceConfirmed(string $name, string $says, array $files): void
    {
        $review = $this->replaceReview($name, $says, $files);
        $this->services()->changes()->replace($review->token, self::ADA, true, $review->search);
        $this->nextRequest();
    }

    private function restoreConfirmed(string $name): void
    {
        $review = $this->services()->reviews()->restore($name, self::ADA);
        $this->services()->changes()->restore($review->token, self::ADA, true, $review->search);
        $this->nextRequest();
    }

    private function logger(): AbstractLogger
    {
        $logged = &$this->logged;
        return new class ($logged) extends AbstractLogger {
            /** @param list<string> $logged */
            public function __construct(private array &$logged)
            {
            }

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->logged[] = $message . ' ' . json_encode($context, JSON_UNESCAPED_SLASHES);
            }
        };
    }

    private function pages(?CapabilityRegistry $capabilities = null): ThemePages
    {
        return new ThemePages(
            $this->container()->get(ThemeInEffect::class),
            $capabilities ?? $this->container()->get(CapabilityRegistry::class),
            $this->container()->get(FieldValidator::class),
            $this->logger(),
        );
    }

    /** The library as the container makes it, with these starter pages. */
    private function library(?ThemePages $pages = null): PatternLibrary
    {
        $arguments = [];
        foreach ((new \ReflectionMethod(PatternLibrary::class, '__construct'))->getParameters() as $parameter) {
            $type = (string) $parameter->getType()?->getName();
            $arguments[] = match (true) {
                $type === ThemePages::class => $pages ?? $this->pages(),
                $this->container()->has($type) => $this->container()->get($type),
                default => $parameter->getDefaultValue(),
            };
        }
        return new PatternLibrary(...$arguments);
    }

    /** @param ?\Closure(string,string,?string):string $store */
    private function inserter(?\Closure $store = null, ?ThemePages $pages = null): StarterPageInserter
    {
        $pages ??= $this->pages();
        return new StarterPageInserter(
            $this->library($pages),
            $pages,
            $this->connection(),
            $this->appContext(),
            $store,
        );
    }

    /** @return array<string,mixed> */
    private function insert(string $slug, bool $mayUpload = true, ?StarterPageInserter $inserter = null): array
    {
        $page = ($inserter ?? $this->inserter())->insert($slug, $mayUpload, self::ADA);
        self::assertIsArray($page, "{$slug} is offered");
        return $page;
    }

    /** @return array<string,array<string,mixed>> the library's theme pages by slug */
    private function offered(?PatternLibrary $library = null): array
    {
        $out = [];
        foreach (($library ?? $this->library())->all() as $entry) {
            if (str_starts_with((string) $entry['slug'], ThemePages::PREFIX)) {
                $out[$entry['slug']] = $entry;
            }
        }
        return $out;
    }

    private function activeBlobs(): int
    {
        return $this->connection()->table('blobs')->where('status', '=', 'active')->count();
    }

    /** @return list<string> every id in the blocks, at any depth */
    private static function ids(array $blocks): array
    {
        $ids = [];
        array_walk_recursive($blocks, static function (mixed $value, int|string $key) use (&$ids): void {
            if ($key === 'id') {
                $ids[] = (string) $value;
            }
        });
        return $ids;
    }

    /** @return array{0:string,1:string,2:string} the media ids of the two pictures, as the blocks have them */
    private static function pictures(array $blocks): array
    {
        return [
            (string) ($blocks[1]['data']['inner'][0]['data']['image'] ?? ''),
            (string) ($blocks[2]['data']['image'] ?? ''),
            (string) ($blocks[3]['data']['image'] ?? ''),
        ];
    }

    /**
     * A picture carries no workspace, and the admin may edit another one than its address belongs to: the
     * card's picture is found by the theme's name, whichever theme that address's site draws.
     */
    public function testTheCardsPictureIsFoundByTheThemesNameWhateverTheSiteDraws(): void
    {
        $name = $this->live(self::shop(['pages/plain.json' => self::home(['label' => 'Plain', 'preview' => null])]));
        $url = $this->offered()["theme:{$name}:home"]['preview'];
        self::assertNull($this->offered()["theme:{$name}:plain"]['preview']);
        $this->choose('default');
        $this->nextRequest();
        $answer = self::ask(new Application($this->appContext()), $url);
        self::assertSame(200, $answer->getStatusCode());
        self::assertSame('image/png', $answer->headers->get('Content-Type'));
        self::assertSame('nosniff', $answer->headers->get('X-Content-Type-Options'));
        self::assertSame(self::png(200, 0, 0), $answer->getContent());

        foreach (
            [
                "/_thallo/theme-page-preview/{$name}/plain", "/_thallo/theme-page-preview/{$name}/nosuch",
                '/_thallo/theme-page-preview/nosuchtheme/home', "/_thallo/theme-page-preview/{$name}/..%2Fhome",
            ] as $none
        ) {
            $this->nextRequest();
            $missing = self::ask(new Application($this->appContext()), $none);
            self::assertSame(404, $missing->getStatusCode(), $none);
            if (!str_contains($none, '%2F')) { // a path never reaches the route: the router answers it
                self::assertStringContainsString('no-store', (string) $missing->headers->get('Cache-Control'), $none);
            }
        }
    }

    public function testItIsInTheLibraryOfItsWorkspaceOnlyAndAfterThePacks(): void
    {
        $name = $this->live(self::shop());
        $all = $this->library()->all();
        $slugs = array_column($all, 'slug');
        $mine = "theme:{$name}:home";
        $at = array_search($mine, $slugs, true);
        self::assertIsInt($at, implode(', ', $slugs));
        foreach ($all as $i => $entry) {
            if ($i > $at) {
                self::assertTrue($entry['saved'], "{$entry['slug']} comes after the theme's pages");
            } elseif ($entry['kind'] === 'page' && $i !== $at) {
                self::assertFalse(str_starts_with($entry['slug'], ThemePages::PREFIX));
            }
        }
        $entry = $all[$at];
        self::assertSame('Shop home', $entry['label']);
        self::assertSame('Shop', $entry['category']);
        self::assertSame('page', $entry['kind']);
        self::assertSame('page', $entry['scope']);
        self::assertTrue($entry['insert']);
        self::assertSame(self::home()['placeholders'], $entry['placeholders']);
        self::assertMatchesRegularExpression(
            "~^/_thallo/theme-page-preview/{$name}/home\\?v=\\d+$~",
            $entry['preview'],
        );
        self::assertSame([], self::ids($entry['blocks']));
        self::assertNull($entry['blocks'][2]['data']['image'], 'no pictures in the list');

        // Another theme's pages are not this workspace's, and the default theme has none.
        $other = $this->installed(self::shop(['pages/home.json' => self::home(['label' => 'Other'])]))->name;
        self::assertSame([$mine], array_keys($this->offered()));
        $this->choose($other);
        self::assertSame(["theme:{$other}:home"], array_keys($this->offered()));
        $this->choose('default');
        self::assertSame([], $this->offered());
    }

    public function testInsertingMakesNoEntryAndGivesValidBlocks(): void
    {
        $name = $this->live(self::shop());
        $entries = $this->connection()->table('entries')->count();
        $drafts = $this->connection()->table('entry_drafts')->count();

        $page = $this->insert("theme:{$name}:home");

        self::assertSame($entries, $this->connection()->table('entries')->count());
        self::assertSame($drafts, $this->connection()->table('entry_drafts')->count());
        self::assertFalse($page['without_pictures']);
        self::assertSame(self::home()['placeholders'], $page['placeholders']);
        self::assertSame([], self::ids($page['blocks']));
        self::assertSame('Welcome', $page['blocks'][0]['data']['text']);
        [$red, $blue, $redAgain] = self::pictures($page['blocks']);
        self::assertSame($red, $redAgain, 'one picture, one copy');
        self::assertNotSame($red, $blue);
        foreach ([$red, $blue] as $uuid) {
            $blob = $this->row('blobs', ['uuid' => $uuid]);
            self::assertSame('active', $blob['status'] ?? null);
            self::assertSame('public', $blob['visibility'] ?? null);
            self::assertSame('image/png', $blob['mime_type'] ?? null);
        }
        self::assertSame('Red', $this->row('media_meta', ['blob_uuid' => $red])['alt_text'] ?? null);
        self::assertSame('Blue', $this->row('media_meta', ['blob_uuid' => $blue])['alt_text'] ?? null);

        // What the editor gets is what a page save takes: with ids, as the editor gives them, it publishes.
        $entry = $this->publishedWith(PatternLibrary::withIds($page['blocks']));
        self::assertNotNull($this->publishedVersionUuid($entry));
    }

    public function testTwiceGivesOneCopyOfEachPicture(): void
    {
        $slug = 'theme:' . $this->live(self::shop()) . ':home';
        $first = self::pictures($this->insert($slug)['blocks']);
        $blobs = $this->activeBlobs();

        $second = self::pictures($this->insert($slug)['blocks']);
        self::assertSame($first, $second);
        self::assertSame($blobs, $this->activeBlobs());

        // Deleted from the library: the next time it is copied again, and only it.
        $this->connection()->table('blobs')->where('uuid', '=', $first[0])
            ->update(['status' => 'deleted', 'deleted_at' => date('Y-m-d H:i:s')]);
        $third = self::pictures($this->insert($slug)['blocks']);
        self::assertNotSame($first[0], $third[0]);
        self::assertSame($first[1], $third[1]);
        self::assertSame($blobs, $this->activeBlobs());
        self::assertSame(2, $this->connection()->table('theme_page_images')->count());
    }

    public function testReplacingRestoringAndDeletingTheThemeLeavesPageAndPicturesAlone(): void
    {
        $name = $this->live(self::shop());
        $blocks = PatternLibrary::withIds($this->insert("theme:{$name}:home")['blocks']);
        $entry = $this->publishedWith($blocks);
        $before = $this->published($entry);
        $pictures = self::pictures($blocks);

        $this->replaceConfirmed($name, 'two', array_diff_key(self::shop(), ['pages/home.json' => true]));
        self::assertSame([], $this->offered(), 'the new version has no page');
        $this->restoreConfirmed($name);
        self::assertSame(["theme:{$name}:home"], array_keys($this->offered()));
        // Away to a theme that draws the same blocks, so nothing is hidden; then the theme is deleted.
        $next = $this->installed(self::shop())->name;
        self::assertSame(200, $this->save(['theme' => $next])->getStatusCode());
        $review = $this->services()->reviews()->delete($name, self::ADA);
        $this->services()->changes()->delete($review->token, self::ADA);

        self::assertSame($before, $this->published($entry));
        foreach ($pictures as $uuid) {
            self::assertSame('active', $this->row('blobs', ['uuid' => $uuid])['status'] ?? null);
        }
    }

    public function testWithUploadsSwitchedOffItComesWithoutPictures(): void
    {
        $slug = 'theme:' . $this->live(self::shop()) . ':home';
        $blobs = $this->activeBlobs();
        // The upload route's own rule, beyond being a member of the workspace: uploads are switched on.
        $off = self::bootAppWithConfigOverride('uploads', ['enabled' => false]);
        $api = new PatternController($this->library(), $this->inserter(), $off);
        $request = Request::create("/v1/admin/patterns/{$slug}/insert", 'POST');
        $request->attributes->set('user', ['uuid' => self::ADA]);

        $answer = $api->insert($request, $slug);

        self::assertSame(200, $answer->getStatusCode(), (string) $answer->getContent());
        $page = json_decode((string) $answer->getContent(), true)['data'];
        self::assertTrue($page['without_pictures']);
        self::assertSame(['', '', ''], self::pictures($page['blocks']));
        self::assertSame('Welcome', $page['blocks'][0]['data']['text']);
        // A block with nothing left but its picture still answers its fields as an object, at every depth.
        $raw = json_decode((string) $answer->getContent())->data->blocks;
        self::assertInstanceOf(\stdClass::class, $raw[3]->data);
        self::assertInstanceOf(\stdClass::class, $raw[1]->data->inner[0]->data);
        self::assertSame($blobs, $this->activeBlobs());
        self::assertSame(0, $this->connection()->table('theme_page_images')->count());
    }

    public function testAPageWithARequiredFieldLeftEmptyIsSavedButNotPublishedAndNamesTheField(): void
    {
        $slug = 'theme:' . $this->live(self::shop()) . ':home';
        $off = self::bootAppWithConfigOverride('uploads', ['enabled' => false]);
        $request = Request::create("/v1/admin/patterns/{$slug}/insert", 'POST');
        $request->attributes->set('user', ['uuid' => self::ADA]);
        $answer = (new PatternController($this->library(), $this->inserter(), $off))->insert($request, $slug);
        // An image's picture is required: without it, each image block is a placeholder still to fill.
        $blocks = PatternLibrary::withIds(json_decode((string) $answer->getContent(), true)['data']['blocks']);
        [$entry] = $this->entry();
        $this->saveBody($entry, $blocks, 'Page');
        try {
            $this->publisher()->publish($entry, 'en', self::USER);
            self::fail('published with a required picture missing');
        } catch (\Thallo\Core\Content\Validation\ValidationException $e) {
            self::assertArrayHasKey('body.1.inner.0.image', $e->errors(), json_encode($e->errors()));
        }
        self::assertEmpty($this->publishedVersionUuid($entry), "nothing was published");
    }

    public function testAFullDiskInsertsNothingAndTheNextTryUsesWhatWasCopied(): void
    {
        $slug = 'theme:' . $this->live(self::shop()) . ':home';
        $disk = (string) config($this->appContext(), 'thallo.media_disk', 'local');
        $copied = [];
        $full = function (string $file, string $name) use (&$copied, $disk): string {
            if ($copied !== []) {
                throw new \RuntimeException('No space left on device');
            }
            $copied[] = $uuid = substr(md5($file), 0, 12);
            $this->connection()->table('blobs')->insert([
                'uuid' => $uuid, 'name' => $name, 'mime_type' => 'image/png', 'size' => 1,
                'url' => "uploads/{$name}", 'storage_type' => $disk, 'visibility' => 'public', 'status' => 'active',
                'created_by' => 'user00000001', 'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
            return $uuid;
        };
        $entries = $this->connection()->table('entries')->count();

        try {
            $this->inserter($full)->insert($slug, true, self::ADA);
            self::fail('nothing is given while a picture is missing');
        } catch (StarterPageNotReady $e) {
            self::assertSame(503, $e->status);
            self::assertStringContainsString('Nothing was inserted', $e->getMessage());
        }
        self::assertSame($entries, $this->connection()->table('entries')->count());
        self::assertSame(1, $this->connection()->table('theme_page_images')->count());

        $page = $this->insert($slug);
        [$red, $blue] = self::pictures($page['blocks']);
        self::assertSame($copied[0], $red, 'the picture copied before is used again');
        self::assertNotSame($copied[0], $blue);
        self::assertSame(2, $this->connection()->table('theme_page_images')->count());
    }

    /** A copy that cannot be noted would never be found again: it goes, and the editor is told to try again. */
    public function testACopyThatCannotBeNotedIsTakenOutAndTheNextTryMakesOneCopy(): void
    {
        $slug = 'theme:' . $this->live(self::shop()) . ':home';
        $disk = (string) config($this->appContext(), 'thallo.media_disk', 'local');
        $db = $this->connection();
        $made = [];
        $store = function (string $file, string $name, bool $breakNoting) use (&$made, $disk, $db): string {
            $made[] = $uuid = substr(md5($file . count($made)), 0, 12);
            $db->table('blobs')->insert([
                'uuid' => $uuid, 'name' => $name, 'mime_type' => 'image/png', 'size' => 1,
                'url' => "uploads/{$uuid}-{$name}", 'storage_type' => $disk, 'visibility' => 'public',
                'status' => 'active', 'created_by' => 'user00000001', 'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
            $this->container()->get(StorageManager::class)->put("uploads/{$uuid}-{$name}", 'png', $disk);
            if ($breakNoting) {
                $db->getPDO()->exec('ALTER TABLE theme_page_images RENAME TO theme_page_images_away');
            }
            return $uuid;
        };
        try {
            $this->inserter(static fn (string $f, string $n): string => $store($f, $n, true))
                ->insert($slug, true, self::ADA);
            self::fail('a copy that is not noted is no answer');
        } catch (StarterPageNotReady $e) {
            self::assertSame(503, $e->status);
            self::assertStringContainsString('Try again', $e->getMessage());
        } finally {
            $db->getPDO()->exec('ALTER TABLE IF EXISTS theme_page_images_away RENAME TO theme_page_images');
        }
        self::assertCount(1, $made);
        $taken = $db->getPDO()->prepare('SELECT status FROM blobs WHERE uuid = ?');
        $taken->execute([$made[0]]);
        self::assertSame('deleted', $taken->fetchColumn(), 'the copy that was not noted is taken out');
        self::assertFalse(
            $this->container()->get(StorageManager::class)->fileExists("uploads/{$made[0]}-a.png", $disk),
            'and its file out of storage',
        );
        self::assertSame(0, $db->table('theme_page_images')->count());

        $this->inserter(static fn (string $f, string $n): string => $store($f, $n, false))
            ->insert($slug, true, self::ADA);
        self::assertCount(3, $made, 'one copy of each of the two pictures');
        self::assertSame(2, $db->table('theme_page_images')->count());
    }

    public function testItAppearsWhenWhatItNeedsIsSwitchedOn(): void
    {
        $name = $this->live(self::shop(['pages/shop.json' => self::home([
            'label' => 'Shop', 'needs' => ['thallo.commerce'],
        ])]));
        $on = false;
        $pages = $this->pages(self::switchable(static function () use (&$on): bool {
            return $on;
        }));
        self::assertSame(["theme:{$name}:home"], array_keys($this->offered($this->library($pages))));
        self::assertNull($this->inserter(pages: $pages)->insert("theme:{$name}:shop", true, self::ADA));

        $on = true;
        self::assertSame(
            ["theme:{$name}:home", "theme:{$name}:shop"],
            array_keys($this->offered($this->library($pages))),
        );
    }

    /**
     * A dependency belongs to the page that uses it: of two starter pages, the one without needs is offered and
     * inserted while Commerce is off, and switching Commerce on offers and inserts the other from the same
     * installed theme, as the next request finds it, with nothing reinstalled.
     */
    public function testSwitchingCommerceOnOffersItsPageWithoutReinstallingTheTheme(): void
    {
        $name = $this->live(self::shop([
            'pages/about.json' => self::home(['label' => 'About us']),
            'pages/shop.json' => self::home(['label' => 'Shop', 'needs' => ['thallo.commerce']]),
        ]));
        $on = false;
        $registry = self::switchable(static function () use (&$on): bool {
            return $on;
        });
        $installed = $this->container()->get(ThemeInEffect::class)->now();
        self::assertNotNull($installed);
        $digest = $installed->parts()->digest;
        $folder = $this->folderNow($name);

        $pages = $this->pages($registry);
        self::assertSame(
            ["theme:{$name}:about", "theme:{$name}:home"],
            array_keys($this->offered($this->library($pages))),
        );
        $this->insert("theme:{$name}:about", inserter: $this->inserter(pages: $pages));
        self::assertNull($this->inserter(pages: $pages)->insert("theme:{$name}:shop", true, self::ADA));

        $on = true;
        $this->nextRequest();
        $pages = $this->pages($registry);
        self::assertSame(
            ["theme:{$name}:about", "theme:{$name}:home", "theme:{$name}:shop"],
            array_keys($this->offered($this->library($pages))),
        );
        $shop = $this->insert("theme:{$name}:shop", inserter: $this->inserter(pages: $pages));
        self::assertNotSame([], $shop);

        $now = $this->container()->get(ThemeInEffect::class)->now();
        self::assertSame($name, $now?->name(), 'the same theme');
        self::assertSame($digest, $now->parts()->digest, 'its files as they were');
        self::assertSame($folder, $this->folderNow($name), 'and nothing reinstalled: every file as it was');
    }

    /**
     * @return array<string,string> the theme's version in use, and each of its files by path, with its time and
     *         its bytes' hash: a reinstall makes a new version
     */
    private function folderNow(string $name): array
    {
        $record = (new ThemeRecords($this->themesDir()))->read($name);
        self::assertNotNull($record);
        $dir = $this->versionDir($record);
        $out = ['the version in use' => $record->current];
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
        );
        foreach ($files as $file) {
            $path = (string) $file;
            clearstatcache(true, $path);
            $out[substr($path, strlen($dir) + 1)] = filemtime($path) . ':' . hash_file('sha256', $path);
        }
        ksort($out);
        return $out;
    }

    /** A registry in which only Commerce can be on, and is when $on says so. */
    private static function switchable(\Closure $on): CapabilityRegistry
    {
        return new class ($on) implements CapabilityRegistry {
            public function __construct(private readonly \Closure $on)
            {
            }

            public function register(Capability $capability): void
            {
            }

            public function all(): array
            {
                return [];
            }

            public function enabled(): array
            {
                return [];
            }

            public function isEnabled(string $id): bool
            {
                return ($this->on)() && $id === 'thallo.commerce';
            }

            public function isRequestedEnabled(string $id): bool
            {
                return $this->isEnabled($id);
            }

            public function availability(string $id): CapabilityAvailability
            {
                throw new \LogicException('not asked');
            }
        };
    }

    public function testABrokenPageFileNeverFailsTheLibrary(): void
    {
        $this->replaceWorld();
        $theme = $this->copiedByHand('hand', [
            'pages/bad.json' => '{"format": 1, "label": ',
            'pages/huge.json' => self::json(self::home(['label' => 'Huge', 'blocks' => [
                ['type' => 'image', 'data' => ['width' => 99999], 'settings' => []],
            ], 'placeholders' => []])),
            'pages/strange.json' => self::json(self::home(['label' => 'Strange', 'blocks' => [
                ['type' => 'nosuchblock', 'data' => [], 'settings' => []],
            ], 'placeholders' => []])),
            'pages/nopic.json' => self::json(self::home(['label' => 'No picture', 'blocks' => [
                ['type' => 'image', 'data' => ['image' => ['theme_asset' => 'img/gone.png']], 'settings' => []],
            ], 'placeholders' => []])),
            // A folder copied by hand with a bad file brings no blocks: this page uses Thallo's own.
            'pages/home.json' => self::json(self::home(['blocks' => [
                ['type' => 'image', 'data' => ['image' => ['theme_asset' => 'img/a.png']], 'settings' => []],
            ], 'placeholders' => []])),
        ] + self::shop());
        $this->choose($theme);

        $offered = $this->offered();

        self::assertSame(["theme:{$theme}:home"], array_keys($offered), implode("\n", $this->logged));
        $said = implode("\n", $this->logged);
        self::assertStringContainsString('pages/bad.json', $said);
        self::assertStringContainsString("theme:{$theme}:huge", $said);
        self::assertStringContainsString('img/gone.png', $said);
        self::assertStringNotContainsString('strange', $said, 'a block the site lacks is no fault of the file');
        $count = count($this->logged);
        $this->offered();
        self::assertCount($count, $this->logged, 'said once');
    }

    /** A json field may hold a list of objects with a `type` of their own: they are its value, not blocks. */
    public function testAJsonFieldWithTypedItemsIsItsValueAndNotInnerBlocks(): void
    {
        $items = [['type' => 'faq', 'id' => 'q1', 'q' => 'Why?'], ['type' => 'image', 'id' => 'q2']];
        $slug = 'theme:' . $this->live(self::shop([
            'pages/home.json' => self::home(['placeholders' => [], 'blocks' => [
                ['type' => 'shop_list', 'data' => ['items' => $items, 'inner' => [
                    ['type' => 'shop_note', 'data' => ['text' => 'Hi'], 'settings' => []],
                ]], 'settings' => []],
            ]]),
        ]) + [
            'blocks/shop_list.json' => self::json([
                'label' => 'List', 'fields' => [
                    ['name' => 'items', 'type' => 'json'], ['name' => 'inner', 'type' => 'blocks'],
                ],
            ]),
            'templates/blocks/shop_list.twig'
                => "<ul{{ slot_attrs('inner') }}>{{ blocks(data.inner|default([])) }}</ul>",
        ]) . ':home';

        self::assertArrayHasKey($slug, $this->offered(), implode("\n", $this->logged));
        $page = $this->insert($slug);
        $data = json_decode((string) json_encode($page['blocks'][0]['data']), true);
        self::assertSame($items, $data['items'], 'the items as the file has them, ids too');
        self::assertSame('shop_note', $data['inner'][0]['type']);
        self::assertSame(['text' => 'Hi'], $data['inner'][0]['data']);
    }

        /** A folder copied onto the server by hand: the library writes its blocks first, as the block list does. */
    public function testAFolderDeployedByHandOffersItsPagesOnTheFirstList(): void
    {
        $this->replaceWorld();
        $theme = $this->copiedByHand('hand', self::shop());
        $this->choose($theme);
        $this->nextRequest();

        $answer = $this->container()->get(PatternController::class)->index(Request::create('/api/patterns'));

        $slugs = array_column((array) json_decode((string) $answer->getContent(), true)['data']['patterns'], 'slug');
        self::assertContains("theme:{$theme}:home", $slugs, implode("\n", $this->logged));
    }

        /** The container's starter pages ask the site's own registry what is switched on, not a stand-in. */
    public function testWhatAPageNeedsIsAskedOfTheSitesOwnRegistry(): void
    {
        $registry = $this->container()->get(CapabilityRegistry::class);
        self::assertTrue($registry->isEnabled('thallo.commerce'), 'this test needs Commerce switched on');
        $name = $this->live(self::shop([
            'pages/shop.json' => self::home(['label' => 'Shop', 'needs' => ['thallo.commerce']]),
            'pages/later.json' => self::home(['label' => 'Later', 'needs' => ['thallo.nosuch']]),
        ]));

        $offered = $this->offered($this->library($this->container()->get(ThemePages::class)));

        self::assertArrayHasKey("theme:{$name}:shop", $offered);
        self::assertArrayNotHasKey("theme:{$name}:later", $offered);
    }

    public function testASlugOfAnotherThemeOrAPathIs404(): void
    {
        $name = $this->live(self::shop());
        $other = $this->installed(self::shop())->name;
        $api = new PatternController($this->library(), $this->inserter(), $this->appContext());
        foreach (
            [
                "theme:{$other}:home", "theme:{$name}:../home", "theme:{$name}:nope", "theme:{$name}:home/x",
                "theme:{$name}", 'theme:', 'starter-home', '../../etc/passwd',
            ] as $slug
        ) {
            $request = Request::create('/v1/admin/patterns/x/insert', 'POST');
            self::assertSame(404, $api->insert($request, $slug)->getStatusCode(), $slug);
        }
        self::assertSame(0, $this->connection()->table('theme_page_images')->count());
    }

    public function testTwoEditorsAtOnceLeaveOneCopyInTheLibrary(): void
    {
        $slug = 'theme:' . $this->live(self::shop()) . ':home';
        $disk = (string) config($this->appContext(), 'thallo.media_disk', 'local');
        $blob = function (string $uuid) use ($disk): void {
            $this->connection()->table('blobs')->insert([
                'uuid' => $uuid, 'name' => 'a.png', 'mime_type' => 'image/png', 'size' => 1, 'url' => "u/{$uuid}",
                'storage_type' => $disk, 'visibility' => 'public', 'status' => 'active',
                'created_by' => 'user00000001', 'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
        };
        $n = 0;
        // While this editor uploads, another notes a copy of the same picture first.
        $meanwhile = function (string $file) use ($blob, &$n): string {
            $mine = sprintf('minepic%05d', ++$n);
            $blob($mine);
            $theirs = sprintf('theirpc%05d', $n);
            $blob($theirs);
            $this->connection()->table('theme_page_images')->insert([
                'sha256' => hash_file('sha256', $file), 'blob_uuid' => $theirs, 'created_at' => date('Y-m-d H:i:s'),
            ]);
            return $mine;
        };

        [$red, $blue] = self::pictures($this->insert($slug, inserter: $this->inserter($meanwhile))['blocks']);

        self::assertSame(['theirpc00001', 'theirpc00002'], [$red, $blue]);
        $status = $this->connection()->getPDO()->prepare('SELECT status FROM blobs WHERE uuid = :uuid');
        foreach (['minepic00001', 'minepic00002'] as $mine) {
            $status->execute(['uuid' => $mine]);
            self::assertSame('deleted', $status->fetchColumn(), 'the other copy is out of the library');
        }
        self::assertSame(2, $this->connection()->table('theme_page_images')->count());
    }

    public function testAPictureTheLibraryRefusesIsNotWorthTryingAgain(): void
    {
        $slug = 'theme:' . $this->live(self::shop()) . ':home';
        $refuses = static fn (): string => throw ValidationException::forField('file', 'File too large.');
        try {
            $this->inserter($refuses)->insert($slug, true, self::ADA);
            self::fail('refused');
        } catch (StarterPageNotReady $e) {
            self::assertSame(422, $e->status);
            self::assertStringNotContainsString('Try again', $e->getMessage());
            self::assertStringContainsString('img/a.png', $e->getMessage());
        }
    }

    public function testTheRouteNeedsTheRightToEditAndTheContainerWiresIt(): void
    {
        $route = $this->findRoute('POST', '/v1/admin/patterns/{slug}/insert');
        self::assertNotNull($route);
        self::assertContains('content_permission:content.edit', (array) ($route['middleware'] ?? []));
        $slug = 'theme:' . $this->live(self::shop()) . ':home';

        $request = Request::create("/v1/admin/patterns/{$slug}/insert", 'POST');
        $request->attributes->set('user', ['uuid' => self::ADA]);
        $answer = $this->container()->get(PatternController::class)->insert($request, $slug);
        self::assertSame(200, $answer->getStatusCode(), (string) $answer->getContent());
        $data = json_decode((string) $answer->getContent(), true)['data'];
        self::assertDataMatchesDtoShape($data, StarterPageData::class);
        self::assertNotSame('', self::pictures($data['blocks'])[0]);

        $answer = $this->handle($this->jsonRequest('POST', "/v1/admin/patterns/{$slug}/insert"));
        self::assertSame(401, $answer->getStatusCode(), 'routed, and asks who it is');
    }
}
