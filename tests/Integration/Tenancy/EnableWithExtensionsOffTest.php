<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Tenancy;

use Glueful\Bootstrap\ApplicationContext;
use Glueful\Database\Connection;
use Glueful\Extensions\Contracts\Tenancy\TenantContextRunner;
use Glueful\Extensions\Contracts\Tenancy\TenantEnforcementProbe;
use Glueful\Extensions\Contracts\Tenancy\TenantRuntimeReadiness;
use Glueful\Extensions\ExtensionManager;
use Glueful\Uploader\Contracts\BlobAccessPolicy;
use Glueful\Uploader\Contracts\BlobCreatedHook;
use PHPUnit\Framework\Attributes\DataProvider;
use Thallo\Core\Capabilities\Activation\ActivationRecord;
use Thallo\Core\Capabilities\Activation\ActivationStatus;
use Thallo\Core\Capabilities\Activation\ActivationStore;
use Thallo\Core\Capabilities\Activation\EngineActivation;
use Thallo\Core\Capabilities\CapabilityStateStore;
use Thallo\Core\Tests\Support\ActivationRunners;
use Thallo\Core\Tests\Support\CapabilityBaseline;
use Thallo\Core\Tests\Support\PaymentTenantConstraints;
use Thallo\Core\Tests\Support\RecordingExtensionActivation;
use Thallo\Core\Tests\Support\RetrofitHarnessTestCase;
use Thallo\Tenancy\Adoption\AdoptionContributor;
use Thallo\Tenancy\Adoption\AdoptionContributorRegistry;
use Thallo\Tenancy\Adoption\AdoptionGate;
use Thallo\Tenancy\Adoption\AdoptsLate;
use Thallo\Tenancy\Adoption\LateAdoption;
use Thallo\Tenancy\Cache\CacheTransition;
use Thallo\Tenancy\Cache\TenantCacheSegment;
use Thallo\Tenancy\Enablement\EnablementLock;
use Thallo\Tenancy\Enablement\EnablementStep;
use Thallo\Tenancy\Enablement\EnablementStore;
use Thallo\Tenancy\Enablement\FinalizationProbe;
use Thallo\Tenancy\Enablement\TenancyDiagnostics;
use Thallo\Tenancy\Enablement\TenancyEnablement;
use Thallo\Tenancy\Retrofit\RetrofitMaintenanceGuard;
use Thallo\Tenancy\System\SystemFlags;

/**
 * Turning workspaces on as a delivered site has it: Commerce and Payments installed, their
 * extensions not in the enabled list. The suite's own enabled list (config/testing/extensions.php)
 * has both on, which hid that the machine could not leave `reloading` without them.
 */
final class EnableWithExtensionsOffTest extends RetrofitHarnessTestCase
{
    use ActivationRunners;

    private const TENANCY = 'Glueful\\Extensions\\Tenancy\\TenancyServiceProvider';
    private const PAYMENTS = 'Glueful\\Extensions\\Payvia\\PayviaServiceProvider';
    private const OTHER = 'tenOther0001';

    /** @var list<string> */
    private const FLAGS = [
        'tenancy.enable_step', 'tenancy.enable_failure', 'tenancy.enable_failed_from',
        'tenancy.enable_pending_slug', 'tenancy.enable_pending_name', 'tenancy.enabled',
        'tenancy.provisioning_tenant_uuid', 'tenancy.default_tenant_uuid', 'tenancy.schema_state',
        'tenancy.payments_guarded',
    ];

    protected static function includeTenancyExtensionOnEngineBoot(): bool
    {
        return false;
    }

    protected function setUp(): void
    {
        $this->reset();
        parent::setUp();
    }

    protected function tearDown(): void
    {
        $this->removeActivationTempFiles();
        $this->reset();
        parent::tearDown();
    }

    /** @return iterable<string, array{list<string>}> */
    public static function extensionsOn(): iterable
    {
        yield 'Commerce and Payments off' => [[]];
        yield 'only Payments on' => [[self::PAYMENTS]];
        yield 'both on' => [[self::PAYMENTS, self::COMMERCE_PROVIDER]];
    }

