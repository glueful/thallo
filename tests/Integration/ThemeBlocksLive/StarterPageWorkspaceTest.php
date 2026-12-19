<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocksLive;

use Glueful\Helpers\Utils;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Contracts\Capability\CapabilityRegistry;
use Thallo\Contracts\ThemeBlocks\StarterPage;
use Thallo\Contracts\ThemeBlocks\ThemeFolder;
use Thallo\Contracts\ThemeBlocks\ThemeInEffect;
use Thallo\Contracts\ThemeBlocks\ThemeParts;
use Thallo\Core\Content\Blocks\StarterBlockTypeSeeder;
use Thallo\Core\Content\Patterns\PatternLibrary;
use Thallo\Core\Content\Patterns\StarterPageInserter;
use Thallo\Core\Content\Patterns\ThemePages;
use Thallo\Core\Content\Validation\FieldValidator;
use Thallo\Core\Tests\Integration\Themes\InstalledThemes;
use Thallo\Core\Tests\Support\RetrofittedTenantTestCase;
use Thallo\Tenancy\Retrofit\SchemaIntrospector;

/** A starter page's pictures are copied into each workspace's own library. */
final class StarterPageWorkspaceTest extends RetrofittedTenantTestCase
{
    use InstalledThemes;

    private string $picture = '';

    protected function tearDown(): void
    {
        @unlink($this->picture);
        $this->removeInstalledThemes();
        parent::tearDown();
    }

    protected static function servesPublicPages(): bool
    {
        return true;
    }

    private function theme(): ThemeInEffect
    {
        $this->picture = (string) tempnam(sys_get_temp_dir(), 'pic');
        $image = imagecreatetruecolor(2, 2);
        imagepng($image, $this->picture);
        $page = new StarterPage('home', 'Home', 'Pages', '', null, [], [], [
            ['type' => 'image', 'data' => ['image' => ['theme_asset' => 'a.png', 'alt' => 'Shop']], 'settings' => []],
        ]);
        $folder = new class ($page, $this->picture) implements ThemeFolder {
            public function __construct(private StarterPage $page, private string $file)
            {
            }

            public function name(): string
            {
                return 'shop';
            }

            public function parts(): ThemeParts
            {
                return new ThemeParts([], ['home' => $this->page], [], 'd');
            }

            public function asset(string $path): ?string
            {
                return $path === 'a.png' ? $this->file : null;
            }

            public function previewUrl(string $page): ?string
            {
                return null;
            }
        };
        return new class ($folder) implements ThemeInEffect {
            public function __construct(private ThemeFolder $folder)
            {
            }

            public function now(): ?ThemeFolder
            {
                return $this->folder;
            }
        };
    }

