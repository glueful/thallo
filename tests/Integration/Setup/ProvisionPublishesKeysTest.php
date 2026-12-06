<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Setup;

use Glueful\Installer\DatabaseConfig;
use Glueful\Installer\InstallOptions;
use Thallo\Core\Setup\Console\ProvisionCommand;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\FakeProvisionInstaller;

/**
 * On a fresh install the installer generates APP_KEY, TOKEN_SALT and JWT_KEY into .env while
 * provision is running, and the framework Installer publishes only the database settings to the
 * running process. Provision's later steps sign what they store with APP_KEY (the docs sync's
 * scheduled jobs), so they must see the keys just written: rows stored unsigned were refused by
 * every later scheduler run ("missing its HMAC signature").
 */
final class ProvisionPublishesKeysTest extends AppTestCase
{
    private const KEYS = ['APP_KEY', 'TOKEN_SALT', 'JWT_KEY'];

    private string $basePath = '';

    /** @var array<string, array{env: mixed, server: mixed, getenv: string|false}> */
    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->basePath = sys_get_temp_dir() . '/thallo-provision-keys-' . bin2hex(random_bytes(4));
        mkdir($this->basePath);
        foreach (self::KEYS as $key) {
            $this->saved[$key] = ['env' => $_ENV[$key] ?? null, 'server' => $_SERVER[$key] ?? null,
                'getenv' => getenv($key)];
            $_ENV[$key] = '';
            $_SERVER[$key] = '';
            putenv($key . '=');
        }
        $this->forgetKeyConfig();
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as $key => $was) {
            if ($was['env'] === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $was['env'];
            }
            if ($was['server'] === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $was['server'];
            }
            putenv($was['getenv'] === false ? $key : $key . '=' . $was['getenv']);
        }
        $this->forgetKeyConfig();
        @unlink($this->basePath . '/.env');
        @rmdir($this->basePath);
        parent::tearDown();
    }

    public function testTheKeysTheInstallerWroteReachTheRunningProvision(): void
    {
        $written = ['APP_KEY' => str_repeat('a', 32), 'TOKEN_SALT' => str_repeat('b', 32),
            'JWT_KEY' => str_repeat('c', 64)];
        self::assertSame('', (string) config($this->appContext(), 'app.key'), 'sanity: no key yet');

        $installer = new FakeProvisionInstaller(function () use ($written): void {
            $lines = array_map(static fn (string $k, string $v): string => "{$k}={$v}", array_keys($written), $written);
            file_put_contents($this->basePath . '/.env', implode("\n", $lines) . "\n");
        });
        $result = (new ProvisionCommand($this->container(), $this->appContext(), null, $installer))
            ->installWithAdoption($this->basePath, new InstallOptions(database: $this->target()));

        self::assertTrue($result->ok);
        foreach ($written as $key => $value) {
            self::assertSame($value, getenv($key), "{$key} in the process environment");
            self::assertSame($value, $_ENV[$key] ?? null, "{$key} in \$_ENV");
        }
        self::assertSame($written['APP_KEY'], config($this->appContext(), 'app.key'));
        self::assertSame($written['APP_KEY'], config($this->appContext(), 'encryption.key'));
    }

    public function testAKeyTheProcessAlreadyHasIsLeftAlone(): void
    {
        $_ENV['APP_KEY'] = str_repeat('z', 32);
        putenv('APP_KEY=' . str_repeat('z', 32));

        $installer = new FakeProvisionInstaller(function (): void {
            file_put_contents($this->basePath . '/.env', 'APP_KEY=' . str_repeat('a', 32) . "\n");
        });
        (new ProvisionCommand($this->container(), $this->appContext(), null, $installer))
            ->installWithAdoption($this->basePath, new InstallOptions(database: $this->target()));

        self::assertSame(str_repeat('z', 32), getenv('APP_KEY'));
    }

    /** The suite's own database: adoption captures against it, and nothing here migrates. */
    private function target(): DatabaseConfig
    {
        return new DatabaseConfig(
            'pgsql',
            (string) env('DB_PGSQL_HOST', '127.0.0.1'),
            (int) env('DB_PGSQL_PORT', '5432'),
            (string) env('DB_PGSQL_DATABASE', 'app_test'),
            (string) env('DB_PGSQL_USERNAME', 'postgres'),
            (string) env('DB_PGSQL_PASSWORD', ''),
            (string) env('DB_PGSQL_SCHEMA', 'public'),
        );
    }

    private function forgetKeyConfig(): void
    {
        foreach (['app', 'encryption', 'session'] as $config) {
            $this->appContext()->forgetConfig($config);
        }
    }
}
