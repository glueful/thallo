<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Tenancy;

use Thallo\Core\Content\Starter\RawPdoWriteAudit;
use PHPUnit\Framework\TestCase;

/**
 * Guards the raw-PDO surface. Raw SQL bypasses the tenancy guard/hook AND the retrofit write-barrier
 * interceptor (which only sees builder mutations at QueryExecutor). So every getPDO() site over an
 * owned table must (a) carry tenant_uuid scoping and (b), if it WRITES, call the WriteBarrier's
 * assertWritable() before mutating. A NEW getPDO() file forces a conscious read-vs-write classification
 * here.
 */
final class RawPdoScopingLintTest extends TestCase
{
    private const SIGNUP_GLOBAL_TABLES = [
        'signup_intents',
        'signup_verifiers',
        'signup_continuations',
        'signup_rate_counters',
        'signup_daily_counters',
    ];
    /**
     * Owned-table raw WRITERS on the request path. MUST reference tenant_uuid (smoke) AND gate every
     * raw mutation behind the WriteBarrier (assertWritable).
     */
    private const SCOPED = [
        'packages/thallo-seo/src/Meta/SeoMetaRepository.php',
        'packages/thallo-navigation/src/MenuRepository.php',
        'packages/thallo-analytics/src/Facts/AnalyticsRecorder.php',
        'packages/thallo-workflow/src/WorkflowStateRepository.php',
        'core/src/Content/Blocks/Migration/BlockMigrationRepository.php',
        'core/src/Content/Repositories/MigrationRepository.php',
        'core/src/Content/Style/SiteStyleGeneration.php',
        'core/src/Content/Style/Classes/StyleClassReferenceGuard.php',
        'core/src/Content/Style/Classes/StyleClassJobRepository.php',
        'core/src/Content/Media/TenantBlobPolicy.php',
        'core/src/Content/Authorization/TenantRoleOverrideRepository.php',
    ];

