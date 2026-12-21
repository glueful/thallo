<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Setup;

use Glueful\Bootstrap\ApplicationContext;
use Glueful\Database\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Thallo\Contracts\Settings\SampleDatabaseSettings;
use Thallo\Core\Capabilities\CapabilityStateSnapshot;
use Thallo\Core\Providers\CoreServiceProvider;
use Thallo\Tenancy\System\SystemFlags;

/**
 * `composer create-project` copies .env.example to .env and runs `extensions:cache` before anyone
 * could have named a database. Until then there is no stored state to read, so what reads it at boot
 * takes the defaults. A database that was named and does not answer is an outage, never "off".
 */
final class SampleDatabaseSettingsTest extends TestCase
{
    public const ASKED = 'the database was asked';

    /** @return iterable<string, array{string, string, string, bool}> */
    public static function settings(): iterable
    {
        yield 'the untouched sample' => ['pgsql', 'your_database_name', 'your_database_user', true];
        yield 'only the database filled in' => ['pgsql', 'thallo', 'your_database_user', true];
        yield 'only the user filled in' => ['pgsql', 'your_database_name', 'thallo_user', true];
        yield 'real settings' => ['pgsql', 'thallo', 'thallo_user', false];
        yield 'another engine' => ['sqlite', 'your_database_name', 'your_database_user', false];
    }

    #[DataProvider('settings')]
    public function testOnlyTheSamplesOwnNamesCount(string $engine, string $db, string $user, bool $expected): void
    {
        self::assertSame($expected, SampleDatabaseSettings::inUse($this->context($engine, $db, $user)));
    }

    public function testTheNamesAreTheOnesTheSkeletonShips(): void
    {
        $sample = (string) file_get_contents(dirname(__DIR__, 3) . '/skeleton/.env.example');

        self::assertStringContainsString("\nDB_PGSQL_DATABASE=" . SampleDatabaseSettings::DATABASE . "\n", $sample);
        self::assertStringContainsString("\nDB_PGSQL_USERNAME=" . SampleDatabaseSettings::USERNAME . "\n", $sample);
        self::assertStringContainsString("\nDB_PGSQL_PASSWORD=" . SampleDatabaseSettings::PASSWORD . "\n", $sample);
    }

    public function testSystemFlagsAreOffWithTheSampleSettings(): void
    {
        $flags = new SystemFlags($this->context('pgsql', 'your_database_name', 'your_database_user'));

        self::assertFalse($flags->tenancyEnabled());
        self::assertNull($flags->get('tenancy.public_origin.revision'));
    }

    public function testSystemFlagsAskTheDatabaseOnceOneIsNamed(): void
    {
        $context = $this->context('pgsql', 'your_database_name', 'your_database_user');
        $flags = new SystemFlags($context);
        self::assertNull($flags->get('anything'));

        // What provision does while the process runs on: the real settings replace the sample's.
        $context->overrideConfig('database.pgsql', $this->pgsql('thallo', 'thallo_user'));
        $context->clearConfigCache();

        $this->expectExceptionMessage(self::ASKED);
        $flags->get('anything');
    }

    public function testAnUnreachableDatabaseIsNotReadAsOff(): void
    {
        $flags = new SystemFlags($this->context('pgsql', 'thallo', 'thallo_user'));

        $this->expectExceptionMessage(self::ASKED);
        $flags->tenancyEnabled();
    }

    public function testCapabilitiesHaveNoStoredStateWithTheSampleSettings(): void
    {
        $context = $this->context('pgsql', 'your_database_name', 'your_database_user');

        $snapshot = CoreServiceProvider::makeCapabilityStateSnapshot($context->getContainer());

        self::assertFalse($snapshot->available);
        self::assertSame(CapabilityStateSnapshot::UNAVAILABLE, $snapshot->version);
    }

    public function testCapabilitiesAskTheDatabaseOnceOneIsNamed(): void
    {
        $context = $this->context('pgsql', 'thallo', 'thallo_user');

        $this->expectExceptionMessage(self::ASKED);
        CoreServiceProvider::makeCapabilityStateSnapshot($context->getContainer());
    }

    /** A context with these settings, whose container has no database but says it was asked for one. */
    private function context(string $engine, string $database, string $username): ApplicationContext
    {
        $context = new ApplicationContext(sys_get_temp_dir());
        $context->overrideConfig('database', [
            'engine' => $engine,
            'pgsql' => $this->pgsql($database, $username),
        ]);
        $context->setContainer(new class ($context) implements ContainerInterface {
            public function __construct(private readonly ApplicationContext $context)
            {
            }

            public function get(string $id): mixed
            {
                return $id === ApplicationContext::class
                    ? $this->context
                    : throw new \RuntimeException(SampleDatabaseSettingsTest::ASKED);
            }

            public function has(string $id): bool
            {
                return in_array($id, [ApplicationContext::class, Connection::class], true);
            }
        });

        return $context;
    }

    /** @return array{db: string, user: string, pass: string} */
    private function pgsql(string $database, string $username): array
    {
        return ['db' => $database, 'user' => $username, 'pass' => 'x'];
    }
}
