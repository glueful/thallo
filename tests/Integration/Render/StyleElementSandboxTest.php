<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Render;

use Glueful\Cache\CacheStore;
use Glueful\Events\EventService;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\SyncsBlockStyleDeclarations;
use Thallo\Render\RenderContextExtension;
use Thallo\Render\Templates\RenderTemplateLoader;
use Thallo\Render\Templates\TemplateLinter;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\Templates\TemplateUpdated;
use Thallo\Render\TwigFactory;

/**
 * A database template may call `style_element()` (custom style values spec §3.4): the sandbox's
 * function allowlist admits it, a function outside the allowlist is still refused, and a saved
 * override lints clean and renders through the DB loader with the class and its variable.
 */
final class StyleElementSandboxTest extends AppTestCase
{
    use SyncsBlockStyleDeclarations;

    private const SOURCE = '<div{{ style_element("root", "dbbutton") }}><a{{ style_element("control") }}>'
        . '{{ data.label }}</a></div>';

    protected function setUp(): void
    {
        parent::setUp();
        $this->syncBlockStyleDeclarations();
    }

    protected function tearDown(): void
    {
        $this->container()->get(CacheStore::class)->deletePattern('render:*');
        parent::tearDown();
    }

    public function testTheSandboxAdmitsStyleElement(): void
    {
        $linter = $this->container()->get(TemplateLinter::class);
        self::assertSame([], $linter->lint(self::SOURCE, 'blocks/button.twig'));
        self::assertNotSame([], $linter->lint('<div{{ cycle(["a"], 0) }}></div>', 'blocks/button.twig'));
    }

    public function testADatabaseTemplateUsingStyleElementSavesAndRenders(): void
    {
        (new TemplateRepository($this->connection()))->save('default', 'blocks/button.twig', self::SOURCE, null);
        $this->container()->get(EventService::class)->dispatch(new TemplateUpdated('default', 'blocks/button.twig'));

        $extension = $this->container()->get(RenderContextExtension::class);
        $extension->resetPerRenderState();
        $extension->setAnnotationScope('none');
        $env = $this->container()->get(TwigFactory::class)->environment();
        // As the render controller does before every render: the shared DB loader reloads its map.
        $loader = $env->getLoader();
        self::assertInstanceOf(RenderTemplateLoader::class, $loader);
        $loader->resetForRender();
        $html = $env->createTemplate('{{ blocks(l) }}')->render(['l' => [[
                'id' => 'dbbutton0001', 'type' => 'button', 'data' => ['label' => 'Go', 'url' => '/'],
                'settings' => ['style' => ['spacing' => ['padding' => ['top' => ['base' => [
                    'type' => 'literal', 'number' => 18, 'unit' => 'px',
                ]]]]]],
            ]]]);
        self::assertStringContainsString(
            '<div class="dbbutton t-pt-custom" style="--t-custom-pt:18px"><a>Go</a></div>',
            $html,
        );
    }
}