    /** @param list<string> $on */
    #[DataProvider('extensionsOn')]
    public function testWorkspacesTurnOnWhicheverExtensionsAreOn(array $on): void
    {
        $this->unassignedProduct('from-before');
        $first = $this->bootWith($on);
        $this->confirm($first);

        $second = $this->bootWith([...$on, self::TENANCY]);
        self::assertSame(
            in_array(self::COMMERCE_PROVIDER, $on, true),
            $second->getContainer()->get(ExtensionManager::class)->hasProvider(self::COMMERCE_PROVIDER),
            'the boot has the extensions this case is about',
        );
        $status = $this->enablement($second)->finalize();

        self::assertSame(
            EnablementStep::ON,
            $status->step,
            (string) json_encode($second->getContainer()->get(FinalizationProbe::class)->report($second)),
        );
        $guard = $second->getContainer()->get(RetrofitMaintenanceGuard::class);
        $guard->refresh();
        self::assertFalse($guard->active(), 'content can be written again');

        // Every table the extensions own is under enforcement, on or off.
        $enforced = $second->getContainer()->get(TenantEnforcementProbe::class);
        foreach ($second->getContainer()->get(AdoptionContributorRegistry::class)->all() as $contributor) {
            foreach ($contributor->tables() as $table) {
                self::assertTrue($enforced->isRegistered($table), $table);
            }
        }
        // A product from before is the first workspace's, though Commerce is off.
        self::assertSame(['from-before' => $this->defaultTenant($second)], $this->productOwners());
    }

    /**
     * Commerce comes on after the site has two workspaces. Its products from before join the first one
     * before Commerce is in the enabled list, and neither workspace sees the other's.
     */
    public function testCommerceSwitchedOnLaterKeepsTheWorkspacesApart(): void
    {
        $app = $this->bootToOnWithExtensionsOff();
        $first = $this->defaultTenant($app);
        $this->unassignedProduct('from-before');

        $engine = $this->engine([], container: $app->getContainer());
        self::assertSame('prepared', $engine->prepare(
            'glueful/commerce',
            self::COMMERCE_PROVIDER,
            'test',
            'thallo.commerce',
        )['status']);
        self::assertTrue($engine->isListed(self::COMMERCE_PROVIDER));
        self::assertSame(['from-before' => $first], $this->productOwners());

        // Off and on again, now that another workspace has products of its own: nothing to move.
        $this->unassignedProduct('of-the-other', self::OTHER);
        $this->engine([], container: $app->getContainer())
            ->prepare('glueful/commerce', self::COMMERCE_PROVIDER, 'test', 'thallo.commerce');
        self::assertSame(['from-before' => $first, 'of-the-other' => self::OTHER], $this->productOwners());

        $app = $this->bootWith([self::PAYMENTS, self::COMMERCE_PROVIDER, self::TENANCY]);
        $this->pdo()->prepare('INSERT INTO tenants (uuid, slug, name, status) VALUES (?, ?, ?, ?)')
            ->execute([self::OTHER, 'other', 'Other', 'active']);
        $this->pdo()->prepare('INSERT INTO billing_plans (uuid, tenant_uuid, name, gateway, amount) '
            . "VALUES ('planFirst001', ?, 'First', 'stripe', 900), ('planOther001', ?, 'Other', 'stripe', 900)")
            ->execute([$first, self::OTHER]);
        $seen = fn (string $workspace, string $table, string $column): array =>
            $app->getContainer()->get(TenantContextRunner::class)->runAsTenant(
                $workspace,
                fn (): array => array_column($this->connectionOf($app)->table($table)->get(), $column),
            );
        self::assertSame(['from-before'], $seen($first, 'commerce_products', 'slug'));
        self::assertSame(['of-the-other'], $seen(self::OTHER, 'commerce_products', 'slug'));
        self::assertSame(['First'], $seen($first, 'billing_plans', 'name'));
        self::assertSame(['Other'], $seen(self::OTHER, 'billing_plans', 'name'));
    }

    /** With Commerce off its tables are under enforcement too, for whatever still reads them. */
    public function testTheTablesOfAnExtensionThatIsOffAreKeptApart(): void
    {
        $app = $this->bootToOnWithExtensionsOff();
        $this->unassignedProduct('of-the-other', self::OTHER);

        $seen = $app->getContainer()->get(TenantContextRunner::class)->runAsTenant(
            $this->defaultTenant($app),
            static fn (): array => $app->getContainer()->get(Connection::class)->table('commerce_products')->get(),
        );

        self::assertSame([], $seen);
    }

