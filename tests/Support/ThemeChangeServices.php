<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Support;

use Glueful\Database\Connection;
use Glueful\Events\EventService;
use Glueful\Extensions\Contracts\Tenancy\TenantContextRunner;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Thallo\Contracts\Content\LiveContentLock;
use Thallo\Contracts\Delivery\PreviewThemeValidator;
use Thallo\Contracts\Tenancy\WriteBarrier;
use Thallo\Contracts\Themes\ContentLossSearch;
use Thallo\Contracts\Themes\ContentLossTitles;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Render\RenderContextExtension;
use Thallo\Render\Templates\TemplateLinter;
use Thallo\Render\Themes\Archive\ThemeArchiveReader;
use Thallo\Render\Themes\Archive\ThemeArchiveWriter;
use Thallo\Render\Themes\BlockTemplates;
use Thallo\Render\Themes\Check\TemplateGraph;
use Thallo\Render\Themes\Check\ThemeCheck;
use Thallo\Render\Themes\Check\ThemeLoadCheck;
use Thallo\Contracts\ThemeBlocks\BlockRegistry;
use Thallo\Contracts\ThemeBlocks\ThemePartsReader;
use Thallo\Render\Themes\Store\WaitingVersions;
use Thallo\Render\Themes\ThemeGoingLive;
use Thallo\Render\Themes\HiddenContent;
use Thallo\Render\Themes\OverrideCheck;
use Thallo\Render\Themes\OverrideSwitch;
use Thallo\Render\Themes\Store\ThemeCleanup;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\TemplateBlockLoss;
use Thallo\Render\Themes\ThemeChanges;
use Thallo\Render\Themes\ThemeReviews;
use Thallo\Render\Themes\ThemeUploads;
use Thallo\Render\Themes\ThemeUsage;
use Thallo\Tenancy\System\SystemFlags;

/**
 * The site's own services for changing a theme, with a small theme in place of the shipped one, which takes
 * a moment to read, and with what a test wants to be different.
 */
final class ThemeChangeServices
{
    /**
     * @param string $default the folder of the small theme
     * @param float $seconds for the checks of one operation
     */
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly string $themesDir,
        private readonly string $default,
        private readonly string $renderTheme = 'default',
        private readonly float $seconds = 20.0,
    ) {
    }

    /** @param ?\Closure(): mixed $during what happens once the edits are checked */
    public function reviews(
        ?\Closure $during = null,
        ?HiddenContent $hidden = null,
        ?ThemeGoingLive $goingLive = null,
    ): ThemeReviews {
        return new ThemeReviews(
            $this->themesDir,
            $this->container->get(ThemeIncoming::class),
            $this->container->get(ThemeUploads::class),
            $this->container->get(ThemeResolver::class),
            $this->usage(),
            $this->check(),
            $this->overrides($during),
            $this->seconds,
            $hidden ?? $this->hidden(),
            $goingLive ?? $this->container->get(ThemeGoingLive::class),
        );
    }

    /** What visitors would lose, looked for and confirmed as the site does it, but for what is given. */
    public function hidden(
        ?ContentLossSearch $searches = null,
        ?LiveContentLock $live = null,
        ?LoggerInterface $logger = null,
    ): HiddenContent {
        return new HiddenContent(
            new TemplateBlockLoss(
                $this->usage(),
                $this->container->get(ThemeResolver::class),
                $this->container->get(BlockTemplates::class),
                static fn (): string => '',
                $this->container->get(\Thallo\Contracts\ThemeBlocks\ThemePartsReader::class),
            ),
            $searches ?? $this->container->get(ContentLossSearch::class),
            $this->container->get(ContentLossTitles::class),
            $live ?? $this->container->get(LiveContentLock::class),
            $logger,
        );
    }

    /**
     * @param ?callable(string): void $step
     * @param ?\Closure(): mixed $during what happens while the edits are checked
     */
    public function changes(
        ?callable $step = null,
        ?ThemeChangeLock $lock = null,
        ?EventService $events = null,
        ?LoggerInterface $logger = null,
        ?\Closure $during = null,
        ?HiddenContent $hidden = null,
        ?WaitingVersions $waiting = null,
        ?LiveContentLock $live = null,
    ): ThemeChanges {
        $lock ??= $this->container->get(ThemeChangeLock::class);
        $incoming = $this->container->get(ThemeIncoming::class);
        return new ThemeChanges(
            $this->themesDir,
            $incoming,
            $this->container->get(ThemeUploads::class),
            $this->reviews(hidden: $hidden, goingLive: new ThemeGoingLive(
                $this->container->get(ThemePartsReader::class),
                $this->container->get(BlockRegistry::class),
                $live ?? $this->container->get(LiveContentLock::class),
                $lock,
                $waiting ?? new WaitingVersions($this->themesDir, $this->container->get(Connection::class), $lock),
                $this->container->has(TenantContextRunner::class)
                    ? $this->container->get(TenantContextRunner::class)
                    : null,
            )),
            $this->container->get(ThemeResolver::class),
            $this->usage(),
            $this->check(),
            $this->overrides($during),
            $this->cleanup($lock, $logger),
            $lock,
            $events ?? $this->container->get(EventService::class),
            $logger,
            $this->seconds,
            $step,
        );
    }

    public function cleanup(ThemeChangeLock $lock, ?LoggerInterface $logger = null): ThemeCleanup
    {
        $has = $this->container->has(...);
        return new ThemeCleanup(
            $this->themesDir,
            dirname($this->themesDir) . '/storage/cache/twig',
            $this->container->get(ThemeIncoming::class),
            $lock,
            $logger,
            new OverrideSwitch(
                $this->container->get(Connection::class),
                $this->usage(),
                $has(TenantContextRunner::class) ? $this->container->get(TenantContextRunner::class) : null,
                $has(WriteBarrier::class) ? $this->container->get(WriteBarrier::class) : null,
            ),
            $this->usage()->renderTheme,
        );
    }

    /** @param ?callable(string): void $step */
    public function writer(?callable $step = null, ?ThemeArchiveReader $reader = null): ThemeArchiveWriter
    {
        $reader ??= $this->container->get(ThemeArchiveReader::class);
        return new ThemeArchiveWriter($this->check(), $reader, $this->seconds, $step);
    }

    public function usage(): ThemeUsage
    {
        return new ThemeUsage(
            $this->container->get(Connection::class),
            $this->container->get(SystemFlags::class),
            $this->container->get(PreviewThemeValidator::class),
            $this->container->get(ThemeResolver::class),
            $this->renderTheme,
        );
    }

    private function check(): ThemeCheck
    {
        return new ThemeCheck(
            $this->container->get(ThemeLoadCheck::class),
            new TemplateLinter($this->container->get(RenderContextExtension::class)),
            $this->container->get(TemplateGraph::class),
            [],
            $this->default,
            parts: $this->container->get(ThemeCheck::class)->parts,
        );
    }

    /** @param ?\Closure(): mixed $during */
    private function overrides(?\Closure $during = null): OverrideCheck
    {
        $graph = function () use ($during): TemplateGraph {
            $during === null ?: $during();
            return $this->container->get(TemplateGraph::class);
        };
        $themes = $this->container->get(ThemeResolver::class);
        return new OverrideCheck(
            $this->usage(),
            $themes,
            $graph,
            [],
            $this->default,
            static fn (): string => '',
            linter: $this->container->get(TemplateLinter::class),
        );
    }
}