    /**
     * Raw READERS (or transaction-control / advisory-lock / non-owned writes): reviewed, no owned-row
     * mutation, so no barrier gate is required.
     *  - AnalyticsQuery / VersionRepository: read-only + pg_advisory_xact_lock.
     *  - TemplateRepository: getPDO() is transaction control only; the render_templates writes go
     *    through the BUILDER (covered by the interceptor).
     *  - RowRepository: TRUNCATE targets a dynamic collection table (collections are NOT owned).
     *  - SchemaIntrospector / UniquenessPreflight: retrofit engine introspection/preflight READS.
     *  - AuthorityContinuityGuard: global advisory lock only; RoleAuthority: global RBAC reads.
     *  - ProductLinkRepository: advisory-lock only (pg_advisory_xact_lock); row CRUD goes
     *    through the builder (covered by the interceptor), same shape as SingleStoreTenant.
     */
    private const SYSTEM_READERS = [
        // thallo_system_flags is unscoped system state, never tenant data: the capability switches
        // and their version (read by the snapshot, advanced by the version).
        'core/src/Capabilities/CapabilityStateSnapshot.php',
        'core/src/Capabilities/CapabilityStateVersion.php',
        // capability_activations and its events: system tables, never tenant data.
        'core/src/Capabilities/Activation/ActivationStore.php',
        // Savepoints around a block insert (no data read or written by the raw statements).
        'core/src/Capabilities/Activation/BlockInsert.php',
        // The install-role grants lock (pg_advisory_xact_lock); the grants go through Aegis.
        'core/src/Setup/InstallRoleGrants.php',
        // The extension-state lock (a session advisory lock; no data read or written).
        // The upgrade adoption: system tables only (flags, activation rows, its own record), on the
        // database provision is installing against.
        'core/src/Setup/CapabilityAdoption.php',
        // The update backup's size estimate: pg_database_size(current_database()) — no table read.
        'core/src/Updates/Console/UpdateBackupCommand.php',
        'packages/thallo-analytics/src/Query/AnalyticsQuery.php',
        'core/src/Content/Repositories/VersionRepository.php',
        'packages/thallo-render/src/Templates/TemplateRepository.php',
        // Who uses a theme: reads of settings, render_templates and tenants across every workspace, each
        // row taken with its tenant_uuid. Nothing is written.
        'packages/thallo-render/src/Themes/ThemeUsage.php',
        'packages/thallo-collections/src/Data/RowRepository.php',
        'packages/thallo-tenancy/src/Retrofit/SchemaIntrospector.php',
        'packages/thallo-tenancy/src/Retrofit/UniquenessPreflight.php',
        'packages/thallo-tenancy/src/Enablement/EnablementLock.php',
        'packages/thallo-tenancy/src/Retrofit/MutationBoundaryLock.php',
        'core/src/Support/AuthorityContinuityGuard.php',
        'core/src/Support/RoleAuthority.php',
        // Purge handlers/job use raw PDO for explicitly scoped reads; destructive writes are
        // builder-based inside PurgeJob's outer WriteBarrier::runWritable() system boundary.
        'packages/thallo-tenancy/src/Purge/Handlers/MediaPurgeHandler.php',
        'packages/thallo-tenancy/src/Purge/Handlers/TablesPurgeHandler.php',
        'packages/thallo-tenancy/src/Purge/PurgeJob.php',
        // Coordinator: advisory lock only. Run repository: system-global purge ledger only.
        'packages/thallo-tenancy/src/Purge/PurgeCoordinator.php',
        'packages/thallo-tenancy/src/Purge/PurgeRunRepository.php',
        // Read-only domain-proof coherence and global due-domain selection.
        'packages/thallo-tenancy/src/Enablement/TenancyDiagnostics.php',
        'packages/thallo-tenancy/src/Reverification/DomainReverificationSweep.php',
        // SingleStoreTenant: advisory lock only; provisioning writes use the builder.
        'packages/thallo-tenancy/src/Tenant/SingleStoreTenant.php',
        // Specialized purge: validated physical-table DDL + scoped reads under PurgeJob's barrier.
        'packages/thallo-collections/src/Purge/CollectionsPurgeHandler.php',
        // Advisory-lock only — see the docblock above.
        'packages/thallo-commerce/src/Links/ProductLinkRepository.php',
        // The region write lock: pg_advisory_xact_lock and a pg_locks read only (regions-stage
        // spec §4.5); region rows are written through the builder under it.
        'core/src/Content/Regions/RegionWriteLock.php',
        // The layout write locks: the same shape — pg_advisory_xact_lock and a pg_locks read only
        // (type layouts spec §5.5); layout rows are written through the builder under them.
        'core/src/Content/Layouts/LayoutWriteLock.php',
        // The palette row's hold: getPDO() is an identity check only (is this still the connection the
        // row was taken on?); no statement runs through it, and the row is written through the builder.
        'core/src/Content/Palette/PaletteState.php',
        // The font library's blob lock: a `SELECT … FOR UPDATE` row lock on the framework's `blobs`
        // table (not owned; shared with media deletion). Family and face rows — the owned tables —
        // go through the builder, the family lock included (an UPDATE).
        'core/src/Content/Fonts/FontLibrary.php',
        // Storefront-rendering slice 2, Tasks 8/10: same shape — pg_advisory_xact_lock only
        // (slug/checkout-attempt reservation locking); owned-row CRUD
        // (thallo_commerce_product_slugs, thallo_commerce_checkout_attempts) goes through the
        // builder (covered by the interceptor).
        'packages/thallo-commerce/src/Shop/PackSlugLifecycleAuthority.php',
        'packages/thallo-commerce/src/Shop/PackCheckoutAttemptAuthority.php',
        // Payment-tenancy fix: AdoptionGate's getPDO() is a current_database() read and advisory
        // locks only. PaymentTenancyAdoption writes raw SQL to Payvia's payment tables only — none
        // is a Thallo-owned table — as operator-invoked maintenance (the adoption flip, the
        // payments repair), under table locks and the adoption gate.
        'packages/thallo-tenancy/src/Adoption/AdoptionGate.php',
        'core/src/Payments/Tenancy/PaymentTenancyAdoption.php',
    ];

    /**
     * Named SYSTEM-PATH raw WRITERS over owned data (cross-tenant drains, keyed on global surrogates —
     * no per-row tenant predicate by design). MUST gate every raw mutation behind assertWritable().
     */
    private const SYSTEM_WRITERS = [
        // Switches off the edits of a deleted theme, whose files every workspace shared.
        'packages/thallo-render/src/Themes/OverrideSwitch.php',
        'core/src/Content/Repositories/ScheduleRepository.php',
        'core/src/Content/Retention/VersionPruner.php',
    ];