    /**
     * A store that works must not be locked out: rows on both sides cannot be merged, so Commerce is on
     * as before, nothing moves, and it is said. Each case is one way to get there.
     *
     * @return iterable<string, array{list<array{string, string}>, list<string>}>
     */
    public static function rowsOnBothSides(): iterable
    {
        yield 'stock locations in the first workspace too' => [[], ['', 'first']];
        yield 'a product with the same address there' => [[['from-before', 'first']], []];
        yield 'products in another workspace' => [[['of-the-other', self::OTHER]], []];
    }

    /**
     * @param list<array{string, string}> $products
     * @param list<string> $locations
     */
    #[DataProvider('rowsOnBothSides')]
    public function testCommerceIsOnAndSaysWhatCouldNotJoin(array $products, array $locations): void
    {
        $app = $this->bootToOnWithExtensionsOff();
        $first = $this->defaultTenant($app);
        $this->unassignedProduct('from-before');
        $this->unassignedLink();
        foreach ($products as [$slug, $owner]) {
            $this->unassignedProduct($slug, $owner === 'first' ? $first : $owner);
        }
        foreach ($locations as $n => $owner) {
            $this->pdo()->prepare('INSERT INTO commerce_stock_locations (uuid, tenant_uuid, code, name, kind, status) '
                . "VALUES (?, ?, ?, ?, 'store', 'active')")
                ->execute(["location000{$n}", $owner === '' ? '' : $first, 'main', 'Main']);
        }
        $before = $this->commerceRows();

        $engine = $this->engine([], container: $app->getContainer());
        $record = $this->switchOn('thallo.commerce', $engine, $app);

        self::assertTrue($engine->isListed(self::COMMERCE_PROVIDER));
        self::assertNull($record->error);
        self::assertStringContainsString(
            '1 product from before this site had workspaces belongs to no workspace and is not shown.',
            (string) ($record->result['notice'] ?? ''),
        );
        self::assertSame($before, $this->commerceRows(), 'nothing moved, not even the links to products');

        $section = $app->getContainer()->get(TenancyDiagnostics::class)->report()['sections']['without_workspace'];
        self::assertSame('warn', $section['status']);
        self::assertStringContainsString('1 product from before', $section['detail'][0]);
    }

    /** The admin switches it on from inside a workspace, and that workspace alone is what its queries see. */
    public function testCommerceSwitchedOnFromInsideAWorkspaceAdoptsToo(): void
    {
        $app = $this->bootToOnWithExtensionsOff();
        $first = $this->defaultTenant($app);
        $this->unassignedProduct('from-before');
        $this->pdo()->prepare('INSERT INTO tenants (uuid, slug, name, status) VALUES (?, ?, ?, ?)')
            ->execute([self::OTHER, 'other', 'Other', 'active']);

        foreach ([self::OTHER, $first] as $workspace) {
            $this->unassignedProduct("before-{$workspace}");
            $app->getContainer()->get(TenantContextRunner::class)->runAsTenant(
                $workspace,
                static fn () => $app->getContainer()->get(LateAdoption::class)->adopt('thallo.commerce'),
            );
            self::assertSame([$first], array_values(array_unique($this->productOwners())));
        }
    }

    /** The enabled list can arrive with the code: what is missing decides, not the list. */
    public function testAnEngineListedByADeployIsAdoptedToo(): void
    {
        $app = $this->bootToOnWithExtensionsOff();
        $this->unassignedProduct('from-before');
        $this->unguardPayments($app);

        $this->switchOn('thallo.commerce', $this->engine(container: $app->getContainer()), $app);
        $this->switchOn('thallo.payments', $this->engine([self::PAYMENTS], container: $app->getContainer()), $app);

        self::assertSame(['from-before' => $this->defaultTenant($app)], $this->productOwners());
        self::assertSame('1', $app->getContainer()->get(SystemFlags::class)->get('tenancy.payments_guarded'));
        self::assertSame([], $app->getContainer()->get(LateAdoption::class)->unfinished());
    }

