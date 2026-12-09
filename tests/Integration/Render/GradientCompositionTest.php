<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Render;

use Glueful\Helpers\Utils;
use Thallo\Contracts\Style\StyleClassProvider;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\SyncsBlockStyleDeclarations;
use Thallo\Navigation\MenuRepository;
use Thallo\Render\RenderContextExtension;
use Thallo\Render\TwigFactory;

/**
 * Gradient backgrounds spec: an element drawn from several style sources — Navigation's current
 * page link is the item's section less the current page's, plus the current page's — combines
 * their gradient settings per setting before deciding anything; and a gradient stays on the
 * target that offers Background. The test site configures no brand colours, so `color.brand-1`
 * is an unavailable colour here.
 */
final class GradientCompositionTest extends AppTestCase
{
    use SyncsBlockStyleDeclarations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->syncBlockStyleDeclarations();
        $menus = $this->container()->get(MenuRepository::class);
        $menu = $menus->createMenu('graded', 'Graded');
        $row = static fn (int $position, string $url, string $label): array => [
            'uuid' => Utils::generateNanoID(), 'parent_uuid' => null, 'position' => $position, 'kind' => 'url',
            'entry_uuid' => null, 'url' => $url, 'labels' => json_encode(['en' => $label]),
            'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'),
        ];
        $menus->replaceTree((string) $menu['uuid'], 0, [$row(0, '/about', 'About'), $row(1, '/contact', 'Contact')]);
    }

    /** @param list<array<string,mixed>> $blocks */
    private function render(array $blocks): string
    {
        $extension = $this->container()->get(RenderContextExtension::class);
        $extension->resetPerRenderState();
        return $this->container()->get(TwigFactory::class)->environment()
            ->createTemplate('{{ blocks(items) }}')
            ->render(['items' => $blocks, 'current_path' => '/about']);
    }

    private static function tok(string $value): array
    {
        return ['type' => 'token', 'value' => $value];
    }

    /** @param array<string,mixed> $current the current page section's record */
    private function activeLink(array $current): string
    {
        $html = $this->render([['id' => 'navgraded001', 'type' => 'navigation', 'data' => ['menu' => 'graded'],
            'settings' => ['parts' => [
                'item' => ['gradient' => [
                    'to' => self::tok('color.accent'), 'direction' => ['type' => 'choice', 'value' => 'radial'],
                ]],
                'current' => $current,
            ]]]]);
        self::assertSame(1, preg_match('~<a\b[^>]*class="([^"]*)"[^>]*aria-current="page"~', $html, $m), $html);
        return $m[1];
    }

    /** @return list<string> */
    private static function gradientClasses(string $classes): array
    {
        return array_values(array_filter(
            explode(' ', $classes),
            static fn (string $c): bool => preg_match('/^t-g(to|dir)-/', $c) === 1,
        ));
    }

    public function testTheCurrentPagesFadeToKeepsTheItemsDirection(): void
    {
        $classes = $this->activeLink(['gradient' => ['to' => self::tok('color.surface')]]);
        self::assertSame(['t-gto-surface', 't-gdir-radial'], self::gradientClasses($classes));
    }

    public function testTheCurrentPagesResetTurnsTheGradientOff(): void
    {
        $classes = $this->activeLink(['gradient' => ['to' => ['type' => 'reset']]]);
        self::assertSame([], self::gradientClasses($classes));
    }

    public function testAnUnavailableCurrentPageColourFallsThroughToTheItems(): void
    {
        $classes = $this->activeLink(['gradient' => ['to' => self::tok('color.brand-1')]]);
        self::assertSame(['t-gto-accent', 't-gdir-radial'], self::gradientClasses($classes));
    }

    public function testAStyleClassGradientStaysOnTheRoot(): void
    {
        $this->connection()->table('style_classes')->insert([
            'id' => 'gradclass001', 'name' => 'Fade', 'name_key' => 'fade', 'version' => 1,
            'style' => json_encode(['gradient' => ['to' => self::tok('color.accent')]]),
            'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->container()->get(StyleClassProvider::class)->refresh();
        $html = $this->render([['id' => 'cardgraded01', 'type' => 'card', 'data' => ['title' => 'Faded'],
            'settings' => ['classes' => ['gradclass001'], 'style' => ['typography' => [
                'weight' => ['base' => ['type' => 'token', 'value' => 'weight.bold']],
            ]]]]]);
        self::assertSame(1, preg_match('~class="(thallo-block thallo-block-card[^"]*)"~', $html, $root), $html);
        self::assertSame(['t-gto-accent', 't-gdir-down'], self::gradientClasses($root[1]));
        self::assertSame(1, preg_match('~class="(thallo-block-card__title[^"]*)"~', $html, $title), $html);
        self::assertSame([], self::gradientClasses($title[1]));
        self::assertStringContainsString('t-weight-bold', $title[1], 'the title draws its own target');
    }
}
