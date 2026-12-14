<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Themes;

use Glueful\Cache\CacheStore;
use Glueful\Queue\Contracts\JobInterface;
use Glueful\Queue\Contracts\QueueDriverInterface;
use Glueful\Queue\Contracts\WorkerMonitorInterface;
use Glueful\Queue\QueueManager;
use Glueful\Queue\WorkerOptions;
use Glueful\Scheduler\JobScheduler;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Thallo\Commerce\Shop\ShopPageCache;
use Thallo\Contracts\Style\ShippedTemplateCheck;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Render\Http\Controllers\RenderController;
use Thallo\Render\Http\Middleware\RenderPageCache;
use Thallo\Render\RenderErrorCache;
use Thallo\Render\RenderServiceProvider;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\ThemeLocator;
use Thallo\Render\Themes\JobBoundaryMonitor;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeRecords;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\TwigFactory;

/**
 * A worker's container lives for many jobs. Each one is served the theme of its own time, and the
 * same theme to its end.
 */
final class ThemePerJobTest extends AppTestCase
{
    use InstalledThemes;

    private string $out;

    private int $pushed = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->out = (string) tempnam(sys_get_temp_dir(), 'theme-marker');
        $this->clearQueue();
    }

    protected function tearDown(): void
    {
        $this->clearQueue();
        unlink($this->out);
        $this->container()->get(SettingsStore::class)->forget('theme');
        $this->removeInstalledThemes();
        self::resetSharedRepositoryConnection();
        self::restoreSharedPermissionProvider();
        parent::tearDown();
    }

    public function testTwoJobsInOneWorkerEachUseTheThemeOfTheirTime(): void
    {
        $one = $this->installed(['templates/marker.twig' => 'one']);
        $two = $one->replacedBy($this->version($one->name, ['templates/marker.twig' => 'two']));
        $copied = $this->theme(['templates/marker.twig' => 'hand-copied']);

        $this->push([['render', 'first'], ['record', $this->written($two, $one)]]);
        $this->push([['render', 'second'], ['choose', $copied]]);
        $this->push([['render', 'third'], ['choose', $two->name]]);
        $this->push([['render', 'fourth']]);
        $this->work($one->name);

        self::assertSame(
            ['first: one unit 1', 'second: two unit 2', 'third: hand-copied unit 3', 'fourth: two unit 4'],
            $this->lines(),
        );
    }

    public function testAJobThatSpansAReplacementUsesOneVersionThroughout(): void
    {
        $one = $this->installed([
            'templates/marker.twig' => "one {{ asset('a.css') }} {% include 'part.twig' %}",
            'templates/part.twig' => 'part one',
            'assets/a.css' => '',
        ]);
        $two = $one->replacedBy($this->version($one->name, ['templates/marker.twig' => 'two']));

        $this->push([
            ['render', 'before'],
            ['record', $this->written($two, $one)],
            ['choose', 'default'],
            ['render', 'after'],
            ['choose', $one->name],
        ]);
        $this->push([['render', 'next']]);
        $this->work($one->name);

        [$before, $after, $next] = $this->lines();
        self::assertStringContainsString("/theme-assets/~{$one->name}/{$one->revision}/a.css?", $before);
        self::assertStringEndsWith(' part one unit 1', $before);
        self::assertSame(substr($before, strlen('before')), substr($after, strlen('after')));
        self::assertSame('next: two unit 2', $next);
    }

    /** What the container builds once: each goes by the theme of the job, not of the first that asked. */
    public function testWhatIsBuiltOnceFollowsTheThemeOfTheJob(): void
    {
        $one = $this->installed(['templates/404.twig' => 'lost in one']);
        $two = $one->replacedBy($this->version($one->name, ['templates/404.twig' => 'lost in two']));
        $copied = $this->theme(['templates/404.twig' => 'lost in the copy']);

        $container = self::bootAppWithConfigOverride('render', ['theme' => $one->name, 'cache_enabled' => true])
            ->getContainer();
        $container->get(TemplateRepository::class)->save($copied, 'marker.twig', 'an override', null);
        $cache = $container->get(CacheStore::class);
        $seen = function () use ($container, $cache): array {
            $cache->deletePattern('render:*');
            $cache->deletePattern('shop:*');
            $page = static fn (): Response => new Response('a', 200, ['Content-Type' => 'text/html']);
            $container->get(RenderPageCache::class)->handle(Request::create('/a'), $page);
            $container->get(ShopPageCache::class)->handle(Request::create('/shop/b'), $page);
            // Its body is the controller's own Twig environment's.
            $container->get(RenderErrorCache::class);
            $lost = $container->get(RenderController::class)->page(Request::create('/nowhere'), 'nowhere');
            $names = [];
            foreach ($cache->getAllKeys() as $key) {
                if (preg_match('~\A(?:render|shop::en):([^:]+):[^:]*?(?:-v([0-9a-f]{12}))?-a[^:]*:~', $key, $m) === 1) {
                    $names[] = $m[1] . (isset($m[2]) ? "@{$m[2]}" : '');
                }
            }
            $twig = $container->get(TwigFactory::class)->environment();
            return [
                (string) $lost->getContent(),
                count($names),
                array_values(array_unique($names)),
                $twig->getLoader()->exists('marker.twig'),
            ];
        };

        self::assertSame(
            ['lost in one', 3, ["{$one->name}@" . substr($one->revision, 0, 12)], false],
            $seen(),
        );
        $this->record($two);
        self::assertSame('lost in one', $seen()[0]);
        $container->get(ThemeResolver::class)->forget();
        self::assertSame(
            ['lost in two', 3, ["{$one->name}@" . substr($two->revision, 0, 12)], false],
            $seen(),
        );
        $this->choose($copied);
        self::assertSame('lost in two', $seen()[0]);
        $container->get(ThemeResolver::class)->forget();
        self::assertSame(['lost in the copy', 3, [$copied], true], $seen());
        self::assertSame($copied, $container->get(ThemeLocator::class)->activePaths()['name']);
    }

    /** The check asks for the theme of the workspace it is in at each call, and every block type is a call. */
    public function testTheTemplateCheckLeavesTheSettingsReadInTheJobAlone(): void
    {
        $container = self::bootAppWithConfigOverride('render', ['theme' => 'default'])->getContainer();
        $check = $container->get(ShippedTemplateCheck::class);
        $own = $this->theme(['templates/blocks/container.twig' => 'its own']);
        self::assertTrue($check->isShippedTemplate('container'));

        $container->get(ThemeResolver::class)->forget();
        $this->choose($own);
        self::assertFalse($check->isShippedTemplate('container'), 'a new job reads the choice anew');
        $this->choose('default');
        self::assertFalse($check->isShippedTemplate('container'), 'and once');
        // As whoever goes from one workspace to the next does.
        $container->get(SettingsStore::class)->clearCache();
        self::assertTrue($check->isShippedTemplate('container'));
        $this->choose($own);
        $container->get(SettingsStore::class)->clearCache();
        self::assertFalse($check->isShippedTemplate('container'), 'the theme is not remembered for a job');
    }

    /** Whoever binds the monitor, the container's worker tells it, and a job is still a unit of work. */
    public function testTheContainersWorkerUsesTheMonitorThatIsBound(): void
    {
        $job = $this->createStub(JobInterface::class);
        $driver = $this->createStub(QueueDriverInterface::class);
        $driver->method('pop')->willReturn($job);
        $queues = $this->createStub(QueueManager::class);
        $queues->method('connection')->willReturn($driver);
        $monitor = $this->createMock(WorkerMonitorInterface::class);
        $monitor->expects(self::once())->method('recordJobStart')->with(self::identicalTo($job));
        $bound = [QueueManager::class => $queues, WorkerMonitorInterface::class => $monitor];
        $container = new class ($this->container(), $bound) implements ContainerInterface {
            /** @param array<string,object> $bound */
            public function __construct(private readonly ContainerInterface $app, private readonly array $bound)
            {
            }

            public function get(string $id): mixed
            {
                return $this->bound[$id] ?? $this->app->get($id);
            }

            public function has(string $id): bool
            {
                return isset($this->bound[$id]) || $this->app->has($id);
            }
        };
        $resolver = $this->container()->get(ThemeResolver::class);
        $unit = $resolver->unit();

        self::assertTrue(
            RenderServiceProvider::makeQueueWorker($container)->runOnce('any', ['any'], new WorkerOptions()),
        );
        self::assertSame($unit + 1, $resolver->unit());
    }

    public function testTheWrappedMonitorStillGetsEveryCall(): void
    {
        $job = $this->createStub(JobInterface::class);
        $calls = [
            'registerWorker' => ['w', ['pid' => 1]],
            'updateWorkerHeartbeat' => ['w', ['jobs_processed' => 1]],
            'unregisterWorker' => ['w', ['stopped_at' => 'now']],
            'recordJobStart' => [$job],
            'recordJobSuccess' => [$job, 1.5],
            'recordJobFailure' => [$job, new \RuntimeException('no'), 2.5],
            'getActiveWorkers' => [],
            'cleanupOldWorkers' => [3],
            'cleanupOldMetrics' => [4],
            'isEnabled' => [],
        ];
        $methods = array_map(
            static fn (\ReflectionMethod $method): string => $method->getName(),
            (new \ReflectionClass(WorkerMonitorInterface::class))->getMethods(),
        );
        self::assertEqualsCanonicalizing($methods, array_keys($calls));

        $answers = ['getActiveWorkers' => [['uuid' => 'w']]]
            + array_fill_keys(['cleanupOldWorkers', 'cleanupOldMetrics', 'isEnabled'], true);
        $resolver = $this->container()->get(ThemeResolver::class);
        $unit = $resolver->unit();
        $bound = $this->createMock(WorkerMonitorInterface::class);
        foreach ($calls as $method => $arguments) {
            $call = $bound->expects(self::once())->method($method)->with(...$arguments);
            if (isset($answers[$method])) {
                $call->willReturn($answers[$method]);
            }
            if ($method === 'recordJobStart') {
                $call->willReturnCallback(static fn () => self::assertSame($unit + 1, $resolver->unit()));
            }
        }
        $monitor = new JobBoundaryMonitor($bound, $resolver);
        foreach ($calls as $method => $arguments) {
            self::assertSame($answers[$method] ?? null, $monitor->{$method}(...$arguments), $method);
        }
        self::assertSame($unit + 1, $resolver->unit(), 'only a job that starts is a new unit of work');
    }

    public function testAScheduledJobAfterAnotherResolvesAfresh(): void
    {
        $one = $this->installed(['templates/marker.twig' => 'one']);
        $two = $one->replacedBy($this->version($one->name, ['templates/marker.twig' => 'two']));
        $three = $two->replacedBy($this->version($one->name, ['templates/marker.twig' => 'three']));
        $context = self::bootAppWithConfigOverride('render', ['theme' => $one->name]);
        $render = static fn (): string => $context->getContainer()->get(TwigFactory::class)
            ->environment()->render('marker.twig');
        $scheduler = new JobScheduler(null, $context);
        $scheduler->register('@yearly', function () use ($render, $two): string {
            $before = $render();
            $this->record($two);
            return $before . ', ' . $render();
        }, 'theme-first');
        $scheduler->register('@yearly', function () use ($render, $three): string {
            $seen = $render();
            $this->record($three);
            throw new \RuntimeException($seen);
        }, 'theme-failing');
        $scheduler->register('@yearly', $render, 'theme-last');

        self::assertSame('one, one', $scheduler->runJob('theme-first'));
        try {
            $scheduler->runJob('theme-failing');
            self::fail('The task threw.');
        } catch (\RuntimeException $e) {
            self::assertSame('two', $e->getMessage());
        }
        self::assertSame('three', $scheduler->runJob('theme-last'));
    }

    /**
     * The queue goes by whole seconds and promises no order within one, so each job is due after the
     * one before it, all of them in the past.
     *
     * @param list<array{string, mixed}> $steps
     */
    private function push(array $steps): void
    {
        $uuid = $this->container()->get(QueueManager::class)
            ->push(ThemeMarkerJob::class, ['out' => $this->out, 'steps' => $steps], ThemeMarkerJob::QUEUE);
        $due = date('Y-m-d H:i:s', time() - 3600 + 2 * $this->pushed++);
        $updated = $this->connection()->table('queue_jobs')->where('uuid', '=', $uuid)
            ->update(['available_at' => $due]);
        self::assertSame(1, $updated);
    }

    /** One real worker for every job pushed, RENDER_THEME as given. */
    private function work(string $renderTheme): void
    {
        $process = proc_open(
            [PHP_BINARY, 'glueful', 'queue:work', '--queue=' . ThemeMarkerJob::QUEUE, '--stop-when-empty',
                '--timeout=60', '--sleep=0'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            $this->appContext()->getBasePath(),
            ['RENDER_THEME' => $renderTheme] + getenv(),
        );
        self::assertIsResource($process);
        $deadline = time() + 60;
        while (($status = proc_get_status($process))['running'] && time() < $deadline) {
            usleep(50_000);
        }
        if ($status['running']) {
            proc_terminate($process, 9);
        }
        proc_close($process);
        $failed = $this->connection()->table('queue_failed_jobs')->where('queue', '=', ThemeMarkerJob::QUEUE)->get();
        self::assertSame([], array_column($failed, 'exception'));
        self::assertSame([false, 0], [$status['running'], $status['exitcode']]);
    }

    /** @return list<string> what the jobs rendered */
    private function lines(): array
    {
        return file($this->out, FILE_IGNORE_NEW_LINES) ?: [];
    }

    /**
     * The file of a record, for a job to write in place of another's.
     *
     * @return array{file: string, contents: string}
     */
    private function written(ThemeRecord $record, ThemeRecord $now): array
    {
        $records = new ThemeRecords($this->themesDir());
        $records->write($record);
        $file = "{$this->themesDir()}/.installed/{$record->name}.json";
        $contents = (string) file_get_contents($file);
        $records->write($now);
        return ['file' => $file, 'contents' => $contents];
    }

    /** The choice another process saves: not through this one's SettingsStore. */
    private function choose(string $theme): void
    {
        $this->connection()->table('settings')->where(['key' => 'theme'])->delete();
        $this->connection()->table('settings')
            ->insert(['key' => 'theme', 'value' => $theme, 'updated_at' => date('Y-m-d H:i:s')]);
    }

    private function clearQueue(): void
    {
        foreach (['queue_jobs', 'queue_failed_jobs'] as $table) {
            $this->connection()->table($table)->where('queue', '=', ThemeMarkerJob::QUEUE)->delete();
        }
    }
}