    /** Anything unexpected: off, with the reason, nothing moved; and it works once the cause is gone. */
    public function testAnUnexpectedFailureLeavesCommerceOffAndCanBeTriedAgain(): void
    {
        $app = $this->bootToOnWithExtensionsOff();
        $this->unassignedProduct('from-before');
        $this->unassignedLink();
        $this->refuseUpdatesOf('commerce_products', 'P0001');
        $before = $this->commerceRows();
        $engine = $this->engine([], container: $app->getContainer());

        $record = $this->switchOn('thallo.commerce', $engine, $app);

        self::assertSame(ActivationStatus::FAILED, $record->status);
        self::assertStringContainsString('it stays off and no row was changed', (string) $record->error);
        self::assertStringContainsString('refused by the test', (string) $record->error);
        self::assertFalse($engine->isListed(self::COMMERCE_PROVIDER));
        self::assertSame($before, $this->commerceRows());

        $this->pdo()->exec('DROP TRIGGER refuse_updates ON commerce_products');
        $record = $this->switchOn('thallo.commerce', $engine, $app);
        self::assertNull($record->error);
        self::assertTrue($engine->isListed(self::COMMERCE_PROVIDER));
        self::assertSame(['from-before' => $this->defaultTenant($app)], $this->productOwners());
    }

    /** @return iterable<string, array{string, class-string}> */
    public static function runningEngines(): iterable
    {
        yield 'Payments, while a backup reads its tables' => ['thallo.payments', self::PAYMENTS];
        yield 'Commerce, whose rows the database refuses to move' => ['thallo.commerce', self::COMMERCE_PROVIDER];
    }

    /** Switching on what is on already must not take it from a site that uses it. */
    #[DataProvider('runningEngines')]
    public function testWhatIsOnAlreadyStaysOnWhenItsTablesCannotBePrepared(string $capability, string $provider): void
    {
        $this->bootToOnWithExtensionsOff();
        $app = $this->bootWith([self::TENANCY, $provider]);
        $this->unguardPayments($app);
        $this->unassignedProduct('from-before');
        $states = $app->getContainer()->get(CapabilityStateStore::class);
        $states->put($capability, true);
        $backup = $this->connectionOf($app)->newPdo();
        $backup->exec('BEGIN; LOCK TABLE billing_plans IN ACCESS SHARE MODE');
        $this->refuseUpdatesOf('commerce_products', 'P0001');
        $engine = $this->engine([$provider], container: $app->getContainer());

        $this->switchOn($capability, $engine, $app);
        $generation = $app->getContainer()->get(ActivationStore::class)->find($capability)->generation;
        $record = $this->runner($engine, $app->getContainer())->run($capability, $generation, true)->record;

        self::assertNull($record->error);
        self::assertSame(ActivationStatus::SUCCEEDED, $record->status);
        self::assertTrue($states->storedFresh($capability));
        $notice = (string) ($record->result['notice'] ?? '');
        self::assertStringContainsString('It is on as before', $notice);
        self::assertStringContainsString("php glueful thallo:capabilities:enable {$capability} again", $notice);
        self::assertStringNotContainsString('stays off', $notice);
        self::assertSame(['from-before' => ''], $this->productOwners());
        self::assertNotSame('1', $app->getContainer()->get(SystemFlags::class)->get('tenancy.payments_guarded'));

        // The same, once the cause is gone.
        $backup->exec('ROLLBACK');
        $this->pdo()->exec('DROP TRIGGER refuse_updates ON commerce_products');
        self::assertArrayNotHasKey('notice', $this->switchOn($capability, $engine, $app)->result);
    }

    /** Switched off, though a deploy lists its engine: a failure leaves it off, and says so. */
    public function testWhatIsListedButOffStaysOffWhenItsTablesCannotBePrepared(): void
    {
        $app = $this->bootToOnWithExtensionsOff();
        $this->unguardPayments($app);
        $app->getContainer()->get(CapabilityStateStore::class)->put('thallo.payments', false);
        $backup = $this->connectionOf($app)->newPdo();
        $backup->exec('BEGIN; LOCK TABLE billing_plans IN ACCESS SHARE MODE');

        $record = $this->switchOn(
            'thallo.payments',
            $this->engine([self::PAYMENTS], container: $app->getContainer()),
            $app,
        );
        $backup->exec('ROLLBACK');

        self::assertSame(ActivationStatus::FAILED, $record->status);
        self::assertStringContainsString('it stays off and no row was changed', (string) $record->error);
        self::assertFalse($app->getContainer()->get(CapabilityStateStore::class)->storedFresh('thallo.payments'));
    }

