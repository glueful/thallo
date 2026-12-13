<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Render;

use Glueful\Cache\CacheStore;
use Glueful\Cache\Drivers\ArrayCacheDriver;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Render\RenderContextExtension;
use Thallo\Render\Templates\DatabaseTemplateLoader;
use Thallo\Render\Templates\RenderTemplateLoader;
use Thallo\Render\Templates\TemplateLinter;
use Thallo\Render\Templates\TemplatePolicy;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\ThemeLocator;
use Thallo\Render\TwigFactory;
use Twig\Environment;
use Twig\Error\LoaderError;
use Twig\Loader\FilesystemLoader;

final class DbTemplateLoaderTest extends AppTestCase
{
    private function repo(): TemplateRepository
    {
        return new TemplateRepository($this->connection());
    }

    /** A fresh environment over the composite loader for the given theme. */
    private function env(
        string $theme = 'default',
        ?CacheStore $cache = null,
        ?LoggerInterface $logger = null,
    ): Environment {
        $base = $this->appContext()->getBasePath();
        $db = new DatabaseTemplateLoader($this->repo(), $this->container()->get(TemplateLinter::class), $theme);
        $db->rememberIn($cache);
        $db->logTo($logger ?? new NullLogger());
        $factory = new TwigFactory(
            new ThemeLocator($theme, $base . '/themes'),
            $this->container()->get(RenderContextExtension::class),
            $base . '/storage/cache/twig',
            $db,
        );
        return $factory->environment();
    }

