<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Render;

use Glueful\Bootstrap\ApplicationContext;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Contracts\Style\BlockStyleRegistry;
use Thallo\Contracts\Style\BlockTemplateTargetCheck;
use Thallo\Contracts\Style\StyleTargets;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Blocks\StarterBlockTypeSeeder;
use Thallo\Core\Content\Blocks\StarterBlockTypeSync;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Render\ThemeLocator;

/**
 * Custom style values spec §3.6: every first-party block template — the default theme's, and the
 * Commerce, Account and Search packs' — draws each target that takes a custom length through
 * `style_element()`, so a custom value set in the inspector always reaches the page.
 */
final class BuiltInTemplatesCustomTargetsTest extends AppTestCase
{
    /** An app with every first-party pack switched on, its block types seeded as provision leaves them. */
    private static function everyPack(): ApplicationContext
    {
        $app = self::bootAppWithConfigOverride('thallo', ['capabilities' => [
            'thallo.commerce' => true, 'thallo.accounts' => true, 'thallo.search' => true,
        ]]);
        // Late-tier providers boot with the first request.
        (new \Glueful\Application($app))->handle(Request::create('/robots.txt', 'GET'));
        $app->getContainer()->get(StarterBlockTypeSeeder::class)->seedMissing();
        $app->getContainer()->get(StarterBlockTypeSync::class)->sync();
        $app->getContainer()->get(BlockStyleRegistry::class)->reset();
        return $app;
    }

    public function testEveryFirstPartyTemplateSupportsCustomValuesOnEveryCapableTarget(): void
    {
        $container = self::everyPack()->getContainer();
        $check = $container->get(BlockTemplateTargetCheck::class);
        $unsupported = [];
        $types = [];
        foreach ($container->get(BlockTypeRepository::class)->all() as $row) {
            if (!is_array($row['style_targets'] ?? null)) {
                continue;
            }
            $children = [];
            foreach ((array) $row['schema'] as $field) {
                if (($field['type'] ?? null) === 'blocks') {
                    $children = [...$children, ...(array) ($field['block_types'] ?? [])];
                }
            }
            $slug = (string) $row['slug'];
            $types[] = $slug;
            $found = $check->customTargets($slug, StyleTargets::fromDeclaration($row['style_targets']), $children);
            if ($found['unsupported'] !== []) {
                $unsupported[] = $slug . ': ' . implode(', ', $found['unsupported']);
            }
        }
        $packs = ['product-grid', 'search', 'login-form'];
        foreach (['navigation', 'container', 'social_links', ...$packs] as $type) {
            self::assertContains($type, $types);
        }
        // Each is checked against a template the active theme really renders it with: the checker
        // finds nothing to object to in a template it cannot find.
        $paths = $container->get(ThemeLocator::class)->activePaths()['templates'];
        foreach ([...$packs, 'navigation'] as $type) {
            $found = array_filter($paths, static fn (string $dir): bool => is_file("{$dir}/blocks/{$type}.twig"));
            self::assertNotSame([], $found, "no template for {$type} in " . implode(', ', $paths));
        }
        // The one exception: a Shortcode's `content` is the element its included shortcode template
        // renders, with that template's own base class, so the block cannot hand it a whole
        // attribute set; the inspector offers no Custom there (it is not in custom_targets).
        self::assertSame(
            ['shortcode: content'],
            $unsupported,
            "drawn through style_classes():\n" . implode("\n", $unsupported),
        );
    }
}
