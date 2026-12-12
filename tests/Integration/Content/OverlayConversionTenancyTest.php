<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Content;

use Glueful\Extensions\Contracts\Tenancy\TenantContextRunner;
use Thallo\Contracts\Style\ShippedTemplateCheck;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Blocks\Migration\BlockMigrationRepository;
use Thallo\Core\Content\Blocks\Sources\BlockDocumentSources;
use Thallo\Core\Content\Blocks\StarterBlockTypeSeeder;
use Thallo\Core\Content\Layouts\LayoutRepository;
use Thallo\Core\Content\Layouts\LayoutWriteLock;
use Thallo\Core\Content\Regions\RegionRepository;
use Thallo\Core\Content\Style\Conversion\ConversionTables;
use Thallo\Core\Content\Style\Conversion\Converter;
use Thallo\Core\Content\Style\Conversion\DecisionsFile;
use Thallo\Core\Content\Style\Conversion\SettingsConversion;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Integration\Themes\ThemeFolders;
use Thallo\Core\Tests\Support\RetrofittedTenantTestCase;
use Thallo\Render\Templates\TemplateRepository;

/**
 * Overlay control spec, Part 3, in two workspaces under real tenancy enforcement: A renders its
 * Containers with the shipped template, B with an override of it. The template verdict is each
 * workspace's own, in either order; A's Containers move and its field definitions retire, B's keep
 * their fields, and identically named regions and layouts never collide in the report.
 *
 * Opt-in, like every retrofit suite: THALLO_TENANCY_DEV_LINK=1 with glueful/tenancy dev-linked.
 */
final class OverlayConversionTenancyTest extends RetrofittedTenantTestCase
{
    use ThemeFolders;

    private const OVERRIDE = '<div{{ style_element("root", "thallo-block thallo-block-container") }}>'
        . '{% if data.overlay %}<div class="thallo-block-container__overlay"></div>{% endif %}</div>';

    protected function tearDown(): void
    {
        $this->removeThemes();
        parent::tearDown();
    }

    private function inA(callable $fn): mixed
    {
        return $this->runAsTenant(self::$tenantAUuid, $fn);
    }

    private function inB(callable $fn): mixed
    {
        return $this->runAsTenant(self::$tenantBUuid, $fn);
    }

    private function shipped(): bool
    {
        return $this->container()->get(ShippedTemplateCheck::class)->isShippedTemplate('container');
    }

    private static function darkSeventyFive(string $id): array
    {
        return [
            'id' => $id,
            'type' => 'container',
            'data' => ['content' => [], 'overlay' => 'dark', 'overlay_opacity' => '75'],
            'settings' => [],
        ];
    }

    /** The workspace as an upgraded install has it: a Container with the legacy fields, a header, a layout. */
    private function seedWorkspace(string $prefix): void
    {
        $this->container()->get(StarterBlockTypeSeeder::class)->seedMissing();
        $repo = $this->container()->get(BlockTypeRepository::class);
        $row = $repo->findBySlug('container');
        self::assertNotNull($row);
        $schema = array_values(array_filter(
            (array) $row['schema'],
            static fn (array $f): bool => !in_array($f['name'] ?? null, ['overlay', 'overlay_opacity'], true),
        ));
        array_splice($schema, count($schema) - 1, 0, ConversionTables::overlayLegacyDefinitions());
        $repo->applyMigratedSchema((string) $row['uuid'], $schema);
        $region = [self::darkSeventyFive($prefix . 'region01')];
        (new RegionRepository($this->connection()))->save('header', $region, [], null);
        $layout = [self::darkSeventyFive($prefix . 'layout01')];
        $this->container()->get(LayoutWriteLock::class)->within('entry', 'page', fn (): int => $this->container()
            ->get(LayoutRepository::class)->saveExpected('entry', 'page', $layout, [], 0, null));
    }

    private function conversion(): SettingsConversion
    {
        $container = $this->container();
        return new SettingsConversion(
            $container->get(BlockDocumentSources::class),
            $container->get(Converter::class),
            $container->get(BlockMigrationRepository::class),
            ConversionTables::shipped(),
            $container->get(BlockTypeRepository::class),
            $container->get(TenantContextRunner::class),
            true,
            static fn () => $container->get(SettingsStore::class)->clearCache(),
        );
    }