    /** @return AbstractLogger&object{said: list<array{string, string}>} */
    private static function logger(): AbstractLogger
    {
        return new class extends AbstractLogger {
            /** @var list<array{string, string}> */
            public array $said = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->said[] = [$context['template'], $context['error']];
            }
        };
    }

    /** Past the save: what a version says is changed under it. */
    private function rewrite(string $path, string $source): void
    {
        $this->connection()->table('render_template_versions')
            ->where('uuid', '=', $this->repo()->overrideMap('default')[$path])
            ->update(['source' => $source]);
    }

    public function testDbOverrideShadowsFilesystemAndDeactivateFallsBack(): void
    {
        $env = $this->env();
        $fsRendered = $env->render('entry.twig', ['entry' => ['fields' => ['title' => 'T']]]);

        $this->repo()->save('default', 'entry.twig', 'DBOVERRIDE:{{ entry.fields.title }}', null);
        $loader = $env->getLoader();
        self::assertInstanceOf(RenderTemplateLoader::class, $loader);
        $loader->resetForRender();
        self::assertSame(
            'DBOVERRIDE:T',
            $env->render('entry.twig', ['entry' => ['fields' => ['title' => 'T']]]),
        );

        $this->repo()->deactivate('default', 'entry.twig');
        $loader->resetForRender();
        self::assertSame(
            $fsRendered,
            $env->render('entry.twig', ['entry' => ['fields' => ['title' => 'T']]]),
        );
    }

    /** THE ChainLoader regression (spec §3): a miss must not poison later existence. */
    public function testDbOnlyTemplateResolvesAfterAnEarlierMissInTheSameProcess(): void
    {
        $env = $this->env();
        $loader = $env->getLoader();
        self::assertInstanceOf(RenderTemplateLoader::class, $loader);

        self::assertFalse($loader->exists('entry/interview.twig')); // the poisoning miss
        $this->repo()->save('default', 'entry/interview.twig', 'INTERVIEW:{{ entry.x }}', null);
        $loader->resetForRender();
        self::assertTrue($loader->exists('entry/interview.twig'));
        self::assertSame('INTERVIEW:1', $env->render('entry/interview.twig', ['entry' => ['x' => 1]]));
    }

    public function testEverySaveIsANewCompiledCacheEntryAndOldVersionsStayImmutable(): void
    {
        $this->repo()->save('default', 'k.twig', 'one', null);
        $env = $this->env();
        $loader = $env->getLoader();
        $keyOne = $loader->getCacheKey('k.twig');

        $this->repo()->save('default', 'k.twig', 'two', null);
        self::assertInstanceOf(RenderTemplateLoader::class, $loader);
        $loader->resetForRender();
        self::assertNotSame($keyOne, $loader->getCacheKey('k.twig')); // version in the key
        self::assertSame('two', $env->render('k.twig'));
        self::assertTrue($loader->isFresh('k.twig', 0));

        // Policy version is part of the key (spec §3/§4): a tightening bumps
        // TemplatePolicy::CACHE_VERSION and orphans every compiled DB template.
        self::assertStringContainsString(
            ':policy:' . TemplatePolicy::CACHE_VERSION,
            $loader->getCacheKey('k.twig'),
        );
    }

    /** A new save of it is refused; one that is there already goes on being drawn. */
    public function testAnOverrideOverTheLimitsOfASaveIsStillDrawn(): void
    {
        $this->repo()->save('default', 'large.twig', str_repeat('y', 600 * 1024) . '{{ a }}', null);
        $deep = str_repeat('{% if a %}', 510) . 'x' . str_repeat('{% endif %}', 510);
        $this->repo()->save('default', 'deep.twig', $deep, null);
        $env = $this->env();

        self::assertStringEndsWith('yz', $env->render('large.twig', ['a' => 'z']));
        self::assertSame('x', $env->render('deep.twig', ['a' => 1]));
    }

    /** Compile-time enforcement: a row written AROUND the API never executes. */
    public function testMaliciousRowInsertedViaSqlFailsAtCompileNotAtSave(): void
    {
        // Straight SQL — bypasses the save-time lint entirely.
        $this->repo()->save('default', 'evil.twig', 'placeholder', null);
        $map = $this->repo()->overrideMap('default');
        $this->connection()->table('render_template_versions')
            ->where('uuid', '=', $map['evil.twig'])
            ->update(['source' => "{{ constant('PHP_VERSION') }}"]);

        $env = $this->env();
        $this->expectException(LoaderError::class);
        $env->render('evil.twig');
    }

    /** An edit saved under older rules: the theme's own file is drawn until the edit is corrected. */
    public function testAnEditThatNoLongerPassesGivesWayToTheThemesFile(): void
    {
        $context = ['entry' => ['fields' => ['title' => 'T']], 'names' => ['b', 'a']];
        $fromFile = $this->env()->render('entry.twig', $context);

        $this->repo()->save('default', 'entry.twig', "EDIT:{{ names|sort('strcmp')|join }}", null);
        $env = $this->env();
        self::assertSame($fromFile, $env->render('entry.twig', $context));
        // Compiled already: the file is still what counts, and a newer file is read again.
        self::assertSame($fromFile, $this->env()->render('entry.twig', $context));
        self::assertFalse($env->getLoader()->isFresh('entry.twig', 0));

        $this->repo()->save('default', 'entry.twig', 'EDIT:{{ names|sort|join }}', null);
        $loader = $env->getLoader();
        self::assertInstanceOf(RenderTemplateLoader::class, $loader);
        $loader->resetForRender();
        self::assertSame('EDIT:ab', $env->render('entry.twig', $context));
    }

    /** With no file to take its place, it is as if the template were not there. */
    public function testAnEditThatNoLongerPassesAndHasNoFileIsNotFound(): void
    {
        $this->repo()->save('default', 'entry/interview.twig', "{{ names|sort('strcmp')|join }}", null);
        $this->repo()->save('default', 'entry/report.twig', '{{ names|sort|join }}', null);
        $loader = $this->env()->getLoader();
        self::assertFalse($loader->exists('entry/interview.twig'));
        self::assertTrue($loader->exists('entry/report.twig'));
    }

    public function testTheLogNamesAnEditThatIsNotUsedOnce(): void
    {
        $this->repo()->save('default', 'entry.twig', "{{ names|sort('strcmp')|join }}", null);
        $logger = self::logger();
        $db = new DatabaseTemplateLoader(
            $this->repo(),
            $this->container()->get(TemplateLinter::class),
            'default',
        );
        $db->logTo($logger);
        self::assertFalse($db->passes('entry.twig'));
        self::assertFalse($db->passes('entry.twig'));
        self::assertCount(1, $logger->said);
        self::assertSame('entry.twig', $logger->said[0][0]);
        self::assertStringContainsString('line 1: Filter "sort" takes no argument here.', $logger->said[0][1]);
    }

    /** A page asks this of every edit with no file under it, so the next process does not read it again. */
    public function testWhetherAnEditPassesIsWorkedOutOnceForAllProcesses(): void
    {
        $this->repo()->save('default', 'entry/report.twig', '{{ names|sort|join }}', null);
        $this->repo()->save('default', 'entry/interview.twig', "{{ names|sort('strcmp')|join }}", null);
        $cache = new ArrayCacheDriver();
        $logger = self::logger();
        $first = $this->env('default', $cache, $logger)->getLoader();
        self::assertTrue($first->exists('entry/report.twig'));
        self::assertFalse($first->exists('entry/interview.twig'));

        // Were they read now, each would get the other answer.
        $this->rewrite('entry/report.twig', "{{ names|sort('strcmp')|join }}");
        $this->rewrite('entry/interview.twig', '{{ names|sort|join }}');
        $second = $this->env('default', $cache, $logger);
        self::assertTrue($second->getLoader()->exists('entry/report.twig'));
        self::assertFalse($second->getLoader()->exists('entry/interview.twig'));
        self::assertCount(1, $logger->said);

        // Nothing is compiled on the word of the store alone.
        $this->expectException(LoaderError::class);
        $second->render('entry/report.twig');
    }

    /** A save, or other rules, ask again. */
    public function testWhetherAnEditPassesIsWorkedOutAgainForANewVersionAndForOtherRules(): void
    {
        $cache = new ArrayCacheDriver();
        $this->repo()->save('default', 'entry/report.twig', "{{ names|sort('strcmp')|join }}", null);
        $loader = $this->env('default', $cache)->getLoader();
        self::assertFalse($loader->exists('entry/report.twig'));

        $this->repo()->save('default', 'entry/report.twig', '{{ names|sort|join }}', null);
        $loader = $this->env('default', $cache)->getLoader();
        $key = $loader->getCacheKey('entry/report.twig');
        $said = static fn (int $policy): string
            => DatabaseTemplateLoader::answersKey('', 'default', $policy, Environment::VERSION);
        // What the rules before these, and the ones after, said of this same version.
        $rules = TemplatePolicy::CACHE_VERSION;
        foreach ([$rules - 1, $rules + 1] as $other) {
            $cache->set($said($other), [str_replace(":policy:{$rules}", ":policy:{$other}", $key) => false]);
        }
        // Another version of Twig may read it another way.
        $cache->set(
            DatabaseTemplateLoader::answersKey('', 'default', $rules, Environment::VERSION . '1'),
            [$key => false],
        );
        self::assertTrue($loader->exists('entry/report.twig'));
        self::assertSame([$key => true], $cache->get($said($rules))); // and nothing of the version before
        $cache->set($said($rules), [$key => false]);
        self::assertFalse($this->env('default', $cache)->getLoader()->exists('entry/report.twig'));
    }

    public function testWithoutAWorkingCacheThePageIsTheSame(): void
    {
        $this->repo()->save('default', 'entry/report.twig', '{{ names|sort|join }}', null);
        $this->repo()->save('default', 'entry/interview.twig', "{{ names|sort('strcmp')|join }}", null);
        $broken = $this->createStub(CacheStore::class);
        $broken->method('get')->willThrowException(new \RuntimeException('no cache'));
        $broken->method('set')->willThrowException(new \RuntimeException('no cache'));
        $strange = new ArrayCacheDriver();
        $key = $this->env()->getLoader()->getCacheKey('entry/report.twig');
        $at = DatabaseTemplateLoader::answersKey(
            '',
            'default',
            TemplatePolicy::CACHE_VERSION,
            Environment::VERSION,
        );
        $strange->set($at, [$key => 'else']);
        $stranger = new ArrayCacheDriver();
        $stranger->set($at, 'something');
        foreach ([null, $broken, $strange, $stranger] as $cache) {
            $env = $this->env('default', $cache);
            self::assertSame('ab', $env->render('entry/report.twig', ['names' => ['b', 'a']]));
            self::assertTrue($env->getLoader()->exists('entry/report.twig'));
            self::assertFalse($env->getLoader()->exists('entry/interview.twig'));
        }
    }

    /** Neither says anything about the edit. */
    public function testAFaultOfTheDatabaseOrAVersionThatWentAwayIsNotRemembered(): void
    {
        $this->repo()->save('default', 'entry/report.twig', '{{ names|sort|join }}', null);
        $cache = new ArrayCacheDriver();
        $logger = self::logger();
        $loader = $this->env('default', $cache, $logger)->getLoader();
        $loader->getCacheKey('entry/report.twig'); // the map is read now

        // Another is saved after the map was read: what is found is not the version that was asked for.
        $this->repo()->save('default', 'entry/report.twig', "{{ names|sort('strcmp')|join }}", null);
        self::assertFalse($loader->exists('entry/report.twig'));
        $this->repo()->deactivate('default', 'entry/report.twig');
        self::assertFalse($loader->exists('entry/report.twig'));
        self::assertSame([], $cache->getAllKeys());
        self::assertSame([], $logger->said);

        $this->repo()->save('default', 'entry/report.twig', '{{ names|sort|join }}', null);
        self::assertInstanceOf(RenderTemplateLoader::class, $loader);
        $loader->resetForRender();
        $loader->getCacheKey('entry/report.twig');
        $pdo = $this->connection()->getPDO();
        $pdo->exec('ALTER TABLE render_template_versions RENAME TO render_template_versions_away');
        try {
            $loader->exists('entry/report.twig');
            self::fail('A fault of the database was taken for an answer.');
        } catch (\PDOException | \Glueful\Database\Exceptions\DatabaseException) {
            self::assertSame([], $cache->getAllKeys());
        } finally {
            $pdo->exec('ALTER TABLE render_template_versions_away RENAME TO render_template_versions');
        }
        self::assertTrue($loader->exists('entry/report.twig'));
        self::assertCount(1, $cache->getAllKeys());
    }

    /**
     * What is compiled for an edit that is not used is the file in its place, so it counts for that file
     * only: another may be older.
     */
    public function testAnotherFileInThePlaceOfAnEditIsCompiledAnew(): void
    {
        $this->repo()->save('default', 'entry.twig', "{{ names|sort('strcmp')|join }}", null);
        $folders = [];
        $drawn = [];
        try {
            foreach (['ONE' => 1000, 'TWO' => 0] as $text => $later) {
                $folders[] = $dir = sys_get_temp_dir() . '/thallo-place-' . bin2hex(random_bytes(4));
                mkdir($dir);
                file_put_contents($dir . '/entry.twig', $text);
                touch($dir . '/entry.twig', 1_700_000_000 + $later);
                $db = new DatabaseTemplateLoader(
                    $this->repo(),
                    $this->container()->get(TemplateLinter::class),
                    'default',
                );
                $loader = new RenderTemplateLoader($db, new FilesystemLoader($dir));
                $env = new Environment($loader, ['cache' => $folders[0] . '/compiled', 'auto_reload' => true]);
                $env->addExtension($this->container()->get(RenderContextExtension::class));
                $drawn[] = $env->render('entry.twig');
            }
        } finally {
            foreach ($folders as $dir) {
                $in = new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS);
                $all = new \RecursiveIteratorIterator($in, \RecursiveIteratorIterator::CHILD_FIRST);
                foreach ($all as $file) {
                    $file->isDir() ? rmdir((string) $file) : unlink((string) $file);
                }
                rmdir($dir);
            }
        }
        self::assertSame(['ONE', 'TWO'], $drawn);
    }

    public function testNewlyAllowlistedStateFunctionsExecuteThroughDbOverride(): void
    {
        $source = <<<'TWIG'
        {% set preview = is_preview() %}
        {% set claimed = claim_priority_image() %}
        {% set colorMode = color_mode_enabled() %}
        {% set colorScript = color_mode_script() %}
        {% set globalColors = theme_colors_style() %}
        {% set scope = theme_style_scope('blue', 'slate') %}
        {{ colorScript }}{{ globalColors }}{{ scope.class }}{{ scope.style }}DB-RUNTIME-OK
        TWIG;

        $this->repo()->save('default', 'policy-v17-functions.twig', $source, null);
        self::assertStringContainsString(
            'DB-RUNTIME-OK',
            $this->env()->render('policy-v17-functions.twig'),
        );
    }

    /**
     * Disk-only pin (TemplatePolicy::DISK_ONLY_TEMPLATES) holds at RENDER, not just at
     * the admin API layer: a stray active row for a pinned path — written straight via
     * the repository, the same way a raw SQL insert or migration would — must stay
     * invisible to the composite loader. A normal (non-pinned) path is unaffected.
     */
    public function testDiskOnlyPinIgnoresStrayDbOverrideAtRender(): void
    {
        $env = $this->env();
        $fsRendered = $env->render('blocks/html.twig', ['data' => ['code' => 'fs-content']]);

        $this->repo()->save('default', 'blocks/html.twig', 'DB-SHOULD-NEVER-RENDER', null);
        // Prove the row is really active — the pin, not a missing row, is why it loses.
        self::assertArrayHasKey('blocks/html.twig', $this->repo()->overrideMap('default'));

        $loader = $env->getLoader();
        self::assertInstanceOf(RenderTemplateLoader::class, $loader);
        $loader->resetForRender();

        $rendered = $env->render('blocks/html.twig', ['data' => ['code' => 'fs-content']]);
        self::assertSame($fsRendered, $rendered, 'The filesystem source must win for a disk-only pinned path.');
        self::assertStringNotContainsString('DB-SHOULD-NEVER-RENDER', $rendered);

        // Regression: a normal path still resolves DB-first.
        $this->repo()->save('default', 'entry.twig', 'DB-WINS:{{ entry.fields.title }}', null);
        $loader->resetForRender();
        self::assertSame(
            'DB-WINS:T',
            $env->render('entry.twig', ['entry' => ['fields' => ['title' => 'T']]]),
        );
    }

    public function testNoDbLoaderMeansPureFilesystemBehavior(): void
    {
        $base = $this->appContext()->getBasePath();
        $factory = new TwigFactory(
            new ThemeLocator('default', $base . '/themes'),
            $this->container()->get(RenderContextExtension::class),
            $base . '/storage/cache/twig',
        );
        $env = $factory->environment();
        self::assertNotInstanceOf(RenderTemplateLoader::class, $env->getLoader());

        // An active DB override is INVISIBLE without the DB loader (kill-switch seam).
        $this->repo()->save('default', 'entry.twig', 'DBOVERRIDE:x', null);
        self::assertStringNotContainsString(
            'DBOVERRIDE',
            $env->render('entry.twig', ['entry' => ['fields' => ['title' => 'T']]]),
        );
    }
}
