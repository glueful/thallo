<?php

declare(strict_types=1);

namespace Thallo\Subscriptions;

use Glueful\Bootstrap\ApplicationContext;
use Glueful\Container\RebindableContainer;
use Glueful\Container\Definition\FactoryDefinition;
use Glueful\Extensions\DeclaresLoadOrder;
use Glueful\Extensions\ServiceProvider;
use Glueful\Extensions\Subscriptions\Contracts\SubjectResolverInterface;
use Thallo\Subscriptions\Resolver\ThalloSubjectResolver;

/**
 * The pack's PRE-ENGINE seam: the two things Thallo must do to glueful/subscriptions before that
 * engine's own provider runs, neither of which can live on the pack's main provider.
 *
 *  1. **Turn the engine's native `/subscriptions/plans*` routes off** (the platform-authority ruling
 *     documented on {@see SubscriptionsIntegrationServiceProvider}): they are a complete second
 *     plan-administration API behind nothing but `['auth', 'subscriptions_plans_manage']`, outside
 *     the `thallo.subscriptions` capability gate, `tenant_system` + `content_permission:tenancy.manage`
 *     and the `EngineGateway`. Thallo's plan API is `/v1/admin/subscriptions/plans`. The engine's
 *     route switch `subscriptions.routes.plans` is overridden off in {@see self::register()} --
 *     unconditionally: SUBSCRIPTIONS_PLAN_ROUTES_ENABLED is ignored, since those routes bypass every
 *     gate above. (Until the engine had the switch, this provider loaded the engine's route file
 *     first behind a deny guard.)
 *  2. **Re-pin `SubjectResolverInterface` to {@see ThalloSubjectResolver}.** The engine binds that id
 *     through its own `services()` DSL, and `ContainerFactory::loadExtensionDefinitions()` merges
 *     provider defs id-by-id with `$defs += $compiled` in resolver order -- first-registered wins, and
 *     the pack's main provider is ordered AFTER the engine (it `loadAfter()`s it), so a `services()`
 *     entry there is silently dropped. The only way to win the id is to rebind it on the
 *     already-built runtime container -- the framework's own precedent for exactly this
 *     (`Framework::registerContextServices()` re-pins `ApplicationContext`/`RequestLifecycle`
 *     post-merge the same way, behind the same `instanceof RebindableContainer` guard). It is done
 *     from `boot()`, at this provider's priority the first provider boot in the process, so nothing
 *     can have resolved (and singleton-cached) the resolver id before it. Audited at the time of
 *     writing: nothing in the framework, this app, or the engine resolves
 *     `SubjectResolverInterface`/`SubscriptionService` during any `register()`/`boot()` -- every
 *     consumer is lazy, resolving at request/command time.
 */
final class EnginePreemptionServiceProvider extends ServiceProvider implements DeclaresLoadOrder
{
    /**
     * PRE-extension tier. Everything else in this app sits at 0 (composer extensions, including
     * `glueful/subscriptions` itself, which declares no load order at all) or 100 (every Thallo
     * module). `ProviderOrderer::order()` seeds by priority ASC before applying `loadAfter()` edges,
     * and that ONE ordering feeds every phase — container compilation, live discovery, cache
     * generation and cached boot alike — so a negative priority is the portable way to guarantee
     * this provider boots before the engine in whichever mode the host happens to be in.
     */
    public static function loadPriority(): int
    {
        return -100;
    }

    /** Deliberately EMPTY: an edge to the engine is exactly what this provider must not have. */
    public static function loadAfter(): array
    {
        return [];
    }

    /** Job 1: an override, so the engine's own default (on) cannot land over it. */
    public function register(ApplicationContext $context): void
    {
        try {
            $context->overrideConfig('subscriptions.routes.plans', false);
        } catch (\LogicException) {
            // Overrides are boot-only; route switches are fixed once the router exists anyway.
        }
    }

    public function boot(ApplicationContext $context): void
    {
        $this->rebindSubjectResolver();
    }

    /**
     * Job 2 — see the class docblock for why the id cannot be won through `services()` and why this
     * runs from `boot()`.
     *
     * CAVEAT (a real trigger, not a hypothetical deploy step): `ContainerFactory::create()`
     * AUTO-COMPILES the container on every boot whenever `APP_ENV=production && !APP_DEBUG`
     * (`Framework::buildContainer()` computes `$prod` from exactly that pair) — there is no separate
     * CLI "container:compile" step to opt into or out of. Today that inline compile always THROWS and
     * fell back to the plain runtime container (before framework 1.82.0), for two reasons this pack does not own:
     * `ContainerCompiler::compile()` rejects any `FactoryDefinition` outright (the engine registers
     * several), and it cannot serialize the `ApplicationContext` `ValueDefinition` `ContainerFactory`
     * itself binds. If a routine `composer update` ever fixes either upstream limitation, compilation
     * would start SUCCEEDING in production, `$this->app` would be a `CompiledContainer`, this branch
     * would silently skip, and `SubjectResolverInterface` would revert to the engine's
     * `DefaultSubjectResolver` with no error anywhere.
     * `tests/Integration/Subscriptions/SubjectResolverCompiledContainerGateTest.php` guards exactly
     * that: it drives the REAL `ContainerFactory::create($context, prod: true)` path and turns red the
     * day compilation starts succeeding, pointing straight back here.
     */
    private function rebindSubjectResolver(): void
    {
        // Guard on the INTERFACE (framework ≥ 1.82.1): the runtime Container and the compiled
        // container both implement it, so this re-pin reaches production's compiled container
        // — guarding on the concrete Container class silently skipped it there.
        if (!$this->app instanceof RebindableContainer) {
            return;
        }

        // Nothing to re-pin when the engine provider is inactive: the id is not bound at all, and
        // binding it would advertise an engine contract this boot cannot honour.
        if (!$this->app->has(SubjectResolverInterface::class)) {
            return;
        }

        $this->app->load([
            SubjectResolverInterface::class => new FactoryDefinition(
                SubjectResolverInterface::class,
                static fn (\Psr\Container\ContainerInterface $c): ThalloSubjectResolver
                    => $c->get(ThalloSubjectResolver::class),
            ),
        ]);
    }
}