    public function testEachWorkspaceCopiesThePictureIntoItsOwnLibraryOnce(): void
    {
        $pages = new ThemePages(
            $this->theme(),
            $this->container()->get(CapabilityRegistry::class),
            $this->container()->get(FieldValidator::class),
        );
        $disk = (string) config($this->appContext(), 'thallo.media_disk', 'local');
        $n = 0;
        $store = function (string $file, string $name) use (&$n, $disk): string {
            $uuid = sprintf('pagepic%05d', ++$n);
            $this->connection()->table('blobs')->insert([
                'uuid' => $uuid, 'name' => $name, 'mime_type' => 'image/png', 'size' => 1, 'url' => "u/{$uuid}",
                'storage_type' => $disk, 'visibility' => 'public', 'status' => 'active',
                'created_by' => 'user00000001', 'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
            return $uuid;
        };
        $got = [];
        foreach ([self::$tenantAUuid, self::$tenantBUuid, self::$tenantAUuid] as $workspace) {
            $this->runAsTenant($workspace, function () use ($pages, $store, &$got): void {
                $this->container()->get(StarterBlockTypeSeeder::class)->seedMissing();
                $library = new PatternLibrary(
                    $this->container()->get(\Thallo\Core\Content\Blocks\BlockFactory::class),
                    themePages: $pages,
                );
                $inserter = new StarterPageInserter(
                    $library,
                    $pages,
                    $this->connection(),
                    $this->appContext(),
                    $store,
                );
                $page = $inserter->insert('theme:shop:home', true, null);
                self::assertIsArray($page);
                $got[] = $page['blocks'][0]['data']['image'];
            });
        }
        self::assertSame(['pagepic00001', 'pagepic00002', 'pagepic00001'], $got);
        self::assertSame(2, $n);
    }

    /**
     * The card's picture is asked for by an img, which carries no workspace: whichever workspace the address
     * belongs to, the installed theme's picture is the answer.
     */
    public function testTheCardsPictureIsServedOnTheAddressOfEveryWorkspace(): void
    {
        ob_start();
        imagepng(imagecreatetruecolor(3, 3));
        $png = (string) ob_get_clean();
        $record = $this->installed([
            'pages/home.json' => (string) json_encode([
                'format' => 1, 'label' => 'Home', 'preview' => 'img/a.png', 'blocks' => [],
            ]),
            'assets/img/a.png' => $png,
        ]);
        $url = "/_thallo/theme-page-preview/{$record->name}/home";

        foreach ([self::$tenantAUuid, self::$tenantBUuid, self::$defaultTenantUuid] as $workspace) {
            $this->nextRequest();
            $answer = $this->visitAsTenant($workspace, Request::create($url));
            self::assertSame(200, $answer->getStatusCode(), "{$workspace}: " . $answer->getContent());
            self::assertSame($png, $answer->getContent(), $workspace);
        }
        $this->nextRequest();
        $missing = $this->visitAsTenant(self::$tenantBUuid, Request::create("{$url}x"));
        self::assertSame(404, $missing->getStatusCode());
    }

    public function testTheRealUploadBelongsToTheWorkspaceAndKeepsItsAltText(): void
    {
        $pages = new ThemePages(
            $this->theme(),
            $this->container()->get(CapabilityRegistry::class),
            $this->container()->get(FieldValidator::class),
        );
        Utils::setContext($this->appContext());
        $this->container()->get(Request::class)->attributes->set('user', ['uuid' => 'user00000001']);
        $got = [];
        try {
            foreach ([self::$tenantAUuid, self::$tenantBUuid] as $workspace) {
                $this->runAsTenant($workspace, function () use ($pages, $workspace, &$got): void {
                    $this->container()->get(StarterBlockTypeSeeder::class)->seedMissing();
                    $library = new PatternLibrary(
                        $this->container()->get(\Thallo\Core\Content\Blocks\BlockFactory::class),
                        themePages: $pages,
                    );
                    $page = (new StarterPageInserter($library, $pages, $this->connection(), $this->appContext()))
                        ->insert('theme:shop:home', true, 'user00000001');
                    $uuid = (string) $page['blocks'][0]['data']['image'];
                    self::assertSame('Shop', $this->connection()->table('media_meta')
                        ->where('blob_uuid', '=', $uuid)->first()['alt_text'] ?? null);
                    $owner = $this->connection()->getPDO()->prepare(
                        'SELECT tenant_uuid FROM media_assets WHERE blob_uuid = :blob',
                    );
                    $owner->execute(['blob' => $uuid]);
                    self::assertSame($workspace, $owner->fetchColumn());
                    $got[] = $uuid;
                });
            }
        } finally {
            $this->container()->get(Request::class)->attributes->remove('user');
        }
        self::assertNotSame($got[0], $got[1]);
    }

    public function testAnAlreadyScopedSiteGetsAScopedTableOnUpgrade(): void
    {
        require_once dirname(__DIR__, 3) . '/core/database/migrations/054_CreateThemePageImagesTable.php';
        $builder = $this->connection()->getSchemaBuilder();
        $migration = new \CreateThemePageImagesTable();
        $migration->down($builder);
        $migration->up($builder);
        $migration->up($builder);
        $schema = $this->container()->get(SchemaIntrospector::class);
        self::assertTrue($schema->columnNotNull('theme_page_images', 'tenant_uuid'));
        self::assertTrue($schema->uniqueExists('theme_page_images', ['tenant_uuid', 'sha256']));
        self::assertFalse($schema->uniqueExists('theme_page_images', ['sha256']));
    }
}