    /** Nothing may read or write the rows as a single store while they move. */
    public function testTheGateIsClosedWhileRowsMove(): void
    {
        $app = $this->bootToOnWithExtensionsOff();
        $container = $app->getContainer();
        $gate = new AdoptionGate($container->get(Connection::class));
        $contributor = new class ($gate) implements AdoptsLate {
            public ?bool $closed = null;

            public function __construct(private readonly AdoptionGate $gate)
            {
            }

            public function id(): string
            {
                return 'stub';
            }

            public function tables(): array
            {
                return [];
            }

            public function unfinished(): ?string
            {
                return 'Rows wait.';
            }

            public function closesTheGate(): bool
            {
                return true;
            }

            public function adopt(ApplicationContext $context, string $tenantUuid): void
            {
                $this->closed = $this->gate->holdsExclusive();
            }
        };
        $registry = new AdoptionContributorRegistry();
        $registry->register($contributor);
        $flags = $container->get(SystemFlags::class);

        (new LateAdoption($app, $flags, $registry, $container->get(Connection::class), $gate))->adopt('stub');

        self::assertTrue($contributor->closed);
        self::assertFalse($gate->holdsExclusive(), 'and open again after it');
    }

    /** A site that runs as a user who does not own the tables has its payments as before, and is told. */
    public function testPaymentsAreOnWhenTheDatabaseUserMayNotChangeTheTables(): void
    {
        $app = $this->bootToOnWithExtensionsOff();
        $this->unguardPayments($app);
        $this->pdo()->exec("INSERT INTO billing_plans (uuid, tenant_uuid, name, gateway, amount) "
            . "VALUES ('planNone0001', '', 'Monthly', 'stripe', 900)");
        $this->refuseUpdatesOf('billing_plans', '42501');
        $engine = $this->engine([], container: $app->getContainer());

        $record = $this->switchOn('thallo.payments', $engine, $app);

        self::assertNull($record->error);
        self::assertTrue($engine->isListed(self::PAYMENTS));
        self::assertStringContainsString('has no right to change', (string) ($record->result['notice'] ?? ''));
        self::assertNotSame('1', $app->getContainer()->get(SystemFlags::class)->get('tenancy.payments_guarded'));
        self::assertSame('', $this->pdo()->query('SELECT tenant_uuid FROM billing_plans')->fetchColumn());
    }

    /** The same for payments that clash with one the workspace has. */
    public function testPaymentsAreOnWhenTheirRowsCannotJoin(): void
    {
        $app = $this->bootToOnWithExtensionsOff();
        $this->unguardPayments($app);
        $this->pdo()->prepare("INSERT INTO billing_plans (uuid, tenant_uuid, name, gateway, amount) "
            . "VALUES ('planNone0001', '', 'Monthly', 'stripe', 900), ('planFirst001', ?, 'Monthly', 'stripe', 900)")
            ->execute([$this->defaultTenant($app)]);
        $engine = $this->engine([], container: $app->getContainer());

        $record = $this->switchOn('thallo.payments', $engine, $app);

        self::assertNull($record->error);
        self::assertTrue($engine->isListed(self::PAYMENTS));
        self::assertStringContainsString(
            '1 payment row from before this site had workspaces belongs to no workspace',
            (string) ($record->result['notice'] ?? ''),
        );
        self::assertSame(1, $this->pdo()->query("SELECT count(*) FROM billing_plans WHERE tenant_uuid = ''")
            ->fetchColumn());
    }

    /** @return iterable<string, array{string}> */
    public static function firstWorkspaceGone(): iterable
    {
        yield 'removed' => ['DELETE FROM tenants'];
        yield 'in the trash' => ["UPDATE tenants SET status = 'deleted'"];
    }

    #[DataProvider('firstWorkspaceGone')]
    public function testNothingMovesIntoAWorkspaceThatIsGone(string $sql): void
    {
        $app = $this->bootToOnWithExtensionsOff();
        $this->unassignedProduct('from-before');
        $this->pdo()->exec('DELETE FROM tenant_memberships');
        $this->pdo()->exec($sql);

        $record = $this->switchOn('thallo.commerce', $this->engine([], container: $app->getContainer()), $app);

        self::assertStringContainsString(
            'The first workspace no longer exists',
            (string) ($record->result['notice'] ?? ''),
        );
        self::assertSame(['from-before' => ''], $this->productOwners());
    }

