<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Themes;

use Glueful\Application;
use Glueful\Cache\CacheStore;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\ThemeFixture;
use Thallo\Render\Templates\TemplateLinter;
use Thallo\Render\Templates\TemplateRepository;

/**
 * A live theme whose home page includes itself, from its files or from a Theme editor override:
 * the visitor gets the theme's error page and the log names the template going round.
 */
final class RenderDepthServedTest extends AppTestCase
{
    private const ENDLESS = "{% if true %}{% include 'index.twig' %}{% endif %}";

    /** Its own name per test: Twig keeps a compiled template for the life of the process. */
    private string $theme;

    protected function setUp(): void
    {
        parent::setUp();
        $this->theme = 'depth' . bin2hex(random_bytes(4));
        ThemeFixture::write($this->themeDir(), $this->theme);
    }

    protected function tearDown(): void
    {
        $base = $this->appContext()->getBasePath();
        self::remove($this->themeDir());
        self::remove($base . '/storage/cache/twig/' . $this->theme);
        $this->container()->get(CacheStore::class)->deletePattern('render:*');
        self::resetSharedRepositoryConnection();
        parent::tearDown();
    }

    public function testAThemeFileThatIncludesItselfIsStopped(): void
    {
        $this->writeIndex(self::ENDLESS);

        $this->assertHomePageIsStopped();
    }

    public function testAThemeEditorOverrideThatIncludesItselfIsStopped(): void
    {
        $this->writeIndex('from the file');
        (new TemplateRepository($this->connection()))->save($this->theme, 'index.twig', self::ENDLESS, null);

        $this->assertHomePageIsStopped();
    }

    /** The Theme editor's own check passes both: neither template is wrong by itself. */
    public function testAnOverrideThatLooksForABlockRoundACircleIsStopped(): void
    {
        $sources = [
            'index.twig' => "{% extends 'loop.twig' %}{% set x = block('nope') %}",
            'loop.twig' => "{% extends 'index.twig' %}",
        ];
        $templates = new TemplateRepository($this->connection());
        foreach ($sources as $path => $source) {
            self::assertSame([], $this->container()->get(TemplateLinter::class)->lint($source, $path));
            $templates->save($this->theme, $path, $source, null);
        }

        $this->assertHomePageIsStopped('index.twig > loop.twig > index.twig');
    }

    private function assertHomePageIsStopped(string $round = 'index.twig > index.twig'): void
    {
        $logger = new class extends AbstractLogger {
            /** @var list<string> */
            public array $errors = [];

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                if ((string) $message === 'thallo-render: template render failed') {
                    $this->errors[] = (string) $context['error'];
                }
            }
        };
        $app = self::bootAppWithConfigOverride('render', ['theme' => $this->theme]);
        $app->getContainer()->load([LoggerInterface::class => $logger]);

        $response = (new Application($app))->handle(Request::create('/', 'GET'));

        self::assertSame(500, $response->getStatusCode());
        self::assertStringContainsString('text/html', (string) $response->headers->get('Content-Type'));
        self::assertStringContainsString('Something went wrong', (string) $response->getContent());
        self::assertCount(1, $logger->errors, 'the error page itself rendered');
        self::assertStringContainsString($round, $logger->errors[0]);
    }

    private function writeIndex(string $source): void
    {
        file_put_contents($this->themeDir() . '/templates/index.twig', $source);
    }

    private function themeDir(): string
    {
        return $this->appContext()->getBasePath() . '/themes/' . $this->theme;
    }

    private static function remove(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($dir);
    }
}