    /**
     * DELIBERATELY-GLOBAL infrastructure raw writers: touch the un-owned `filter_indexes` registry and
     * the shared `entry_versions` expression-index DDL. Kept out of the owned set with a documented
     * three-part proof in ThalloTenantTables; still MUST gate every raw mutation behind assertWritable().
     */
    private const GLOBAL_BY_PROOF = [
        'core/src/Content/Indexing/EnsureFilterIndexesJob.php',
    ];

    /** Dynamic collection tables are isolated by validated, tenant-derived physical names. */
    private const PER_TENANT_PHYSICAL = '/\Atc_[a-z2-7]{10}_[a-z0-9]{12}\z/';

    /**
     * The retrofit ENGINE's own raw DDL/DML (AdditiveRetrofit / TableRebuilder) and the provider's
     * driver-detection getPDO() (TenancyServiceProvider's RetrofitDdl factory). These deliberately
     * bypass the WriteBarrier — they ARE the retrofit, executing WHILE the barrier is up via raw PDO
     * outside QueryExecutor (a single synchronous, operation-invoked pass). Gating them behind
     * assertWritable() would self-block the retrofit, so they are barrier-EXEMPT by design. They never
     * run on the request/queue path; the barrier + runner gates keep every OTHER writer out during the
     * window, and the engine's own writes target the enable-time schema it is transforming.
     */
    private const RETROFIT_ENGINE = [
        'packages/thallo-tenancy/src/Retrofit/AdditiveRetrofit.php',
        'packages/thallo-tenancy/src/Retrofit/TableRebuilder.php',
        'packages/thallo-tenancy/src/TenancyServiceProvider.php',
        'packages/thallo-tenancy/src/Retrofit/MediaOwnershipBackfill.php',
        // System-global schema migration; never an application request/worker mutation.
        'packages/thallo-tenancy/migrations/002_CreateTenantPurgeRunsTable.php',
    ];

    /**
     * Targeted: file => list of required source fragments proving the ACTUAL scoping construct
     * (not just a comment). Fragments are the exact strings introduced by the B2a fixes.
     * @var array<string, list<string>>
     */
    private const REQUIRED_FRAGMENTS = [
        'packages/thallo-seo/src/Meta/SeoMetaRepository.php' => [
            "array_unshift(\$conflict, 'tenant_uuid')",
            "\$insert['tenant_uuid'] = \$tenant",
        ],
        'packages/thallo-workflow/src/WorkflowStateRepository.php' => [
            "array_unshift(\$conflict, 'tenant_uuid')",
            ' AND tenant_uuid = ?',
        ],
        'packages/thallo-analytics/src/Facts/AnalyticsRecorder.php' => [
            "array_unshift(\$conflict, 'tenant_uuid')",
        ],
        'packages/thallo-analytics/src/Query/AnalyticsQuery.php' => [
            ' AND tenant_uuid = ?',
        ],
        'packages/thallo-navigation/src/MenuRepository.php' => [
            'slug = ? AND tenant_uuid = ?',   // reorderMenus (critical)
            'i.tenant_uuid = m.tenant_uuid',  // listMenus join scoping
        ],
        'core/src/Content/Blocks/Migration/BlockMigrationRepository.php' => [
            ' AND tenant_uuid = :tenant',
        ],
        'core/src/Content/Repositories/MigrationRepository.php' => [
            ' AND tenant_uuid = :tenant',
        ],
        'core/src/Content/Media/TenantBlobPolicy.php' => [
            'runWritable(',
            'ON CONFLICT (blob_uuid) DO NOTHING',
        ],
    ];

    /** @var array<string,int> file => one runWritable wrapper per mutation boundary */
    private const RUNWRITABLE_SITES = [
        'packages/thallo-render/src/Themes/OverrideSwitch.php' => 1,
        'packages/thallo-seo/src/Meta/SeoMetaRepository.php' => 1,
        'packages/thallo-navigation/src/MenuRepository.php' => 3,
        'packages/thallo-analytics/src/Facts/AnalyticsRecorder.php' => 2,
        'packages/thallo-workflow/src/WorkflowStateRepository.php' => 1,
        'core/src/Content/Blocks/Migration/BlockMigrationRepository.php' => 1,
        'core/src/Content/Repositories/MigrationRepository.php' => 1,
        'core/src/Content/Repositories/ScheduleRepository.php' => 3,
        'core/src/Content/Retention/VersionPruner.php' => 1,
        'core/src/Content/Indexing/EnsureFilterIndexesJob.php' => 5,
        'core/src/Content/Media/TenantBlobPolicy.php' => 1,
        'core/src/Content/Authorization/TenantRolePolicyMutator.php' => 2,
        'core/src/Content/Authorization/TenantRoleOverrideRepository.php' => 2,
    ];