    /** An ordinary single store: switching Commerce on must leave its products where it reads them. */
    public function testASingleStoreKeepsItsProductsWhereTheyAre(): void
    {
        $app = $this->bootWith([]);
        $this->unassignedProduct('of-the-store');
        $this->pdo()->exec("INSERT INTO tenants (uuid, slug, name, status) "
            . "VALUES ('tenFirst0001', 'main', 'Main', 'active')");
        $app->getContainer()->get(SystemFlags::class)->put('tenancy.default_tenant_uuid', 'tenFirst0001');

        $record = $this->switchOn('thallo.commerce', $this->engine([], container: $app->getContainer()), $app);

        self::assertNull($record->error);
        self::assertSame(['of-the-store' => ''], $this->productOwners());
        self::assertSame([], $app->getContainer()->get(LateAdoption::class)->unfinished());
    }

    /** Another process may have turned workspaces on since this one read the flags. */
    public function testAdoptionReadsTheFlagsAsTheyAreNow(): void
    {
        $this->confirm($this->bootWith([]));
        $app = $this->bootWith([self::TENANCY]);
        $flags = $app->getContainer()->get(SystemFlags::class);
        $first = $this->defaultTenant($app);
        $this->unassignedProduct('from-before');
        $flags->put('tenancy.schema_state', 'none');
        self::assertSame('none', $flags->schemaState());
        $this->pdo()->exec("UPDATE thallo_system_flags SET value = 'widened' WHERE key = 'tenancy.schema_state'");

        $app->getContainer()->get(LateAdoption::class)->adopt('thallo.commerce');

        self::assertSame(['from-before' => $first], $this->productOwners());
    }

    /** As on a site where Commerce has never been on: none of its own tables is there. */
    public function testCommerceThatWasNeverOnHasNothingToAdopt(): void
    {
        $pdo = $this->pdo();
        $tables = $pdo->query("SELECT tablename FROM pg_tables WHERE schemaname = current_schema() "
            . "AND tablename LIKE 'commerce\\_%'")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertContains('commerce_products', $tables);
        $pdo->exec('CREATE SCHEMA put_away');
        foreach ($tables as $table) {
            $pdo->exec("ALTER TABLE {$table} SET SCHEMA put_away");
        }
        try {
            $app = $this->bootToOnWithExtensionsOff();
            $late = $app->getContainer()->get(LateAdoption::class);
            self::assertNull($late->adopt('thallo.commerce'));
            self::assertSame([], $late->unfinished());
        } finally {
            foreach ($tables as $table) {
                $this->pdo()->exec("ALTER TABLE put_away.{$table} SET SCHEMA public");
            }
            $this->pdo()->exec('DROP SCHEMA put_away');
        }
    }

    /** With workspaces off a contributor brings no table under enforcement: a single store has no workspace. */
    public function testWithWorkspacesOffAContributorEnforcesNothing(): void
    {
        $container = $this->bootWith([self::TENANCY])->getContainer();

        $contributors = $container->get(AdoptionContributorRegistry::class)->all();
        $tables = array_merge(...array_map(static fn (AdoptionContributor $c): array => $c->tables(), $contributors));
        foreach (['commerce_products', 'billing_plans'] as $table) {
            self::assertContains($table, $tables);
            self::assertFalse($container->get(TenantEnforcementProbe::class)->isRegistered($table), $table);
        }
    }

    /** A store that is switched off must not keep the site from its workspaces, as it did not before. */
    public function testRowsThatCannotJoinDoNotStopTheFlipWhileCommerceIsOff(): void
    {
        $this->unassignedProduct('from-before');
        $this->unassignedProduct('of-the-other', self::OTHER);

        $app = $this->bootToOnWithExtensionsOff();

        self::assertSame(['from-before' => '', 'of-the-other' => self::OTHER], $this->productOwners());
        self::assertStringContainsString(
            '1 product from before',
            $app->getContainer()->get(LateAdoption::class)->unfinished()[0] ?? '',
        );
    }