    /** @return list<array<string,mixed>> the workspace's header blocks */
    private function header(): array
    {
        $row = $this->connection()->table('regions')->where('slug', '=', 'header')->first();
        return json_decode((string) $row['blocks'], true);
    }

    /** @return list<string> */
    private function containerFields(): array
    {
        $row = $this->container()->get(BlockTypeRepository::class)->findBySlug('container');
        return array_column((array) $row['schema'], 'name');
    }

    public function testTheVerdictIsEachWorkspacesOwnInEitherOrder(): void
    {
        $this->inB(fn () => (new TemplateRepository($this->connection()))
            ->save('default', 'blocks/container.twig', self::OVERRIDE, null));

        self::assertTrue($this->inA(fn (): bool => $this->shipped()));
        self::assertFalse($this->inB(fn (): bool => $this->shipped()));
        self::assertFalse($this->inB(fn (): bool => $this->shipped()));
        self::assertTrue($this->inA(fn (): bool => $this->shipped()), 'no answer leaks between workspaces');

        $this->inB(fn () => (new TemplateRepository($this->connection()))
            ->deactivate('default', 'blocks/container.twig'));
    }

    /** Each workspace's own theme is the one its template check looks at, whichever was asked first. */
    public function testWorkspacesWithDifferentThemesEachGetTheirOwn(): void
    {
        $plain = $this->theme();
        $own = $this->theme(['templates/blocks/container.twig' => self::OVERRIDE]);
        foreach ([[self::$tenantAUuid, $plain], [self::$tenantBUuid, $own]] as [$tenant, $theme]) {
            $this->runAsTenant($tenant, fn () => $this->container()->get(SettingsStore::class)
                ->putMany(['theme' => $theme]));
        }
        // As SettingsConversion goes from one workspace to the next.
        $shipped = function (): bool {
            $this->container()->get(SettingsStore::class)->clearCache();
            return $this->shipped();
        };

        self::assertTrue($this->inA($shipped));
        self::assertFalse($this->inB($shipped));
        self::assertFalse($this->inB($shipped));
        self::assertTrue($this->inA($shipped), 'no theme leaks between workspaces');
    }

    public function testTheShippedWorkspaceConvertsAndTheOverriddenOneKeepsItsFields(): void
    {
        $this->inA(fn () => $this->seedWorkspace('aaaa'));
        $this->inB(function (): void {
            $this->seedWorkspace('bbbb');
            (new TemplateRepository($this->connection()))
                ->save('default', 'blocks/container.twig', self::OVERRIDE, null);
        });

        $conversion = $this->conversion();
        $evaluation = $conversion->evaluate(new DecisionsFile());
        self::assertSame(0, $evaluation['unresolved']);
        $result = $conversion->apply($evaluation);
        self::assertSame([], $result['changed']);

        $this->inA(function (): void {
            $header = $this->header()[0];
            self::assertArrayNotHasKey('overlay', $header['data']);
            self::assertSame('dark', $header['settings']['style']['overlay']['tone']['base']['value']);
            $layout = $this->container()->get(LayoutRepository::class)->find('entry', 'page')['blocks'][0];
            self::assertArrayNotHasKey('overlay', $layout['data']);
            self::assertNotContains('overlay', $this->containerFields());
        });
        $this->inB(function (): void {
            self::assertSame('dark', $this->header()[0]['data']['overlay']);
            $layout = $this->container()->get(LayoutRepository::class)->find('entry', 'page')['blocks'][0];
            self::assertSame('75', $layout['data']['overlay_opacity']);
            self::assertContains('overlay', $this->containerFields());
            self::assertContains('overlay_opacity', $this->containerFields());
        });

        $lines = $evaluation['report']->lines();
        $retained = array_values(array_filter($lines, static fn (array $l): bool => $l['status'] === 'retained'));
        $converted = array_values(array_filter($lines, static fn (array $l): bool => $l['status'] === 'converted'));
        self::assertSame([self::$tenantBUuid], array_values(array_unique(array_column($retained, 'workspace'))));
        self::assertSame(['template'], array_values(array_unique(array_column($retained, 'reason'))));
        self::assertSame([self::$tenantAUuid], array_values(array_unique(array_column($converted, 'workspace'))));
        self::assertEqualsCanonicalizing(
            ['aaaaregion01', 'aaaalayout01'],
            array_values(array_unique(array_column($converted, 'block_id'))),
        );
    }
}
