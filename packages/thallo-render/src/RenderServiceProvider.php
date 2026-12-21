<?php

declare(strict_types=1);

namespace Thallo\Render;

use Thallo\Contracts\ThemeBlocks\BlockDefaults;
use Thallo\Contracts\Capability\AvailabilityFingerprint;
use Glueful\Extensions\DeclaresLoadOrder;
use Glueful\Bootstrap\ApplicationContext;
use Glueful\Cache\CacheStore;
use Glueful\Database\Connection;
use Glueful\Events\EventService;
use Glueful\Events\Scheduler\ScheduledJobFailed;
use Glueful\Events\Scheduler\ScheduledJobSucceeded;
use Glueful\Extensions\Contracts\Tenancy\CurrentTenantResolver;
use Glueful\Extensions\Contracts\Tenancy\TenantContextRequiredException;
use Glueful\Extensions\Contracts\Tenancy\TenantContextRunner;
use Glueful\Extensions\ServiceProvider;
use Thallo\Render\Templates\CustomCssUrl;
use Thallo\Render\Templates\DatabaseTemplateLoader;
use Thallo\Render\Templates\IconSet;
use Thallo\Render\Templates\IconInventory;
use Thallo\Render\Templates\RuntimeAssetMap;
use Thallo\Render\Templates\BlockTemplateTargetChecker;
use Thallo\Render\Templates\TemplateLinter;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Contracts\Capability\Capability;
use Thallo\Contracts\Capability\DeclaresCapabilities;
use Thallo\Contracts\Capability\CapabilityRegistry;
use Thallo\Contracts\Content\BlockEditableFieldResolver;
use Thallo\Contracts\Content\BlockTypeLabels;
use Thallo\Contracts\Content\FormSealer;
use Thallo\Contracts\Content\LiveContentLock;
use Thallo\Contracts\Content\RegionReader;
use Thallo\Contracts\Content\RichHtmlSanitizer;
use Thallo\Contracts\Delivery\MediaUrlResolver;
use Thallo\Contracts\Delivery\MediaVariantUrlResolver;
use Thallo\Contracts\Settings\SiteFaviconProvider;
use Thallo\Contracts\Settings\SiteLogoProvider;
use Thallo\Contracts\Settings\ThemeAppearanceChanged;
use Thallo\Contracts\Settings\ThemeChanged;
use Thallo\Contracts\Settings\ThemeSettingProvider;
use Thallo\Contracts\Delivery\EntryListReader;
use Thallo\Contracts\Delivery\EntryTargetResolver;
use Thallo\Contracts\Delivery\FacetCountsReader;
use Thallo\Contracts\Delivery\PreviewThemeValidator;
use Thallo\Contracts\Themes\ContentLossSearch;
use Thallo\Contracts\Themes\ContentLossTitles;
use Thallo\Contracts\Themes\ThemeActivationCheck;
use Thallo\Contracts\Themes\ThemeBlockLoss;
use Thallo\Contracts\Themes\ThemeChangeAuthority;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Contracts\Themes\ThemeVersionConfirmation;
use Thallo\Contracts\Themes\UndrawnBlocks;
use Thallo\Contracts\Navigation\MenuReader;
use Thallo\Contracts\Content\RegionUpdated;
use Thallo\Contracts\Navigation\MenuUpdated;
use Thallo\Render\Console\ClearRenderCacheCommand;
use Thallo\Render\Contribution\RenderContributionRegistry;
use Thallo\Tenancy\Cache\TenantCacheSegment;
use Thallo\Tenancy\System\SystemFlags;
use Thallo\Render\Console\ThemeBlocksCommand;
use Thallo\Render\Console\ThemeCheckCommand;
use Thallo\Contracts\ThemeBlocks\ThemeBlockRepairs;
use Thallo\Render\Console\ThemeCloneCommand;
use Thallo\Render\Console\ThemeDeleteCommand;
use Thallo\Render\Console\ThemeInstallCommand;
use Thallo\Render\Console\ThemeReplaceCommand;
use Thallo\Render\Console\ThemeRestoreCommand;
use Thallo\Contracts\Delivery\PreviewSessionVerifier;
use Thallo\Contracts\Delivery\SeoHeadResolver;
use Thallo\Contracts\Delivery\StorefrontLinkResolver;
use Thallo\Contracts\Delivery\StorefrontWishlistResolver;
use Thallo\Render\Http\Controllers\RenderController;
use Thallo\Render\Http\Controllers\RenderAdminController;
use Thallo\Render\Http\Controllers\StyleSchemaController;
use Thallo\Render\Http\Controllers\RuntimeAssetController;
use Thallo\Render\Http\Controllers\ThemePagePreviewController;
use Thallo\Render\Http\Controllers\ThemeScreenshotController;
use Thallo\Render\Http\Controllers\ThemesAdminController;
use Thallo\Render\Http\ThemeRefusals;
use Thallo\Render\Http\ThemeUploadRequest;
use Thallo\Contracts\ThemeBlocks\ThemeBlocksOfChoice;
use Thallo\Contracts\ThemeBlocks\ContentExport;
use Thallo\Render\Themes\BlocksOfChoice;
use Thallo\Contracts\ThemeBlocks\ThemePartsReader;
use Thallo\Contracts\ThemeBlocks\BlockRegistry;
use Thallo\Contracts\ThemeBlocks\ThemePartsStatus;
use Thallo\Render\Themes\Check\ThemePartsCheck;
use Thallo\Render\Themes\Parts\PartLimits;
use Thallo\Render\Themes\Parts\ThemePartsReaderFromFiles;
use Thallo\Render\Themes\Archive\ThemeArchiveReader;
use Thallo\Render\Themes\Archive\ThemeArchiveWriter;
use Thallo\Render\Themes\BlockTemplates;
use Thallo\Render\Themes\Check\TemplateDependencies;
use Thallo\Render\Themes\Check\TemplateGraph;
use Thallo\Render\Themes\Check\ThemeCheck;
use Thallo\Render\Themes\Check\ThemeLoadCheck;
use Thallo\Render\Themes\HiddenContent;
use Thallo\Render\Themes\JobBoundaryMonitor;
use Thallo\Render\Themes\OverrideCheck;
use Thallo\Render\Themes\OverrideSwitch;
use Thallo\Render\Themes\Store\ThemeCleanup;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\Store\WaitingVersions;
use Thallo\Render\Themes\TemplateBlockLoss;
use Thallo\Render\Themes\ThemeChanges;
use Thallo\Render\Themes\ThemeGoingLive;
use Thallo\Render\Themes\ThemeConfirmations;
use Thallo\Render\Themes\ThemeGallery;
use Thallo\Render\Themes\ThemeLock;
use Thallo\Render\Themes\ThemeManagement;
use Thallo\Render\Themes\ThemeReviews;
use Thallo\Render\Themes\ThemeUndrawnBlocks;
use Thallo\Render\Themes\ThemeBlockOffers;
use Thallo\Contracts\ThemeBlocks\ThemeBlockOffer;
use Thallo\Contracts\ThemeBlocks\ThemeInEffect;
use Thallo\Render\Themes\ThemeInEffectFromFiles;
use Thallo\Render\Themes\ThemeUploads;
use Thallo\Render\Themes\ThemeUsage;
use Thallo\Render\Http\Controllers\TemplatesAdminController;
use Thallo\Render\Templates\TemplateCatalog;
use Thallo\Render\Http\Middleware\PreviewSessionMiddleware;
use Thallo\Render\Http\Middleware\RenderPageCache;
use Thallo\Render\Listeners\PurgeRenderCacheOnMenuUpdate;
use Thallo\Render\Listeners\PurgeRenderCacheOnRegionUpdate;
use Thallo\Render\Listeners\PurgeRenderCacheOnTemplateUpdate;
use Thallo\Render\Listeners\PurgeRenderCacheOnAppearanceChange;
use Thallo\Render\Listeners\PurgeRenderCacheOnStyleClassChange;
use Thallo\Render\Listeners\PurgeRenderCacheOnThemeChange;
use Thallo\Render\Templates\TemplateUpdated;
use Psr\Container\ContainerInterface;
use Thallo\Contracts\Delivery\RenderedPageCachePurge;
use Thallo\Contracts\Preview\PreviewFragmentRenderer;
use Thallo\Render\Http\Middleware\RenderCachePurge;
use Thallo\Contracts\Style\BlockStyleRegistry;
use Thallo\Contracts\Style\BlockTemplateTargetCheck;
use Thallo\Contracts\Style\StyleArtifactCompiler;
use Thallo\Contracts\Tenancy\WriteBarrier;
use Thallo\Render\Fragments\FragmentRenderer;
use Thallo\Render\Fragments\FragmentVerification;
use Thallo\Render\Fragments\PreviewFragments;
use Thallo\Render\Style\CompiledStyleArtifacts;
use Thallo\Render\Style\ThemeStyleArtifactCompiler;
use Thallo\Render\Style\ThemeStylesheetArtifacts;

use function config;

final class RenderServiceProvider extends ServiceProvider implements DeclaresLoadOrder, DeclaresCapabilities
{
    public static function loadAfter(): array
    {
        return [];
    }