    /** As the docs say of every site with workspaces: the database refuses a payment without one. */
    public function testPaymentsSwitchedOnLaterRefuseARowWithNoWorkspace(): void
    {
        $app = $this->bootToOnWithExtensionsOff();
        $this->unguardPayments($app);

        $this->engine([], container: $app->getContainer())
            ->prepare('glueful/payvia', self::PAYMENTS, 'test', 'thallo.payments');

        self::assertSame('1', $app->getContainer()->get(SystemFlags::class)->get('tenancy.payments_guarded'));
        $this->expectException(\PDOException::class);
        $this->pdo()->exec("INSERT INTO billing_plans (uuid, tenant_uuid, name, gateway, amount) "
            . "VALUES ('planNone0001', '', 'Monthly', 'stripe', 900)");
    }

    /** Between the confirm and the next process there is nothing wrong to report; after it, nothing is missing. */
    public function testTheWaitForTheNextProcessIsNotReportedAsAFault(): void
    {
        $first = $this->bootWith([]);
        $service = $this->enablement($first);
        $service->begin();
        $service->begin();

        self::assertSame([], $service->confirm('main', 'Main', 'user00000001')->waitingFor);
        // Another process that still has not got the extension says so.
        self::assertSame(['extension'], array_column($this->enablement($first)->status()->waitingFor, 'code'));
        self::assertSame([], $this->enablement($this->bootWith([self::TENANCY]))->status()->waitingFor);
    }

    /** A table that nothing registers is named, with what to do, in place of a silent `reloading`. */
    public function testWhatIsMissingIsNamed(): void
    {
        $app = $this->bootToOnWithExtensionsOff();
        $container = $app->getContainer();
        $registry = new AdoptionContributorRegistry();
        $registry->register(new class implements AdoptionContributor {
            public function id(): string
            {
                return 'stub';
            }

            public function tables(): array
            {
                return ['some_new_table'];
            }

            public function adopt(ApplicationContext $context, string $tenantUuid): void
            {
            }
        });
        $probe = new FinalizationProbe(
            $container->get(SystemFlags::class),
            $container->get(Connection::class),
            $container->get(TenantRuntimeReadiness::class),
            $container->get(TenantCacheSegment::class),
            $container->get(TenantContextRunner::class),
            $container->get(TenantEnforcementProbe::class),
            $container->get(BlobCreatedHook::class),
            $container->get(BlobAccessPolicy::class),
            $registry,
        );

        $waiting = $probe->waitingFor($app);
        self::assertSame(['tables'], array_column($waiting, 'code'), 'what follows from it is not repeated');
        self::assertStringContainsString('yet: some_new_table. ', $waiting[0]['message']);

        $this->pdo()->exec("UPDATE tenants SET status = 'suspended'");
        self::assertSame(['workspace', 'tables'], array_column($probe->waitingFor($app), 'code'));
    }

    private function bootToOnWithExtensionsOff(): ApplicationContext
    {
        $this->confirm($this->bootWith([]));
        $app = $this->bootWith([self::TENANCY]);
        self::assertSame(EnablementStep::ON, $this->enablement($app)->finalize()->step);

        return $app;
    }

    /** One run of the activation, as the admin and the command start it: it ends after the engine step. */
    private function switchOn(string $capability, EngineActivation $engine, ApplicationContext $app): ActivationRecord
    {
        $store = $app->getContainer()->get(ActivationStore::class);
        $store->initializeRow($capability);
        $generation = $store->startOrJoin($capability, 'test')->generation;

        return $this->runner($engine, $app->getContainer())->run($capability, $generation, false)->record;
    }

    private function unguardPayments(ApplicationContext $app): void
    {
        PaymentTenantConstraints::drop($this->connectionOf($app));
        $app->getContainer()->get(SystemFlags::class)->forget('tenancy.payments_guarded');
    }

    private function refuseUpdatesOf(string $table, string $sqlState): void
    {
        $this->pdo()->exec("CREATE OR REPLACE FUNCTION refuse_updates() RETURNS trigger LANGUAGE plpgsql AS "
            . "\$\$ BEGIN RAISE EXCEPTION 'refused by the test' USING ERRCODE = '{$sqlState}'; END \$\$");
        $this->pdo()->exec("CREATE TRIGGER refuse_updates BEFORE UPDATE ON {$table} "
            . 'FOR EACH ROW EXECUTE FUNCTION refuse_updates()');
    }