    public function testEveryScopedRawSiteReferencesTenantUuid(): void
    {
        foreach (self::SCOPED as $rel) {
            $body = (string) file_get_contents(dirname(__DIR__, 3) . '/' . $rel);
            self::assertStringContainsString('tenant_uuid', $body, "$rel: no tenant_uuid scoping");
        }
    }

    public function testEveryOwnedRawWriterGatesTheWriteBarrier(): void
    {
        $writers = array_merge(self::SCOPED, self::SYSTEM_WRITERS, self::GLOBAL_BY_PROOF);
        foreach ($writers as $rel) {
            $body = (string) file_get_contents(dirname(__DIR__, 3) . '/' . $rel);
            self::assertStringContainsString(
                'runWritable(',
                $body,
                "$rel: raw owned-data writer must hold the WriteBarrier mutation boundary.",
            );
        }
    }

    public function testEveryRawMutationSiteIsWrappedInRunWritable(): void
    {
        foreach (self::RUNWRITABLE_SITES as $rel => $expected) {
            $body = (string) file_get_contents(dirname(__DIR__, 3) . '/' . $rel);
            self::assertSame(
                $expected,
                substr_count($body, 'runWritable('),
                "$rel: expected one runWritable() wrapper per mutation boundary.",
            );
            self::assertStringNotContainsString("?->assertWritable();\n", $body);
        }
    }

    public function testFilterIndexesIsDocumentedDeliberatelyGlobal(): void
    {
        $tables = (string) file_get_contents(
            dirname(__DIR__, 3) . '/packages/thallo-tenancy/src/ThalloTenantTables.php'
        );
        // The proof must be documented in the single owned-table registry...
        self::assertStringContainsString('DELIBERATELY-GLOBAL', $tables);
        self::assertStringContainsString('filter_indexes', $tables);
        // ...and filter_indexes must NOT appear as an owned table key.
        self::assertStringNotContainsString("'filter_indexes' =>", $tables);
    }

    public function testDynamicCollectionTablesAreClassifiedByExactPhysicalPattern(): void
    {
        self::assertSame(1, preg_match(self::PER_TENANT_PHYSICAL, 'tc_abcde23456_abc123xyz789'));
        self::assertSame(0, preg_match(self::PER_TENANT_PHYSICAL, 'coll_products'));
        self::assertSame(0, preg_match(self::PER_TENANT_PHYSICAL, 'tc_../../users'));
    }

    public function testSignupControlPlaneTablesAreExplicitlyGlobal(): void
    {
        $tables = (string) file_get_contents(
            dirname(__DIR__, 3) . '/packages/thallo-tenancy/src/ThalloTenantTables.php'
        );
        $repository = (string) file_get_contents(
            dirname(__DIR__, 3) . '/core/src/Signup/SignupIntentRepository.php'
        );
        $throttle = (string) file_get_contents(
            dirname(__DIR__, 3) . '/core/src/Signup/SignupThrottle.php'
        );
        foreach (self::SIGNUP_GLOBAL_TABLES as $table) {
            self::assertStringNotContainsString("'{$table}' =>", $tables);
            self::assertStringContainsString($table, $repository . $throttle);
        }
    }

    public function testCriticalScopingConstructsArePresent(): void
    {
        foreach (self::REQUIRED_FRAGMENTS as $rel => $fragments) {
            $body = (string) file_get_contents(dirname(__DIR__, 3) . '/' . $rel);
            foreach ($fragments as $fragment) {
                self::assertStringContainsString(
                    $fragment,
                    $body,
                    "$rel lost its critical scoping construct: {$fragment}",
                );
            }
        }
    }

    public function testNoUnclassifiedGetPdoSites(): void
    {
        $root = dirname(__DIR__, 3);
        $report = (new RawPdoWriteAudit($root))->run();
        self::assertTrue($report['available']);
        self::assertSame([], $report['unclassified']);
        self::assertSame([], $report['bucketViolations']);
        self::assertSame([], $report['wrapperMismatches']);
    }
}