    /**
     * Post-extension tier (modules-not-extensions spec §5.2): app-integrated modules load
     * AFTER the extension universe, reproducing the pre-conversion order in which they lived
     * at the tail of config/extensions.php. Inter-module order comes from the
     * serviceproviders.php list (the orderer's stable tie-break).
     */
    public static function loadPriority(): int
    {
        return 100;
    }

    /** @return array<string, array<string, mixed>> */
    public static function services(): array
    {
        return [
            // Reserved-path + template-path contributor seam (storefront-rendering spec §5) —
            // bound SHARED and UNCONDITIONALLY (mirrors AdoptionContributorRegistry in
            // thallo-tenancy): ReservedPaths and ThemeLocator consult it regardless of whether
            // any pack has registered a contributor, so zero registrations stay a no-op.
            RenderContributionRegistry::class => [
                'class' => RenderContributionRegistry::class,
                'shared' => true,
                'autowire' => true,
            ],
            ThemeLocator::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeLocator'],
            ],
            // The framework's worker, with a monitor that tells the resolver when a job starts. The
            // monitor's own binding is another extension's to make (queue-ops), so it is wrapped here.
            \Glueful\Queue\QueueWorker::class => [
                'shared' => true,
                'factory' => [self::class, 'makeQueueWorker'],
            ],
            ActiveThemeSource::class => [
                'shared' => true,
                'factory' => [self::class, 'makeActiveThemeSource'],
            ],
            ThemeAppearanceSource::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeAppearanceSource'],
            ],
            PurgeRenderCacheOnThemeChange::class => [
                'shared' => true,
                'factory' => [self::class, 'makePurgeRenderCacheOnThemeChange'],
            ],
            PurgeRenderCacheOnStyleClassChange::class => [
                'shared' => true,
                'factory' => [self::class, 'makePurgeRenderCacheOnStyleClassChange'],
            ],
            PurgeRenderCacheOnAppearanceChange::class => [
                'shared' => true,
                'factory' => [self::class, 'makePurgeRenderCacheOnAppearanceChange'],
            ],
            RenderContextExtension::class => [
                'shared' => true,
                'factory' => [self::class, 'makeRenderContextExtension'],
            ],
            TwigFactory::class => [
                'shared' => true,
                'factory' => [self::class, 'makeTwigFactory'],
            ],
            // Commerce-Slice-2 Fix B: the route-less entry-blocks render seam.
            EntryBlocksRenderer::class => [
                'shared' => true,
                'factory' => [self::class, 'makeEntryBlocksRenderer'],
            ],
            ReservedPaths::class => [
                'shared' => true,
                'factory' => [self::class, 'makeReservedPaths'],
            ],
            RenderController::class => [
                'shared' => true,
                'factory' => [self::class, 'makeRenderController'],
            ],
            // Layered delivery (visual builder spec §2.2–2.4): theme artifacts per theme.
            ThemeStylesheetArtifacts::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeStylesheetArtifacts'],
            ],
            CompiledStyleArtifacts::class => [
                'shared' => true,
                'factory' => [self::class, 'makeCompiledStyleArtifacts'],
            ],
            // The font library as one request sees it, and each workspace's fonts stylesheets
            // (block typeface spec §3.4).
            \Thallo\Render\Style\RequestPalette::class => [
                'factory' => [self::class, 'makeRequestPalette'],
                'shared' => true,
            ],
            \Thallo\Render\Style\RequestFontSnapshot::class => [
                'shared' => true,
                'factory' => [self::class, 'makeRequestFontSnapshot'],
            ],
            \Thallo\Render\Style\FontsArtifacts::class => [
                'shared' => true,
                'factory' => [self::class, 'makeFontsArtifacts'],
            ],
            // Each workspace's brand colour utilities (custom palette spec §3.4).
            \Thallo\Render\Style\ColorsArtifacts::class => [
                'shared' => true,
                'factory' => [self::class, 'makeColorsArtifacts'],
            ],
            // Asked by whoever saves a block type's style declaration: does its template honour it?
            BlockTemplateTargetCheck::class => [
                'shared' => true,
                'factory' => [self::class, 'makeBlockTemplateTargetCheck'],
            ],
            // The same checker: does a block render with the template this release ships?
            \Thallo\Contracts\Style\ShippedTemplateCheck::class => [
                'shared' => true,
                'factory' => [self::class, 'makeShippedTemplateCheck'],
            ],
            // The compile seam provision and a theme switch go through (spec §2.4).
            StyleArtifactCompiler::class => [
                'shared' => true,
                'factory' => [self::class, 'makeStyleArtifactCompiler'],
            ],
            // The canvas fragment path (visual builder spec §3.5), behind render.fragments.enabled.
            FragmentRenderer::class => [
                'class' => FragmentRenderer::class,
                'shared' => true,
                'autowire' => true,
            ],
            FragmentVerification::class => [
                'shared' => true,
                'factory' => [self::class, 'makeFragmentVerification'],
            ],
            PreviewFragmentRenderer::class => [
                'shared' => true,
                'factory' => [self::class, 'makePreviewFragments'],
            ],
            // Theme runtime delivery (theme-runtime spec §2.3): the map is path-derived
            // from the pack's own runtime/ dir; the controller autowires against it.
            RuntimeAssetMap::class => [
                'shared' => true,
                'factory' => [self::class, 'makeRuntimeAssetMap'],
            ],
            RuntimeAssetController::class => [
                'class' => RuntimeAssetController::class,
                'shared' => true,
                'autowire' => true,
            ],
            ThemeResolver::class => [
                'class' => ThemeResolver::class,
                'shared' => true,
                'factory' => [self::class, 'makeThemeResolver'],
            ],
            ThemeVersionConfirmation::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeVersionConfirmation'],
            ],
            WaitingVersions::class => [
                'class' => WaitingVersions::class,
                'shared' => true,
                'factory' => [self::class, 'makeWaitingVersions'],
            ],
            ThemeChangeLock::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeLock'],
            ],
            ThemeUsage::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeUsage'],
            ],
            ThemeActivationCheck::class => [
                'shared' => true,
                'factory' => [self::class, 'makeOverrideCheck'],
            ],
            BlockTemplates::class => [
                'shared' => true,
                'factory' => [self::class, 'makeBlockTemplates'],
            ],
            TemplateBlockLoss::class => [
                'shared' => true,
                'factory' => [self::class, 'makeBlockLoss'],
            ],
            ThemeBlockLoss::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeBlockLoss'],
            ],
            UndrawnBlocks::class => [
                'shared' => true,
                'factory' => [self::class, 'makeUndrawnBlocks'],
            ],
            ThemeBlockOffer::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeBlockOffer'],
            ],
            ThemeInEffect::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeInEffect'],
            ],
            PartLimits::class => [
                'shared' => true,
                'factory' => [self::class, 'makePartLimits'],
            ],
            ThemeBlocksOfChoice::class => [
                'class' => BlocksOfChoice::class,
                'shared' => true,
                'autowire' => true,
            ],
            ThemePartsReader::class => [
                'class' => ThemePartsReaderFromFiles::class,
                'shared' => true,
                'autowire' => true,
            ],
            ThemeArchiveReader::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeArchiveReader'],
            ],
            ThemeArchiveWriter::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeArchiveWriter'],
            ],
            ThemeIncoming::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeIncoming'],
            ],
            ThemeUploads::class => [
                'class' => ThemeUploads::class,
                'shared' => true,
                'autowire' => true,
            ],
            ThemeGoingLive::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeGoingLive'],
            ],
            ThemeReviews::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeReviews'],
            ],
            ThemeChanges::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeChanges'],
            ],
            ThemeCleanup::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeCleanup'],
            ],
            TemplateGraph::class => [
                'shared' => true,
                'factory' => [self::class, 'makeTemplateGraph'],
            ],
            ThemeGallery::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeGallery'],
            ],
            ThemeScreenshotController::class => [
                'class' => ThemeScreenshotController::class,
                'shared' => true,
                'autowire' => true,
            ],
            ThemePagePreviewController::class => [
                'class' => ThemePagePreviewController::class,
                'shared' => true,
                'autowire' => true,
            ],
            RenderPageCache::class => [
                'shared' => true,
                'factory' => [self::class, 'makeRenderPageCache'],
            ],
            RenderErrorCache::class => [
                'shared' => true,
                'factory' => [self::class, 'makeRenderErrorCache'],
            ],
            PurgeRenderCacheOnMenuUpdate::class => [
                'shared' => true,
                'factory' => [self::class, 'makePurgeRenderCacheOnMenuUpdate'],
            ],
            PurgeRenderCacheOnRegionUpdate::class => [
                'shared' => true,
                'factory' => [self::class, 'makePurgeRenderCacheOnRegionUpdate'],
            ],
            IconInventory::class => [
                'shared' => true,
                'factory' => [self::class, 'makeIconInventory'],
            ],
            ThemeManagement::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeManagement'],
            ],
            ThemeConfirmations::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeConfirmations'],
            ],
            ThemesAdminController::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemesAdminController'],
            ],
            ThemeInstallCommand::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeInstallCommand'],
            ],
            ThemeReplaceCommand::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeReplaceCommand'],
            ],
            ThemeRestoreCommand::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeRestoreCommand'],
            ],
            ThemeDeleteCommand::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeDeleteCommand'],
            ],
            ThemeCloneCommand::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeCloneCommand'],
            ],
            ThemeLoadCheck::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeLoadCheck'],
            ],
            ThemeCheck::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeCheck'],
            ],
            ThemePartsStatus::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemePartsStatus'],
            ],
            ThemeCheckCommand::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeCheckCommand'],
            ],
            ThemeBlocksCommand::class => [
                'shared' => true,
                'factory' => [self::class, 'makeThemeBlocksCommand'],
            ],
            ClearRenderCacheCommand::class => [
                'shared' => true,
                'factory' => [self::class, 'makeClearRenderCacheCommand'],
            ],
            // The one purge path for rendered pages: tags, or the whole namespace on a driver
            // without tag invalidation. Bound to the contract so core's entry listener and the
            // packs purge through it.
            RenderCachePurge::class => [
                'class' => RenderCachePurge::class,
                'shared' => true,
                'autowire' => true,
            ],
            RenderedPageCachePurge::class => [
                'shared' => true,
                'factory' => [self::class, 'makeRenderedPageCachePurge'],
            ],
            PreviewThemeValidator::class => [
                'shared' => true,
                'factory' => [self::class, 'makeRenderThemeValidator'],
            ],
            \Thallo\Render\Http\Middleware\SiteSecurityHeaders::class => [
                'class' => \Thallo\Render\Http\Middleware\SiteSecurityHeaders::class,
                'shared' => true,
            ],
            PreviewSessionMiddleware::class => [
                'shared' => true,
                'factory' => [self::class, 'makePreviewSessionMiddleware'],
            ],
            TemplateRepository::class => [
                'shared' => true,
                'factory' => [self::class, 'makeTemplateRepository'],
            ],
            TemplateLinter::class => [
                'shared' => true,
                'factory' => [self::class, 'makeTemplateLinter'],
            ],
            PurgeRenderCacheOnTemplateUpdate::class => [
                'shared' => true,
                'factory' => [self::class, 'makePurgeRenderCacheOnTemplateUpdate'],
            ],
            TemplateCatalog::class => [
                'shared' => true,
                'factory' => [self::class, 'makeTemplateCatalog'],
            ],
            TemplatesAdminController::class => [
                'shared' => true,
                'factory' => [self::class, 'makeTemplatesAdminController'],
            ],
            StyleSchemaController::class => [
                'shared' => true,
                'factory' => [self::class, 'makeStyleSchemaController'],
            ],
            RenderAdminController::class => [
                'shared' => true,
                'factory' => [self::class, 'makeRenderAdminController'],
            ],
        ];
    }

    public static function makeTemplateCatalog(ContainerInterface $container): TemplateCatalog
    {
        $context = $container->get(ApplicationContext::class);
        return new TemplateCatalog(
            $container->get(TemplateRepository::class),
            $context->getBasePath() . '/themes',
            dirname(__DIR__) . '/themes',
            // The SAME frozen snapshot ThemeLocator consumes (spec §1) — catalog and
            // runtime can never disagree about what is contributed.
            $container->get(RenderContributionRegistry::class)->frozenTemplateContributions(),
            $container->get(ThemeResolver::class),
        );
    }

    public static function makeStyleSchemaController(ContainerInterface $container): StyleSchemaController
    {
        return new StyleSchemaController(
            $container->get(ThemeLocator::class),
            $container->get(\Thallo\Render\Style\RequestPalette::class),
            $container->get(ThemeAppearanceSource::class),
            $container->has(\Thallo\Contracts\Style\PaletteStatusReader::class)
                ? $container->get(\Thallo\Contracts\Style\PaletteStatusReader::class)
                : null,
            $container->has(\Thallo\Contracts\Style\PaletteHistoryReader::class)
                ? $container->get(\Thallo\Contracts\Style\PaletteHistoryReader::class)
                : null,
            (bool) config($container->get(ApplicationContext::class), 'theme.color_mode.enabled', true),
            $container->has(\Thallo\Contracts\Authorization\PermissionRequirementAuthority::class)
                ? $container->get(\Thallo\Contracts\Authorization\PermissionRequirementAuthority::class)
                : null,
        );
    }

    public static function makeRenderAdminController(ContainerInterface $container): RenderAdminController
    {
        return new RenderAdminController(
            $container->get(ThemeAppearanceSource::class),
            $container->get(\Thallo\Render\Style\RequestFontSnapshot::class),
        );
    }

    public static function makeTemplatesAdminController(ContainerInterface $container): TemplatesAdminController
    {
        return new TemplatesAdminController(
            $container->get(TemplateRepository::class),
            $container->get(TemplateLinter::class),
            $container->get(TemplateCatalog::class),
            $container->get(PreviewThemeValidator::class),
            $container->get(ThemeLocator::class),
            $container->get(EventService::class),
            $container->get(ApplicationContext::class),
            $container->get(ThemeGallery::class),
            $container->get(ThemeManagement::class),
            $container->get(ThemeChangeLock::class),
            $container->has(\Thallo\Contracts\Authorization\PermissionRequirementAuthority::class)
                ? $container->get(\Thallo\Contracts\Authorization\PermissionRequirementAuthority::class)
                : null,
            $container->has(ThemeChangeAuthority::class) ? $container->get(ThemeChangeAuthority::class) : null,
            $container->get(ThemeBlocksOfChoice::class),
        );
    }

    public static function makeThemesAdminController(ContainerInterface $container): ThemesAdminController
    {
        $logger = $container->get(\Psr\Log\LoggerInterface::class);
        return new ThemesAdminController(
            $container->get(ThemeChangeAuthority::class),
            new ThemeUploadRequest($container->get(ThemeManagement::class), $logger),
            $container->get(ThemeUploads::class),
            $container->get(ThemeReviews::class),
            $container->get(ThemeChanges::class),
            $container->get(ThemeConfirmations::class),
            new ThemeRefusals(
                $container->get(ThemeReviews::class),
                $container->get(ApplicationContext::class)->getBasePath() . '/themes',
                $logger,
                $container->has(ContentLossTitles::class) ? $container->get(ContentLossTitles::class) : null,
            ),
            $container->get(ThemeGallery::class),
            $container->get(ThemeResolver::class),
            $container->get(ThemeUsage::class),
            $container->get(ThemeArchiveWriter::class),
            self::workspace($container, 'theme download'),
            $logger,
            $container->has(ContentExport::class) ? $container->get(ContentExport::class) : null,
            $container->get(BlockTemplates::class),
            static fn (): string => (string) config($container->get(ApplicationContext::class), 'app.key', ''),
        );
    }

    public static function makeThemeManagement(ContainerInterface $container): ThemeManagement
    {
        $context = $container->get(ApplicationContext::class);
        return new ThemeManagement(
            $context->getBasePath() . '/themes',
            (int) config($context, 'render.themes.max_zip_bytes', 20971520),
        );
    }

    public static function makeThemeConfirmations(ContainerInterface $container): ThemeConfirmations
    {
        return new ThemeConfirmations($container->get(ThemeResolver::class), self::cacheIfThereIsOne($container));
    }

    public static function makePurgeRenderCacheOnTemplateUpdate(
        ContainerInterface $container,
    ): PurgeRenderCacheOnTemplateUpdate {
        return new PurgeRenderCacheOnTemplateUpdate($container);
    }

    public static function makeTemplateRepository(ContainerInterface $container): TemplateRepository
    {
        return new TemplateRepository($container->get(Connection::class));
    }

    public static function makeTemplateLinter(ContainerInterface $container): TemplateLinter
    {
        return new TemplateLinter(
            $container->get(RenderContextExtension::class),
            $container->has(BlockStyleRegistry::class) ? $container->get(BlockStyleRegistry::class) : null,
        );
    }

    public static function makePreviewSessionMiddleware(
        ContainerInterface $container,
    ): PreviewSessionMiddleware {
        return new PreviewSessionMiddleware($container->get(PreviewSessionVerifier::class));
    }

    public static function makeRenderThemeValidator(ContainerInterface $container): RenderThemeValidator
    {
        $context = $container->get(ApplicationContext::class);
        return new RenderThemeValidator(
            $context->getBasePath() . '/themes',
            $container->get(ThemeLoadCheck::class),
            (bool) config($context, 'render.cache_enabled', true),
            $container->get(ThemeResolver::class),
        );
    }

    /**
     * ActiveThemeSource asks the validator, which asks this: it may ask the container for nothing
     * that needs the active theme.
     */
    public static function makeThemeLoadCheck(ContainerInterface $container): ThemeLoadCheck
    {
        return new ThemeLoadCheck(self::cacheIfThereIsOne($container));
    }

    /** For what goes on without one: an unreachable Redis, say, must not stop it. */
    private static function cacheIfThereIsOne(ContainerInterface $container): ?CacheStore
    {
        try {
            return $container->has(CacheStore::class) ? $container->get(CacheStore::class) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function makeThemePartsStatus(ContainerInterface $container): ThemePartsStatus
    {
        return $container->get(ThemeCheck::class);
    }

    public static function makeThemeCheck(ContainerInterface $container): ThemeCheck
    {
        return new ThemeCheck(
            $container->get(ThemeLoadCheck::class),
            new TemplateLinter(
                self::functionNames($container),
                $container->has(BlockStyleRegistry::class) ? $container->get(BlockStyleRegistry::class) : null,
            ),
            $container->get(TemplateGraph::class),
            $container->get(RenderContributionRegistry::class)->frozenTemplatePaths(),
            dirname(__DIR__) . '/themes/default',
            (bool) config($container->get(ApplicationContext::class), 'render.cache_enabled', true),
            $container->get(RenderContributionRegistry::class)->switchedOffTemplatePaths(),
            new ThemePartsCheck(
                $container->get(ThemePartsReader::class),
                $container->get(BlockRegistry::class),
                $container->has(CapabilityRegistry::class) ? $container->get(CapabilityRegistry::class) : null,
                (array) config($container->get(ApplicationContext::class), 'filesystem.uploader.allowed_mime_types'),
                $container->get(PartLimits::class),
            ),
            self::cacheIfThereIsOne($container),
        );
    }

    public static function makeTemplateGraph(ContainerInterface $container): TemplateGraph
    {
        return new TemplateGraph(new TemplateDependencies(self::functionNames($container)));
    }

    /**
     * For checking templates, where only its function names matter. Over the default theme, because the
     * active one may be the broken theme somebody is checking.
     */
    private static function functionNames(ContainerInterface $container): RenderContextExtension
    {
        $contributed = $container->get(RenderContributionRegistry::class)->frozenTemplatePaths();
        return self::makeRenderContextExtension(
            $container,
            new ThemeLocator('default', dirname(__DIR__) . '/themes', null, $contributed),
        );
    }

    public static function makeOverrideCheck(ContainerInterface $container): OverrideCheck
    {
        $context = $container->get(ApplicationContext::class);
        return new OverrideCheck(
            $container->get(ThemeUsage::class),
            $container->get(ThemeResolver::class),
            static fn (): TemplateGraph => $container->get(TemplateGraph::class),
            $container->get(RenderContributionRegistry::class)->frozenTemplatePaths(),
            dirname(__DIR__) . '/themes/default',
            self::workspace($container, 'theme activation'),
            (bool) config($context, 'render.db_templates', true),
            $container->get(RenderContributionRegistry::class)->switchedOffTemplatePaths(),
            new TemplateLinter(self::functionNames($container)),
        );
    }

    public static function makeBlockTemplates(ContainerInterface $container): BlockTemplates
    {
        return new BlockTemplates(
            $container->get(RenderContributionRegistry::class)->frozenTemplatePaths(),
            dirname(__DIR__) . '/themes/default',
            static fn (): TemplateLinter => new TemplateLinter(self::functionNames($container)),
            (bool) config($container->get(ApplicationContext::class), 'render.db_templates', true),
        );
    }

    public static function makeBlockLoss(ContainerInterface $container): TemplateBlockLoss
    {
        return new TemplateBlockLoss(
            $container->get(ThemeUsage::class),
            $container->get(ThemeResolver::class),
            $container->get(BlockTemplates::class),
            self::workspace($container, 'theme activation'),
            $container->get(ThemePartsReader::class),
        );
    }

    /** What core asks is the same object that the changes to a theme ask. */
    public static function makeThemeBlockLoss(ContainerInterface $container): ThemeBlockLoss
    {
        return $container->get(TemplateBlockLoss::class);
    }

    public static function makeUndrawnBlocks(ContainerInterface $container): UndrawnBlocks
    {
        return new ThemeUndrawnBlocks(
            $container->get(ThemeUsage::class),
            $container->get(ThemeResolver::class),
            $container->get(BlockTemplates::class),
        );
    }

    public static function makeThemeBlockOffer(ContainerInterface $container): ThemeBlockOffer
    {
        return new ThemeBlockOffers(
            self::makeUndrawnBlocks($container),
            $container->get(ThemeResolver::class),
            self::workspace($container, 'the block types it offers'),
        );
    }

    public static function makeThemeInEffect(ContainerInterface $container): ThemeInEffect
    {
        return new ThemeInEffectFromFiles(
            $container->get(ThemeUsage::class),
            $container->get(ThemeResolver::class),
            $container->get(ThemePartsReader::class),
            self::workspace($container, 'the starter pages of its theme'),
        );
    }

    /**
     * The workspace that asks, by its uuid; '' on a single site.
     *
     * @return \Closure(): string
     */
    private static function workspace(ContainerInterface $container, string $for): \Closure
    {
        return static function () use ($container, $for): string {
            if (!$container->get(SystemFlags::class)->tenancyEnabled()) {
                return '';
            }
            $uuid = $container->has(CurrentTenantResolver::class)
                ? $container->get(CurrentTenantResolver::class)->tenantUuid($container->get(ApplicationContext::class))
                : '';
            return $uuid !== '' ? $uuid : throw new TenantContextRequiredException($for);
        };
    }

    public static function makePartLimits(ContainerInterface $container): PartLimits
    {
        return new PartLimits((array) config($container->get(ApplicationContext::class), 'render.themes', []));
    }

    public static function makeThemeArchiveReader(ContainerInterface $container): ThemeArchiveReader
    {
        $context = $container->get(ApplicationContext::class);
        return new ThemeArchiveReader(
            (int) config($context, 'render.themes.max_zip_bytes', 20971520),
            (int) config($context, 'render.themes.max_unpacked_bytes', 52428800),
            (int) config($context, 'render.themes.max_files', 2000),
            $container->get(PartLimits::class),
        );
    }

    public static function makeThemeArchiveWriter(ContainerInterface $container): ThemeArchiveWriter
    {
        return new ThemeArchiveWriter(
            $container->get(ThemeCheck::class),
            $container->get(ThemeArchiveReader::class),
        );
    }

    public static function makeThemeIncoming(ContainerInterface $container): ThemeIncoming
    {
        return new ThemeIncoming(
            $container->get(ApplicationContext::class)->getBasePath() . '/themes',
            $container->get(\Psr\Log\LoggerInterface::class),
        );
    }

    public static function makeThemeGoingLive(ContainerInterface $container): ThemeGoingLive
    {
        return new ThemeGoingLive(
            $container->get(ThemePartsReader::class),
            $container->get(BlockRegistry::class),
            $container->get(LiveContentLock::class),
            $container->get(ThemeChangeLock::class),
            $container->get(WaitingVersions::class),
            $container->has(TenantContextRunner::class) ? $container->get(TenantContextRunner::class) : null,
        );
    }

    public static function makeThemeReviews(ContainerInterface $container): ThemeReviews
    {
        return new ThemeReviews(
            $container->get(ApplicationContext::class)->getBasePath() . '/themes',
            $container->get(ThemeIncoming::class),
            $container->get(ThemeUploads::class),
            $container->get(ThemeResolver::class),
            $container->get(ThemeUsage::class),
            $container->get(ThemeCheck::class),
            self::makeOverrideCheck($container),
            hidden: self::makeHiddenContent($container),
            goingLive: $container->get(ThemeGoingLive::class),
        );
    }

    /** Null without a core that can look through the content. */
    private static function makeHiddenContent(ContainerInterface $container): ?HiddenContent
    {
        foreach ([ContentLossSearch::class, ContentLossTitles::class, LiveContentLock::class] as $needed) {
            if (!$container->has($needed)) {
                return null;
            }
        }
        return new HiddenContent(
            $container->get(TemplateBlockLoss::class),
            $container->get(ContentLossSearch::class),
            $container->get(ContentLossTitles::class),
            $container->get(LiveContentLock::class),
            $container->get(\Psr\Log\LoggerInterface::class),
        );
    }

    public static function makeThemeChanges(ContainerInterface $container): ThemeChanges
    {
        return new ThemeChanges(
            $container->get(ApplicationContext::class)->getBasePath() . '/themes',
            $container->get(ThemeIncoming::class),
            $container->get(ThemeUploads::class),
            $container->get(ThemeReviews::class),
            $container->get(ThemeResolver::class),
            $container->get(ThemeUsage::class),
            $container->get(ThemeCheck::class),
            self::makeOverrideCheck($container),
            $container->get(ThemeCleanup::class),
            $container->get(ThemeChangeLock::class),
            $container->get(EventService::class),
            $container->get(\Psr\Log\LoggerInterface::class),
            confirmations: $container->get(ThemeConfirmations::class),
        );
    }

    public static function makeThemeCleanup(ContainerInterface $container): ThemeCleanup
    {
        $base = $container->get(ApplicationContext::class)->getBasePath();
        return new ThemeCleanup(
            $base . '/themes',
            $base . '/storage/cache/twig',
            $container->get(ThemeIncoming::class),
            $container->get(ThemeChangeLock::class),
            $container->get(\Psr\Log\LoggerInterface::class),
            new OverrideSwitch(
                $container->get(Connection::class),
                $container->get(ThemeUsage::class),
                $container->has(TenantContextRunner::class) ? $container->get(TenantContextRunner::class) : null,
                $container->has(WriteBarrier::class) ? $container->get(WriteBarrier::class) : null,
            ),
            $container->get(ThemeUsage::class)->renderTheme,
        );
    }

    public static function makeThemeBlocksCommand(ContainerInterface $container): ThemeBlocksCommand
    {
        return new ThemeBlocksCommand($container->get(ThemeBlockRepairs::class));
    }

    public static function makeThemeCheckCommand(ContainerInterface $container): ThemeCheckCommand
    {
        return new ThemeCheckCommand(
            // Built when the command runs: the console builds every command it lists.
            static fn (): ThemeCheck => $container->get(ThemeCheck::class),
            $container->get(ApplicationContext::class)->getBasePath() . '/themes',
            dirname(__DIR__) . '/themes',
            $container->get(ThemeResolver::class),
            static fn (): ThemeArchiveReader => $container->get(ThemeArchiveReader::class),
        );
    }

    /** The one every theme service asks, so that a request has one answer. */
    public static function makeThemeResolver(ContainerInterface $container): ThemeResolver
    {
        return new ThemeResolver(
            $container->get(ApplicationContext::class)->getBasePath() . '/themes',
            dirname(__DIR__) . '/themes',
            static fn (string $id): ?bool => $container->get(WaitingVersions::class)->isConfirmed($id),
        );
    }

    public static function makeThemeVersionConfirmation(ContainerInterface $container): ThemeVersionConfirmation
    {
        return $container->get(WaitingVersions::class);
    }

    public static function makeWaitingVersions(ContainerInterface $container): WaitingVersions
    {
        return new WaitingVersions(
            $container->get(ApplicationContext::class)->getBasePath() . '/themes',
            $container->get(Connection::class),
            $container->get(ThemeChangeLock::class),
        );
    }

    public static function makeThemeLock(ContainerInterface $container): ThemeLock
    {
        return new ThemeLock(
            $container->get(Connection::class),
            $container->get(ThemeResolver::class),
            $container->get(\Psr\Log\LoggerInterface::class),
            settle: static fn (): array => $container->get(WaitingVersions::class)->settle(),
        );
    }

    public static function makeThemeUsage(ContainerInterface $container): ThemeUsage
    {
        return new ThemeUsage(
            $container->get(Connection::class),
            $container->get(SystemFlags::class),
            $container->get(PreviewThemeValidator::class),
            $container->get(ThemeResolver::class),
            (string) config($container->get(ApplicationContext::class), 'render.theme', 'default'),
            $container->has(TenantContextRunner::class) ? $container->get(TenantContextRunner::class) : null,
        );
    }

    public static function makeThemeGallery(ContainerInterface $container): ThemeGallery
    {
        return new ThemeGallery(
            $container->get(ApplicationContext::class)->getBasePath() . '/themes',
            dirname(__DIR__) . '/themes',
            $container->get(PreviewThemeValidator::class),
            $container->get(ThemeResolver::class),
            $container->get(ThemePartsStatus::class),
            $container->get(ThemePartsReader::class),
            $container->has(ThemeBlockRepairs::class)
                ? static fn (): ThemeBlockRepairs => $container->get(ThemeBlockRepairs::class)
                : null,
        );
    }

    public static function makeThemeCloneCommand(ContainerInterface $container): ThemeCloneCommand
    {
        return new ThemeCloneCommand(
            static fn (): ThemeReviews => $container->get(ThemeReviews::class),
            static fn (): ThemeChanges => $container->get(ThemeChanges::class),
            $container->get(ApplicationContext::class)->getBasePath() . '/themes',
        );
    }

    public static function makeThemeInstallCommand(ContainerInterface $container): ThemeInstallCommand
    {
        return new ThemeInstallCommand(
            static fn (): ThemeUploads => $container->get(ThemeUploads::class),
            static fn (): ThemeReviews => $container->get(ThemeReviews::class),
            static fn (): ThemeChanges => $container->get(ThemeChanges::class),
            $container->get(ApplicationContext::class)->getBasePath() . '/themes',
        );
    }

    public static function makeThemeReplaceCommand(ContainerInterface $container): ThemeReplaceCommand
    {
        return new ThemeReplaceCommand(
            static fn (): ThemeUploads => $container->get(ThemeUploads::class),
            static fn (): ThemeReviews => $container->get(ThemeReviews::class),
            static fn (): ThemeChanges => $container->get(ThemeChanges::class),
            $container->get(ApplicationContext::class)->getBasePath() . '/themes',
        );
    }

    public static function makeThemeRestoreCommand(ContainerInterface $container): ThemeRestoreCommand
    {
        return new ThemeRestoreCommand(
            static fn (): ThemeReviews => $container->get(ThemeReviews::class),
            static fn (): ThemeChanges => $container->get(ThemeChanges::class),
            $container->get(ApplicationContext::class)->getBasePath() . '/themes',
        );
    }

    public static function makeThemeDeleteCommand(ContainerInterface $container): ThemeDeleteCommand
    {
        return new ThemeDeleteCommand(
            static fn (): ThemeReviews => $container->get(ThemeReviews::class),
            static fn (): ThemeChanges => $container->get(ThemeChanges::class),
            $container->get(ApplicationContext::class)->getBasePath() . '/themes',
        );
    }

    public static function makeClearRenderCacheCommand(
        ContainerInterface $container,
    ): ClearRenderCacheCommand {
        return new ClearRenderCacheCommand($container->get(RenderCachePurge::class));
    }

    public static function makePurgeRenderCacheOnMenuUpdate(
        ContainerInterface $container,
    ): PurgeRenderCacheOnMenuUpdate {
        return new PurgeRenderCacheOnMenuUpdate($container);
    }

    public static function makePurgeRenderCacheOnRegionUpdate(
        ContainerInterface $container,
    ): PurgeRenderCacheOnRegionUpdate {
        return new PurgeRenderCacheOnRegionUpdate($container);
    }

    public static function makeIconInventory(ContainerInterface $container): IconInventory
    {
        return new IconInventory(dirname(__DIR__) . '/resources/icons');
    }

    public static function makeRuntimeAssetMap(ContainerInterface $container): RuntimeAssetMap
    {
        return new RuntimeAssetMap(dirname(__DIR__) . '/runtime');
    }

    public static function makeRenderErrorCache(ContainerInterface $container): RenderErrorCache
    {
        $context = $container->get(ApplicationContext::class);
        $appearance = $container->get(ThemeAppearanceSource::class);
        // Which features are on is part of a cached page's identity (search block spec §3.6).
        $availability = $container->has(AvailabilityFingerprint::class)
            ? $container->get(AvailabilityFingerprint::class)
            : null;
        return new RenderErrorCache(
            $container->get(CacheStore::class),
            // Not before it is asked for: a cache is built before the request's workspace is known, and
            // loading the theme then would remember another workspace's settings.
            static fn (): string => $container->get(ThemeLocator::class)->activePaths()['name'],
            static fn (): string => $appearance->fingerprint()
                . ($availability !== null ? '-a' . $availability->current() : ''),
            (bool) config($context, 'render.cache_enabled', true),
            (int) config($context, 'render.cache_ttl', 3600),
            $container->get(TenantCacheSegment::class),
            $context,
            // The cold render's hints (a Product grid in the chrome), taken once it has run.
            static fn (): \Thallo\Render\Cache\RenderCacheHints => $container
                ->get(RenderContextExtension::class)->drainCacheHints(),
        );
    }

    public static function makeRenderPageCache(ContainerInterface $container): RenderPageCache
    {
        $context = $container->get(ApplicationContext::class);
        $appearance = $container->get(ThemeAppearanceSource::class);
        // Which features are on is part of a cached page's identity (search block spec §3.6).
        $availability = $container->has(AvailabilityFingerprint::class)
            ? $container->get(AvailabilityFingerprint::class)
            : null;
        return new RenderPageCache(
            // The SAME binding InvalidateCacheTagsListener invalidates (spec §3 pin) —
            // this identity is what makes zero-new-purge-code true.
            $container->get(CacheStore::class),
            // Not before it is asked for: a cache is built before the request's workspace is known, and
            // loading the theme then would remember another workspace's settings.
            static fn (): string => $container->get(ThemeLocator::class)->activePaths()['name'],
            static fn (): string => $appearance->fingerprint()
                . ($availability !== null ? '-a' . $availability->current() : ''),
            (bool) config($context, 'render.cache_enabled', true),
            (int) config($context, 'render.cache_ttl', 3600),
            $container->get(TenantCacheSegment::class),
            $context,
            $container->has(BlockDefaults::class) ? $container->get(BlockDefaults::class) : null,
        );
    }

    public static function makeRenderController(ContainerInterface $container): RenderController
    {
        $context = $container->get(ApplicationContext::class);
        $dbTemplates = (bool) config($context, 'render.db_templates', true);
        return new RenderController(
            $context,
            $container->get(\Thallo\Contracts\Delivery\PublicRouteResolver::class),
            $container->get(TwigFactory::class),
            $container->get(RenderContextExtension::class),
            $container->get(ReservedPaths::class),
            $container->get(RenderErrorCache::class),
            $container->get(\Psr\Log\LoggerInterface::class),
            $container->has(FacetCountsReader::class)
                ? $container->get(FacetCountsReader::class)
                : null,
            $container->has(PreviewSessionVerifier::class)
                ? $container->get(PreviewSessionVerifier::class)
                : null,
            $dbTemplates ? $container->get(TemplateRepository::class) : null,
            $dbTemplates ? $container->get(TemplateLinter::class) : null,
            $container->get(ThemeLocator::class),
            $container->has(\Thallo\Contracts\Delivery\HomepageEntryProvider::class)
                ? $container->get(\Thallo\Contracts\Delivery\HomepageEntryProvider::class)
                : null,
            $container->has(EntryTargetResolver::class)
                ? $container->get(EntryTargetResolver::class)
                : null,
            $container->has(\Thallo\Contracts\Settings\AdminUrlProvider::class)
                ? $container->get(\Thallo\Contracts\Settings\AdminUrlProvider::class)
                : null,
            $container->get(TenantCacheSegment::class),
            // Fix C (Commerce-Slice-2 review): themedEnv() must build the preview-session
            // ThemeLocator with the SAME frozen contributed template dirs makeThemeLocator()
            // above uses — otherwise a pack-contributed template vanishes from a
            // non-default-theme preview.
            $container->get(RenderContributionRegistry::class),
            $container->has(SeoHeadResolver::class)
                ? $container->get(SeoHeadResolver::class)
                : null,
            $container->get(ThemeStylesheetArtifacts::class),
            $container->get(CompiledStyleArtifacts::class),
            $container->has(\Thallo\Contracts\Schema\ContentTypeReader::class)
                ? $container->get(\Thallo\Contracts\Schema\ContentTypeReader::class)
                : null,
            $container->has(\Thallo\Contracts\Delivery\RegionStageSnapshots::class)
                ? $container->get(\Thallo\Contracts\Delivery\RegionStageSnapshots::class)
                : null,
            $container->has(\Thallo\Contracts\Layouts\LayoutReader::class)
                ? $container->get(\Thallo\Contracts\Layouts\LayoutReader::class)
                : null,
            $container->has(\Thallo\Contracts\Layouts\LayoutStageSnapshots::class)
                ? $container->get(\Thallo\Contracts\Layouts\LayoutStageSnapshots::class)
                : null,
            $container->has(\Thallo\Contracts\Layouts\LayoutSurfaceRegistry::class)
                ? $container->get(\Thallo\Contracts\Layouts\LayoutSurfaceRegistry::class)
                : null,
            $container->get(\Thallo\Render\Style\FontsArtifacts::class),
            $container->get(\Thallo\Render\Style\RequestFontSnapshot::class),
            $container->get(\Thallo\Render\Style\ColorsArtifacts::class),
            $container->get(ThemeResolver::class),
            self::cacheIfThereIsOne($container),
        );
    }

    /** The verification record shipped with the package (visual builder spec §3.5). */
    public static function makeFragmentVerification(): FragmentVerification
    {
        return new FragmentVerification();
    }

    public static function makePreviewFragments(ContainerInterface $container): PreviewFragments
    {
        $context = $container->get(ApplicationContext::class);
        return new PreviewFragments(
            $container->get(\Thallo\Contracts\Delivery\PublicRouteResolver::class),
            $container->has(PreviewSessionVerifier::class) ? $container->get(PreviewSessionVerifier::class) : null,
            $container->get(BlockStyleRegistry::class),
            $container->get(TwigFactory::class),
            $container->get(FragmentRenderer::class),
            $container->get(FragmentVerification::class),
            (string) config($context, 'render.theme', 'default'),
            (bool) config($context, 'render.fragments.enabled', false),
            (bool) config($context, 'app.debug', false),
            $container->get(\Psr\Log\LoggerInterface::class),
            $container->has(\Thallo\Contracts\Layouts\LayoutReader::class)
                ? $container->get(\Thallo\Contracts\Layouts\LayoutReader::class)
                : null,
        );
    }

    public static function makeRenderedPageCachePurge(ContainerInterface $container): RenderCachePurge
    {
        return $container->get(RenderCachePurge::class);
    }

    public static function makeQueueWorker(ContainerInterface $container): \Glueful\Queue\QueueWorker
    {
        return new \Glueful\Queue\QueueWorker(
            $container->get(\Glueful\Queue\QueueManager::class),
            new JobBoundaryMonitor(
                $container->get(\Glueful\Queue\Contracts\WorkerMonitorInterface::class),
                $container->get(ThemeResolver::class),
            ),
            $container->get(\Psr\Log\LoggerInterface::class),
            $container->get(ApplicationContext::class),
            $container->get(\Glueful\Queue\RestartSignal::class),
        );
    }

    public static function makeThemeLocator(ContainerInterface $container): ThemeLocator
    {
        $context = $container->get(ApplicationContext::class);
        // Theme-setting spec §2: the NAME comes from the per-request source
        // (stored override -> env -> default); ThemeLocator's own ladder
        // (missing dir silent fallback, broken PRESENT dir loud) is untouched.
        // Contribution spec §5.2: this is the first place the registry is typically consumed —
        // its frozen*() read here (or in makeReservedPaths(), whichever the container resolves
        // first) takes the ONE snapshot for both reserved paths and template dirs. Both factories
        // are lazy DI factories, only invoked when a request actually needs the service — always
        // after every provider's register()+boot() has completed.
        return ThemeLocator::following(
            $container->get(ActiveThemeSource::class)->name(...),
            $container->get(ThemeResolver::class),
            $context->getBasePath() . '/themes',
            null,
            $container->get(RenderContributionRegistry::class)->frozenTemplatePaths(),
        );
    }

    public static function makeThemeAppearanceSource(ContainerInterface $container): ThemeAppearanceSource
    {
        return new ThemeAppearanceSource(
            $container->has(\Thallo\Contracts\Settings\ThemeAppearanceProvider::class)
                ? $container->get(\Thallo\Contracts\Settings\ThemeAppearanceProvider::class)
                : null,
            $container->get(\Psr\Log\LoggerInterface::class),
            // The theme artifact hash joins the fingerprint (spec §2.4): a theme CSS edit
            // re-keys every cached page even when the vocabulary is unchanged.
            static fn (): string => $container->get(ThemeStylesheetArtifacts::class)
                ->forTheme($container->get(ThemeLocator::class))->hash,
            static fn (): string => $container->get(CompiledStyleArtifacts::class)
                ->forTheme($container->get(ThemeLocator::class))['hash'],
            // The style class generation (visual builder spec §4.3): the request's snapshot.
            static fn (): int => $container->has(\Thallo\Contracts\Style\StyleClassProvider::class)
                ? $container->get(\Thallo\Contracts\Style\StyleClassProvider::class)->snapshot()->generation
                : 0,
            // The fonts stylesheet's hash (block typeface spec §3.4), from the request's library
            // snapshot — the one the page renders from; '' when the library has no current family.
            static function () use ($container): string {
                $snapshot = $container->get(\Thallo\Render\Style\RequestFontSnapshot::class)->current();
                if ($snapshot === null) {
                    return '';
                }
                $artifact = $container->get(\Thallo\Render\Style\FontsArtifacts::class)->forSnapshot($snapshot);
                return $artifact['css'] === '' ? '' : $artifact['hash'];
            },
            // The palette (custom palette spec §5.3), from the request's one reading of it.
            static fn (): string => $container->get(\Thallo\Render\Style\RequestPalette::class)
                ->current()->fingerprint(),
            // A site that has not chosen a colour mode follows the install's switch.
            colorModeDefault: (bool) config(
                $container->get(ApplicationContext::class),
                'theme.color_mode.enabled',
                true,
            )
                ? \Thallo\Contracts\Settings\ColorModeSetting::SYSTEM
                : \Thallo\Contracts\Settings\ColorModeSetting::LIGHT,
            themeRevision: static fn (): ?string => $container->get(ThemeLocator::class)->revision(),
        );
    }

    public static function makeRequestPalette(ContainerInterface $container): \Thallo\Render\Style\RequestPalette
    {
        return new \Thallo\Render\Style\RequestPalette(
            $container->has(\Thallo\Contracts\Style\PaletteProvider::class)
                ? $container->get(\Thallo\Contracts\Style\PaletteProvider::class)
                : null,
        );
    }

    public static function makeRequestFontSnapshot(
        ContainerInterface $container,
    ): \Thallo\Render\Style\RequestFontSnapshot {
        return new \Thallo\Render\Style\RequestFontSnapshot(
            $container->has(\Thallo\Contracts\Fonts\FontLibraryReader::class)
                ? $container->get(\Thallo\Contracts\Fonts\FontLibraryReader::class)
                : null,
        );
    }

    public static function makeFontsArtifacts(ContainerInterface $container): \Thallo\Render\Style\FontsArtifacts
    {
        $context = $container->get(ApplicationContext::class);
        $segment = $container->get(TenantCacheSegment::class);
        // One directory per workspace: `site` on a single-site install, the tenant's otherwise.
        return new \Thallo\Render\Style\FontsArtifacts(
            $context->getBasePath() . '/storage/cache/fonts',
            static fn (): string => trim($segment->segment($context, 'fonts'), ':') ?: 'site',
        );
    }

    public static function makeColorsArtifacts(ContainerInterface $container): \Thallo\Render\Style\ColorsArtifacts
    {
        $context = $container->get(ApplicationContext::class);
        $segment = $container->get(TenantCacheSegment::class);
        // One directory per workspace, under the style cache: `site` on a single-site install.
        return new \Thallo\Render\Style\ColorsArtifacts(
            $context->getBasePath() . '/storage/cache/style/colors',
            static fn (): string => trim($segment->segment($context, 'colors'), ':') ?: 'site',
        );
    }

    public static function makeCompiledStyleArtifacts(ContainerInterface $container): CompiledStyleArtifacts
    {
        $context = $container->get(ApplicationContext::class);
        return new CompiledStyleArtifacts($context->getBasePath() . '/storage/cache/style');
    }

    public static function makeBlockTemplateTargetCheck(ContainerInterface $container): BlockTemplateTargetCheck
    {
        return new BlockTemplateTargetChecker(
            $container->get(TemplateLinter::class),
            $container->get(ThemeLocator::class),
            $container->has(TemplateRepository::class) ? $container->get(TemplateRepository::class) : null,
            $container->has(CacheStore::class) ? $container->get(CacheStore::class) : null,
            // Built per call: the theme active in the workspace in context now, never the
            // request's locator, which named the theme of whichever workspace came first. Whoever goes
            // from one workspace to the next empties the settings memory, as SettingsConversion does.
            static function () use ($container): ThemeLocator {
                $context = $container->get(ApplicationContext::class);
                return new ThemeLocator(
                    $container->get(ActiveThemeSource::class)->nameNow(),
                    $context->getBasePath() . '/themes',
                    null,
                    $container->get(RenderContributionRegistry::class)->frozenTemplatePaths(),
                    $container->get(ThemeResolver::class),
                );
            },
        );
    }

    public static function makeShippedTemplateCheck(
        ContainerInterface $container,
    ): \Thallo\Contracts\Style\ShippedTemplateCheck {
        $check = $container->get(BlockTemplateTargetCheck::class);
        if (!$check instanceof \Thallo\Contracts\Style\ShippedTemplateCheck) {
            throw new \LogicException('the bound template check cannot tell a shipped template');
        }
        return $check;
    }

    public static function makeStyleArtifactCompiler(ContainerInterface $container): StyleArtifactCompiler
    {
        $context = $container->get(ApplicationContext::class);
        return new ThemeStyleArtifactCompiler(
            $container->get(CompiledStyleArtifacts::class),
            $container->get(ThemeLocator::class),
            $context->getBasePath() . '/themes',
            $container->get(RenderContributionRegistry::class)->frozenTemplatePaths(),
            $container->get(ThemeResolver::class),
        );
    }

    public static function makeThemeStylesheetArtifacts(ContainerInterface $container): ThemeStylesheetArtifacts
    {
        $context = $container->get(ApplicationContext::class);
        return new ThemeStylesheetArtifacts(
            $context->getBasePath() . '/storage/cache/style',
            $container->get(RenderContributionRegistry::class),
            $container->get(\Psr\Log\LoggerInterface::class),
        );
    }

    public static function makeActiveThemeSource(ContainerInterface $container): ActiveThemeSource
    {
        $context = $container->get(ApplicationContext::class);
        return new ActiveThemeSource(
            // Soft-bound: the app's settings engine may be absent.
            $container->has(ThemeSettingProvider::class)
                ? $container->get(ThemeSettingProvider::class)
                : null,
            $container->get(PreviewThemeValidator::class),
            (string) config($context, 'render.theme', 'default'),
            $container->get(\Psr\Log\LoggerInterface::class),
            $container->get(ThemeResolver::class),
        );
    }

    public static function makePurgeRenderCacheOnThemeChange(
        ContainerInterface $container,
    ): PurgeRenderCacheOnThemeChange {
        return new PurgeRenderCacheOnThemeChange($container);
    }

    public static function makePurgeRenderCacheOnStyleClassChange(
        ContainerInterface $container,
    ): PurgeRenderCacheOnStyleClassChange {
        return new PurgeRenderCacheOnStyleClassChange($container);
    }

    public static function makePurgeRenderCacheOnAppearanceChange(
        ContainerInterface $container,
    ): PurgeRenderCacheOnAppearanceChange {
        return new PurgeRenderCacheOnAppearanceChange($container);
    }

    /** @param ThemeLocator|null $theme null = the active one */
    public static function makeRenderContextExtension(
        ContainerInterface $container,
        ?ThemeLocator $theme = null,
    ): RenderContextExtension {
        $theme ??= $container->get(ThemeLocator::class);
        $context = $container->get(ApplicationContext::class);
        // MenuReader is OPTIONAL — render has no hard dependency on thallo-navigation.
        $menus = $container->has(MenuReader::class) ? $container->get(MenuReader::class) : null;
        // FacetCountsReader is likewise soft: no binding means facets() returns [].
        $facets = $container->has(FacetCountsReader::class)
            ? $container->get(FacetCountsReader::class)
            : null;
        return new RenderContextExtension(
            $menus instanceof MenuReader ? $menus : null,
            $container->get(EntryTargetResolver::class),
            (string) config($context, 'i18n.default_locale', 'en'),
            $facets instanceof FacetCountsReader ? $facets : null,
            // blocks() diagnostics (block-builder spec §6): provider-injected, never
            // read from Twig context.
            $container->get(\Psr\Log\LoggerInterface::class),
            (bool) config($context, 'app.debug', false),
            // safe_html (sanitizer spec §4): soft-bound; null fails CLOSED (escapes).
            $container->has(RichHtmlSanitizer::class)
                ? $container->get(RichHtmlSanitizer::class)
                : null,
            // media() (starter-library spec §3): soft-bound; null = always-null URLs.
            $container->has(MediaUrlResolver::class)
                ? $container->get(MediaUrlResolver::class)
                : null,
            // Edit-in-place marking (spec §2): soft-bound; null = never marks.
            $container->has(BlockEditableFieldResolver::class)
                ? $container->get(BlockEditableFieldResolver::class)
                : null,
            // site_logo() (block-library spec §2): soft-bound; null = no logo.
            $container->has(SiteLogoProvider::class)
                ? $container->get(SiteLogoProvider::class)
                : null,
            // icon() (icon-library spec): pack-internal furniture — fixed
            // resources root, no app-side contract to soft-bind.
            new IconSet(dirname(__DIR__) . '/resources/icons'),
            // region_blocks()/region_settings() (global-regions spec): soft-bound;
            // null = fallback chrome everywhere.
            $container->has(RegionReader::class)
                ? $container->get(RegionReader::class)
                : null,
            // site_favicon() (site-identity spec): soft-bound; null = no link tag.
            $container->has(SiteFaviconProvider::class)
                ? $container->get(SiteFaviconProvider::class)
                : null,
            // custom_css() (custom-css spec): pack-internal — repo + active theme.
            new CustomCssUrl(
                $container->get(TemplateRepository::class),
                $theme,
            ),
            // asset() theme buster (theme-setting spec §3).
            $container->get(ActiveThemeSource::class),
            // color-mode spec §3.4: gates the resolver, marker, and toggle block.
            colorModeEnabled: (bool) config($context, 'theme.color_mode.enabled', true),
            // theme-color-config spec §4: the saved/default accent-neutral source.
            appearance: $container->get(ThemeAppearanceSource::class),
            // The class layer (visual builder spec §4.3): soft-bound; null = no style classes.
            styleClasses: $container->has(\Thallo\Contracts\Style\StyleClassProvider::class)
                ? $container->get(\Thallo\Contracts\Style\StyleClassProvider::class)
                : null,
            // asset() content fingerprint (theme-setting spec §3 P1): the active theme's
            // assets dir — the SAME dir themeAsset() serves from — so ?v=<mtime> matches
            // the file the browser actually fetches.
            activeTheme: $theme,
            // entries() (blog-posts spec): soft-bound; null = [] (block renders nothing).
            entryReader: $container->has(EntryListReader::class)
                ? $container->get(EntryListReader::class)
                : null,
            // media_text(): soft-bound; null = empty alt text and caption.
            mediaTexts: $container->has(\Thallo\Contracts\Delivery\MediaTextResolver::class)
                ? $container->get(\Thallo\Contracts\Delivery\MediaTextResolver::class)
                : null,
            // search_enabled(): soft-bound; null = a theme offers no search box.
            capabilities: $container->has(\Thallo\Contracts\Capability\CapabilityRegistry::class)
                ? $container->get(\Thallo\Contracts\Capability\CapabilityRegistry::class)
                : null,
            // entry_tree() (website plan, phase 2c): soft-bound; null = an empty tree.
            entryTree: $container->has(\Thallo\Contracts\Delivery\EntryTreeReader::class)
                ? $container->get(\Thallo\Contracts\Delivery\EntryTreeReader::class)
                : null,
            // form_render() (form-block spec §4): soft-bound; null = disabled notice.
            formSealer: $container->has(FormSealer::class)
                ? $container->get(FormSealer::class)
                : null,
            // shop_product_url()/shop_category_url()/shop_index_url() (Commerce-Slice-2 Fix A):
            // soft-bound; null = every helper returns null, blocks degrade to plain text.
            storefrontLinks: $container->has(StorefrontLinkResolver::class)
                ? $container->get(StorefrontLinkResolver::class)
                : null,
            // shop_block_product_label() (sections and templates design §6): soft-bound; null =
            // a shop block's stage placeholder says "choose a product".
            blockPreview: $container->has(\Thallo\Contracts\Delivery\StorefrontBlockPreview::class)
                ? $container->get(\Thallo\Contracts\Delivery\StorefrontBlockPreview::class)
                : null,
            // product_grid() (product grid spec §3.1): soft-bound like the block preview above.
            productGrid: $container->has(\Thallo\Contracts\Delivery\StorefrontProductGrid::class)
                ? $container->get(\Thallo\Contracts\Delivery\StorefrontProductGrid::class)
                : null,
            // search_scope_state() (search block spec §3.1): soft-bound; null = every scope reads
            // unavailable and a Search block renders nothing.
            searchScopes: $container->has(\Thallo\Contracts\Search\SearchScopeStatus::class)
                ? $container->get(\Thallo\Contracts\Search\SearchScopeStatus::class)
                : null,
            contributedBlockScripts: static fn (): array => $container
                ->get(\Thallo\Render\Contribution\RenderContributionRegistry::class)->frozenBlockScripts(),
            // style_classes() typefaces and fonts_stylesheet_url() (block typeface spec §3.3–§3.4):
            // the request's library snapshot (no library bound = only the built-ins resolve).
            fontSnapshots: $container->get(\Thallo\Render\Style\RequestFontSnapshot::class),
            paletteRequest: $container->get(\Thallo\Render\Style\RequestPalette::class),
            fontsArtifacts: $container->get(\Thallo\Render\Style\FontsArtifacts::class),
            colorsArtifacts: $container->get(\Thallo\Render\Style\ColorsArtifacts::class),
            // media_image() (storefront-performance spec §3): soft-bound; null = plain
            // media() URL with srcset null (no MIME knowledge).
            mediaVariants: $container->has(MediaVariantUrlResolver::class)
                ? $container->get(MediaVariantUrlResolver::class)
                : null,
            // shop_wishlist_scope()/shop_wishlist_url() (storefront-v1 spec §5): soft-bound;
            // null = both helpers return null, wishlist affordances disappear.
            wishlist: $container->has(StorefrontWishlistResolver::class)
                ? $container->get(StorefrontWishlistResolver::class)
                : null,
            // plan_checkout_url() (pricing-bridge spec §5.4): soft-bound; null = the
            // pricing_plan block's CTA always falls back to the authored button_url.
            planCheckoutUrls: $container->has(\Thallo\Contracts\Billing\PlanCheckoutUrlResolver::class)
                ? $container->get(\Thallo\Contracts\Billing\PlanCheckoutUrlResolver::class)
                : null,
            appContext: $context,
            themeArtifacts: $container->get(ThemeStylesheetArtifacts::class),
            compiledArtifacts: $container->get(CompiledStyleArtifacts::class),
            styleRegistry: $container->has(BlockStyleRegistry::class)
                ? $container->get(BlockStyleRegistry::class)
                : null,
            // The stage's box for a block without a template: soft-bound; null = named by its slug.
            blockDefaults: $container->has(BlockDefaults::class) ? $container->get(BlockDefaults::class) : null,
            blockLabels: $container->has(BlockTypeLabels::class) ? $container->get(BlockTypeLabels::class) : null,
        );
    }

    public static function makeEntryBlocksRenderer(ContainerInterface $container): EntryBlocksRenderer
    {
        return new EntryBlocksRenderer(
            $container->get(\Thallo\Contracts\Delivery\PublishedEntryBlocksReader::class),
            static fn (): TwigFactory => $container->get(TwigFactory::class),
            static fn (): RenderContextExtension => $container->get(RenderContextExtension::class),
        );
    }

    public static function makeTwigFactory(ContainerInterface $container): TwigFactory
    {
        $context = $container->get(ApplicationContext::class);
        $theme = $container->get(ThemeLocator::class);
        $db = null;
        if ((bool) config($context, 'render.db_templates', true)) {
            $db = new DatabaseTemplateLoader(
                $container->get(TemplateRepository::class),
                $container->get(TemplateLinter::class),
                // The RESOLVED active theme (activePaths()['name']) — matches the page
                // cache's theme keying; a fallen-back locator must not apply another
                // theme's overrides.
                static fn (): string => $theme->activePaths()['name'],
                $container->get(TenantCacheSegment::class),
                $context,
            );
            $db->logTo($container->get(\Psr\Log\LoggerInterface::class));
            $db->rememberIn(self::cacheIfThereIsOne($container));
        }
        return new TwigFactory(
            $theme,
            $container->get(RenderContextExtension::class),
            $context->getBasePath() . '/storage/cache/twig',
            $db,
        );
    }

    public static function makeReservedPaths(ContainerInterface $container): ReservedPaths
    {
        $context = $container->get(ApplicationContext::class);
        // Contribution spec §5.1: config-declared prefixes/exacts first, contributed ones
        // appended (frozen*() read — see makeThemeLocator()'s note on WHEN the freeze happens).
        // Zero contributors → frozenReserved() returns empty lists → byte-identical to before.
        $contributed = $container->get(RenderContributionRegistry::class)->frozenReserved();
        return new ReservedPaths(
            array_merge(
                array_values(array_map(strval(...), (array) config($context, 'render.reserved_prefixes', []))),
                $contributed['prefixes'],
            ),
            array_merge(
                array_values(array_map(strval(...), (array) config($context, 'render.reserved_exact', []))),
                $contributed['exacts'],
            ),
        );
    }

    public function register(ApplicationContext $context): void
    {
        // Package configs are NOT auto-loaded — merge the pack's tree under 'render'.
        $this->mergeConfig('render', require __DIR__ . '/../config/render.php');
        // RENDER_DB_TEMPLATES is a route switch: the template admin routes follow it through a
        // cached route table (a plain `if` kept serving the table compiled under the old value).
        $this->declareRouteSwitch('render.db_templates', true);
    }

    public function capabilities(): array
    {
        return [
            new Capability(
                'thallo.render',
                label: 'Rendered delivery',
                description: 'Server-rendered pages from published content via filesystem Twig themes.',
            ),
        ];
    }

    public function boot(ApplicationContext $context): void
    {
        // OUTSIDE the capability gate (pack convention): schema must exist regardless
        // of whether rendered delivery is currently enabled.
        // Migrations are declared by the composer manifest (extra.glueful.migrations);
        // the historical implicit source of this bare call was 'migrations' (dir basename),
        // carried as the descriptor's legacy alias.

        $registry = app($context, CapabilityRegistry::class);

        if ($registry->isEnabled('thallo.render')) {
            $this->loadRoutesFrom(__DIR__ . '/../routes/public-routes.php');
            // What open stages ask outside a render: on whenever the renderer is, whatever
            // render.db_templates says (block typeface plan Task 11).
            $this->loadRoutesFrom(__DIR__ . '/../routes/stage-routes.php');

            // Theme assets are served DYNAMICALLY by RenderController::themeAsset
            // (theme-setting spec §3) — the old boot-time static mount froze the
            // theme into the compiled route manifest.

            // The pack's purge listeners (spec §4 + global-regions spec §11): menu and
            // region changes purge broadly — both can appear on any rendered page.
            // Entry/type purges need no render code — InvalidateCacheTagsListener
            // already invalidates the tags the middleware stores under.
            $events = app($context, EventService::class);
            $events->addListener(
                MenuUpdated::class,
                [app($context, PurgeRenderCacheOnMenuUpdate::class), 'onMenuUpdated'],
            );
            $events->addListener(
                RegionUpdated::class,
                [app($context, PurgeRenderCacheOnRegionUpdate::class), 'onRegionUpdated'],
            );

            // DB-edited templates (spec §5/§7): admin routes + purge listener only
            // when the feature is on — the kill-switch removes every
            // template-mutation pathway. The routes file gates itself on the
            // `render.db_templates` route switch.
            $this->loadRoutesFrom(__DIR__ . '/../routes/admin-routes.php');
            if ((bool) config($context, 'render.db_templates', true)) {
                $events->addListener(
                    TemplateUpdated::class,
                    [app($context, PurgeRenderCacheOnTemplateUpdate::class), 'onTemplateUpdated'],
                );
            }

            // Live theme switch (theme-setting spec §5): the app's settings save
            // dispatches ThemeChanged; every page + themed error body purges.
            $events->addListener(
                ThemeChanged::class,
                [app($context, PurgeRenderCacheOnThemeChange::class), 'onThemeChanged'],
            );
            // Theme color config (theme-color-config spec §7): accent/neutral save
            // dispatches ThemeAppearanceChanged; purges every page + error body.
            $events->addListener(
                ThemeAppearanceChanged::class,
                [app($context, PurgeRenderCacheOnAppearanceChange::class), 'onAppearanceChanged'],
            );
            // A style class write (visual builder spec §4.3): keys carry the generation, so the
            // purge is hygiene for the previous generation's entries.
            $events->addListener(
                \Thallo\Contracts\Style\StyleClassSaved::class,
                [app($context, PurgeRenderCacheOnStyleClassChange::class), 'onStyleClassSaved'],
            );
        }

        // OUTSIDE the capability gate, as the worker's monitor is: the scheduler runs its tasks in one
        // process, and the next one has the themes of its own time.
        $nextTask = static function () use ($context): void {
            app($context, ThemeResolver::class)->forget();
        };
        $scheduled = app($context, EventService::class);
        $scheduled->addListener(ScheduledJobSucceeded::class, $nextTask);
        $scheduled->addListener(ScheduledJobFailed::class, $nextTask);

        // OUTSIDE the capability gate (analytics-pack precedent): an operator may need
        // to clear stale pages right after disabling the capability.
        $this->commands([
            ClearRenderCacheCommand::class,
            ThemeCloneCommand::class,
            ThemeCheckCommand::class,
            ThemeBlocksCommand::class,
            ThemeInstallCommand::class,
            ThemeReplaceCommand::class,
            ThemeRestoreCommand::class,
            ThemeDeleteCommand::class,
        ]);
    }
}