    private function unassignedLink(): void
    {
        $this->pdo()->exec("INSERT INTO thallo_commerce_product_slugs (tenant_uuid, slug, product_uuid) "
            . "VALUES ('', 'from-before', 'prodBefore01')");
    }

    /** @return array<string, list<array<string, mixed>>> every row that could have moved, with its owner */
    private function commerceRows(): array
    {
        $rows = [];
        foreach (['commerce_products', 'commerce_stock_locations', 'thallo_commerce_product_slugs'] as $table) {
            $rows[$table] = $this->pdo()->query("SELECT * FROM {$table} ORDER BY id")->fetchAll(\PDO::FETCH_ASSOC);
        }

        return $rows;
    }

    private function connectionOf(ApplicationContext $app): Connection
    {
        return $app->getContainer()->get(Connection::class);
    }

    /** @param list<string> $on */
    private function bootWith(array $on): ApplicationContext
    {
        self::resetTenancyGlobals();
        self::resetSharedRepositoryConnection();
        /** @var array<string, mixed> $base */
        $base = require dirname(__DIR__, 3) . '/config/extensions.php';
        $base['enabled'] = [...array_values(array_diff($base['enabled'], [self::TENANCY])), ...$on];

        return self::bootAppWithConfigOverride('extensions', $base);
    }

    private function confirm(ApplicationContext $app): void
    {
        $service = $this->enablement($app);
        self::assertSame(EnablementStep::MIGRATING_EXTENSION, $service->begin()->step);
        self::assertSame(EnablementStep::AWAITING_CONFIRM, $service->begin()->step);
        $status = $service->confirm('main', 'Main', 'user00000001');
        self::assertSame(EnablementStep::RELOADING, $status->step, (string) $status->failure);
    }

    private function enablement(ApplicationContext $app): TenancyEnablement
    {
        $container = $app->getContainer();

        return new TenancyEnablement(
            $app,
            $container->get(EnablementStore::class),
            $container->get(EnablementLock::class),
            $container->get(SystemFlags::class),
            new RecordingExtensionActivation(),
            $container->get(FinalizationProbe::class),
            $container->get(TenantRuntimeReadiness::class),
            $container->get(RetrofitMaintenanceGuard::class),
            $container->get(CacheTransition::class),
            $container->get(Connection::class),
            null,
            null,
            null,
            $container->get(AdoptionContributorRegistry::class),
        );
    }

    private function defaultTenant(ApplicationContext $app): string
    {
        return (string) $app->getContainer()->get(SystemFlags::class)->defaultTenantUuid();
    }

    private function unassignedProduct(string $slug, string $tenant = ''): void
    {
        $this->pdo()->prepare('INSERT INTO commerce_products (uuid, tenant_uuid, slug, name) VALUES (?, ?, ?, ?)')
            ->execute([substr(md5($slug . $tenant), 0, 12), $tenant, $slug, $slug]);
    }

    /** @return array<string, string> slug => workspace */
    private function productOwners(): array
    {
        return $this->pdo()->query('SELECT slug, tenant_uuid FROM commerce_products ORDER BY slug')
            ->fetchAll(\PDO::FETCH_KEY_PAIR);
    }

    private function pdo(): \PDO
    {
        $app = self::$engineApp;
        self::assertNotNull($app);

        return $app->getContainer()->get(Connection::class)->getPDO();
    }

    private function reset(): void
    {
        $app = self::$engineApp;
        if ($app === null) {
            return;
        }
        $app->getContainer()->get(RetrofitMaintenanceGuard::class)->end();
        foreach (self::FLAGS as $flag) {
            $app->getContainer()->get(SystemFlags::class)->forget($flag);
        }
        CapabilityBaseline::restore($this->pdo());
        PaymentTenantConstraints::drop($app->getContainer()->get(Connection::class));
        $this->pdo()->exec('DELETE FROM tenant_memberships');
        $this->pdo()->exec('DELETE FROM tenants');
        $this->pdo()->exec('DELETE FROM commerce_products');
        $this->pdo()->exec('DELETE FROM billing_plans');
        $this->pdo()->exec('DELETE FROM commerce_stock_locations');
        $this->pdo()->exec('DELETE FROM thallo_commerce_product_slugs');
        $this->pdo()->exec('DELETE FROM capability_activations');
        $this->pdo()->exec('DROP FUNCTION IF EXISTS refuse_updates() CASCADE');
    }
}
