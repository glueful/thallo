<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Setup;

use Thallo\Core\Setup\Doctor\Check;
use Thallo\Core\Setup\Doctor\Doctor;
use Thallo\Core\Tests\Support\ThemeFixture;
use Glueful\Installer\ConnectionTester;
use Glueful\Installer\DatabaseConfig;
use PHPUnit\Framework\TestCase;

final class DoctorTest extends TestCase
{
    /** @return array<string, Check> name => Check */
    private function byName(array $checks): array
    {
        $out = [];
        foreach ($checks as $c) {
            $out[$c->name] = $c;
        }
        return $out;
    }

    private function tempProject(bool $withEnv, bool $withExample): string
    {
        $dir = sys_get_temp_dir() . '/doctor_' . uniqid('', true);
        mkdir($dir . '/storage', 0755, true);
        if ($withEnv) {
            file_put_contents($dir . '/.env', "APP_ENV=testing\n");
        }
        if ($withExample) {
            file_put_contents($dir . '/.env.example', "APP_ENV=local\n");
        }
        return $dir;
    }

    private function tempProjectWithEnv(string $env): string
    {
        $dir = $this->tempProject(withEnv: false, withExample: true);
        file_put_contents($dir . '/.env', $env);
        return $dir;
    }

    public function testAScheduleMissingTheJobsThalloRunsOnWarnsAndNamesThem(): void
    {
        $dir = $this->tempProject(withEnv: true, withExample: true);
        mkdir($dir . '/config');
        file_put_contents($dir . '/config/schedule.php', "<?php\nreturn ['jobs' => [\n"
            . "    ['name' => 'schedules_run', 'schedule' => '* * * * *', 'handler_class' => 'X'],\n]];\n");
        $check = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql']))->preflight())['schedule'];
        self::assertSame(Check::WARN, $check->status);
        foreach (['render_availability_purge', 'search_reconcile', 'search_reconcile_full'] as $job) {
            self::assertStringContainsString($job, $check->message);
        }
        self::assertStringNotContainsString('schedules_run', $check->message);
    }

    public function testAScheduleWithEveryJobIsOkAndNoScheduleFileIsNotChecked(): void
    {
        $dir = $this->tempProject(withEnv: true, withExample: true);
        mkdir($dir . '/config');
        copy(dirname(__DIR__, 3) . '/skeleton/config/schedule.php', $dir . '/config/schedule.php');
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql']))->preflight());
        self::assertSame(Check::OK, $checks['schedule']->status);

        $bare = $this->tempProject(withEnv: true, withExample: true);
        self::assertArrayNotHasKey('schedule', $this->byName((new Doctor($bare, '8.3.0', ['pdo_pgsql']))->preflight()));
    }

    public function testDevelopmentModeWithAPublicBaseUrlWarns(): void
    {
        $dir = $this->tempProjectWithEnv("APP_ENV=development\nBASE_URL=https://thallo.dev\n");
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql']))->preflight());

        self::assertSame(Check::WARN, $checks['environment']->status);
        self::assertStringContainsString('thallo.dev', $checks['environment']->message);
        self::assertStringContainsString('APP_ENV=production', $checks['environment']->message);
    }

    public function testProductionModeWithAPublicBaseUrlIsOk(): void
    {
        $dir = $this->tempProjectWithEnv("APP_ENV=production\nBASE_URL=https://thallo.dev\n");
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql']))->preflight());

        self::assertSame(Check::OK, $checks['environment']->status);
    }

    public function testDevelopmentModeWithALocalBaseUrlIsOk(): void
    {
        $dir = $this->tempProjectWithEnv("APP_ENV=development\nBASE_URL=http://localhost:8000\n");
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql']))->preflight());

        self::assertSame(Check::OK, $checks['environment']->status);
    }

    public function testEnvironmentCheckIsSkippedWithoutAnEnvFile(): void
    {
        $dir = $this->tempProject(withEnv: false, withExample: true);
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql']))->preflight());

        self::assertArrayNotHasKey('environment', $checks);
    }

    public function testPhpVersionBelowMinimumFails(): void
    {
        $dir = $this->tempProject(withEnv: true, withExample: true);
        $checks = $this->byName((new Doctor($dir, '8.2.9', ['pdo_pgsql']))->preflight());

        self::assertSame(Check::FAIL, $checks['php']->status);
    }

    public function testPhpVersionAtMinimumPasses(): void
    {
        $dir = $this->tempProject(withEnv: true, withExample: true);
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql']))->preflight());

        self::assertSame(Check::OK, $checks['php']->status);
    }

    public function testMissingPdoPgsqlExtensionFails(): void
    {
        $dir = $this->tempProject(withEnv: true, withExample: true);
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['json', 'mbstring']))->preflight());

        self::assertSame(Check::FAIL, $checks['ext:pdo_pgsql']->status);
    }

    public function testEnvTargetOkWhenEnvAbsentButExampleReadable(): void
    {
        // Fresh checkout: no .env yet. Target is writable iff root is writable AND .env.example exists.
        $dir = $this->tempProject(withEnv: false, withExample: true);
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql']))->preflight());

        self::assertSame(Check::OK, $checks['env-target']->status);
    }

    public function testEnvTargetFailsWhenEnvAndExampleBothAbsent(): void
    {
        $dir = $this->tempProject(withEnv: false, withExample: false);
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql']))->preflight());

        self::assertSame(Check::FAIL, $checks['env-target']->status);
    }

    public function testReachabilityFailsFastForUnreachableHost(): void
    {
        $dir = $this->tempProject(withEnv: true, withExample: true);
        // RFC 5737 TEST-NET-1: guaranteed unroutable, so the short connect timeout trips quickly.
        $cfg = new DatabaseConfig('pgsql', '192.0.2.1', 5432, 'thallo', 'u', 'p');
        $check = (new Doctor($dir, '8.3.0', ['pdo_pgsql']))->reachability($cfg, new ConnectionTester(null, 2));

        self::assertSame(Check::FAIL, $check->status);
        self::assertStringContainsStringIgnoringCase('connect', $check->message);
    }

    public function testKeysWarnWhenEnvAbsent(): void
    {
        $dir = $this->tempProject(withEnv: false, withExample: true);
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql']))->preflight());

        self::assertSame(Check::WARN, $checks['keys']->status);
    }

    public function testKeysWarnWhenAnyKeyMissing(): void
    {
        $dir = $this->tempProject(withEnv: false, withExample: true);
        // .env present with APP_KEY only — TOKEN_SALT and JWT_KEY missing.
        file_put_contents($dir . '/.env', "APP_KEY=abc\n");
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql']))->preflight());

        self::assertSame(Check::WARN, $checks['keys']->status);
        self::assertStringContainsString('TOKEN_SALT', $checks['keys']->message);
        self::assertStringContainsString('JWT_KEY', $checks['keys']->message);
    }

    public function testKeysOkWhenAllThreePresent(): void
    {
        $dir = $this->tempProject(withEnv: false, withExample: true);
        file_put_contents($dir . '/.env', "APP_KEY=a\nTOKEN_SALT=b\nJWT_KEY=c\n");
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql']))->preflight());

        self::assertSame(Check::OK, $checks['keys']->status);
    }

    // ── asset routing probe ────────────────────────────────────────────────────

    public function testAssetRoutingWarnsWhenTheWebServerAnswers404ForAPhpServedAsset(): void
    {
        $dir = $this->tempProjectWithEnv("APP_ENV=production\nBASE_URL=https://thallo.dev\n");
        $probed = [];
        $doctor = new Doctor($dir, '8.3.0', ['pdo_pgsql'], static function (string $url) use (&$probed): ?int {
            $probed[] = $url;
            return str_ends_with($url, '/admin/') ? 200 : 404;
        });

        $check = $this->byName($doctor->preflight())['asset-routing'];

        self::assertSame(Check::WARN, $check->status);
        self::assertStringContainsString('/theme-assets/', $check->message);
        self::assertStringContainsString('docs/production.md', $check->message);
        self::assertSame(
            [
                'https://thallo.dev/admin/',
                'https://thallo.dev/theme-assets/site.css?t=default',
                'https://thallo.dev/v1/admin/render/templates/custom.css?theme=default',
            ],
            $probed,
        );
    }

    public function testApiRoutingWarnsWhenAFileShapedApiPathIsServedFromDisk(): void
    {
        // A static-file location that matches *.css takes the custom-stylesheet template path
        // before PHP sees it: 404 on GET, 405 on PUT (nginx). A 401 means the request reached the
        // API (the probe is anonymous), which is the healthy answer.
        $dir = $this->tempProjectWithEnv("APP_ENV=production\nBASE_URL=https://thallo.dev\n");
        $doctor = new Doctor($dir, '8.3.0', ['pdo_pgsql'], static fn (string $url): ?int =>
            str_contains($url, '/theme-assets/') || str_ends_with($url, '/admin/') ? 200 : 404);

        $checks = $this->byName($doctor->preflight());

        self::assertSame(Check::OK, $checks['asset-routing']->status);
        self::assertSame(Check::WARN, $checks['api-routing']->status);
        self::assertStringContainsString('/v1/', $checks['api-routing']->message);
        self::assertStringContainsString('docs/production.md', $checks['api-routing']->message);

        $healthy = new Doctor($dir, '8.3.0', ['pdo_pgsql'], static fn (string $url): ?int =>
            str_contains($url, '/theme-assets/') || str_ends_with($url, '/admin/') ? 200 : 401);
        self::assertSame(Check::OK, $this->byName($healthy->preflight())['api-routing']->status);
    }

    // ── document root probe ────────────────────────────────────────────────────

    public function testAWebServerThatIsNotServingPublicWarnsWithTheFolderToPointAt(): void
    {
        // The document root is the project folder (or an empty one): `/` answers 403 (a folder
        // with no index.php), `/admin/` 404 (no admin bundle there), and nginx never reaches PHP.
        $dir = $this->tempProjectWithEnv("APP_ENV=production\nBASE_URL=https://scent.example\n");
        foreach ([403, 404] as $status) {
            $doctor = new Doctor($dir, '8.3.0', ['pdo_pgsql'], static fn (string $url): ?int => $status);

            $checks = $this->byName($doctor->preflight());

            self::assertSame(Check::WARN, $checks['document-root']->status, (string) $status);
            self::assertStringContainsString(
                "https://scent.example/admin/ answers {$status}",
                $checks['document-root']->message,
            );
            self::assertStringContainsString($dir . '/public', $checks['document-root']->message);
            // Every other path fails for the same reason: one cause, said once.
            self::assertArrayNotHasKey('asset-routing', $checks);
            self::assertArrayNotHasKey('api-routing', $checks);
        }
    }

    public function testTheDocumentRootIsOkWhenTheAdminIsServed(): void
    {
        $dir = $this->tempProjectWithEnv("APP_ENV=production\nBASE_URL=https://thallo.dev\n");
        $doctor = new Doctor($dir, '8.3.0', ['pdo_pgsql'], static fn (string $url): ?int => 200);

        self::assertSame(Check::OK, $this->byName($doctor->preflight())['document-root']->status);
    }

    public function testTheDocumentRootIsNotJudgedWithoutTheAdminOrAPublicHost(): void
    {
        // ADMIN_ENABLED=false: /admin/ is a 404 by choice, so it says nothing about the root.
        $noAdmin = $this->tempProjectWithEnv(
            "APP_ENV=production\nBASE_URL=https://thallo.dev\nADMIN_ENABLED=false\n",
        );
        $doctor = new Doctor($noAdmin, '8.3.0', ['pdo_pgsql'], static fn (string $url): ?int => 404);
        self::assertArrayNotHasKey('document-root', $this->byName($doctor->preflight()));

        $local = $this->tempProjectWithEnv("APP_ENV=development\nBASE_URL=http://localhost:8000\n");
        $doctor = new Doctor($local, '8.3.0', ['pdo_pgsql'], static fn (string $url): ?int => 404);
        self::assertArrayNotHasKey('document-root', $this->byName($doctor->preflight()));

        $unreachable = $this->tempProjectWithEnv("APP_ENV=production\nBASE_URL=https://thallo.dev\n");
        $doctor = new Doctor($unreachable, '8.3.0', ['pdo_pgsql'], static fn (string $url): ?int => null);
        self::assertArrayNotHasKey('document-root', $this->byName($doctor->preflight()));
    }

    public function testAssetRoutingIsOkWhenThePhpServedAssetIsReachable(): void
    {
        $dir = $this->tempProjectWithEnv("APP_ENV=production\nBASE_URL=https://thallo.dev\n");
        $doctor = new Doctor($dir, '8.3.0', ['pdo_pgsql'], static fn (string $url): ?int => 200);

        self::assertSame(Check::OK, $this->byName($doctor->preflight())['asset-routing']->status);
    }

    public function testAssetRoutingIsSkippedForLocalHostsAndUnreachableServers(): void
    {
        $local = $this->tempProjectWithEnv("APP_ENV=development\nBASE_URL=http://localhost:8000\n");
        $calls = 0;
        $doctor = new Doctor($local, '8.3.0', ['pdo_pgsql'], static function () use (&$calls): ?int {
            $calls++;
            return 404;
        });
        self::assertArrayNotHasKey('asset-routing', $this->byName($doctor->preflight()));
        self::assertSame(0, $calls, 'a local BASE_URL is never probed');

        $public = $this->tempProjectWithEnv("APP_ENV=production\nBASE_URL=https://thallo.dev\n");
        $doctor = new Doctor($public, '8.3.0', ['pdo_pgsql'], static fn (string $url): ?int => null);
        self::assertArrayNotHasKey('asset-routing', $this->byName($doctor->preflight()), 'unreachable => no verdict');
    }

    public function testTheShippedThemeVocabularyIsOk(): void
    {
        $dir = $this->tempProjectWithEnv("APP_ENV=production\n");
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql']))->preflight());

        self::assertSame(Check::OK, $checks['theme-vocabulary']->status);
        self::assertStringContainsString('default', $checks['theme-vocabulary']->message);
    }

    public function testAnAppThemeMappingABrandColourIsAWarning(): void
    {
        $dir = $this->tempProjectWithEnv("APP_ENV=production\nRENDER_THEME=custom\n");
        $default = dirname(__DIR__, 3) . '/packages/thallo-render/themes/default';
        $json = json_decode((string) file_get_contents($default . '/theme.json'), true);
        $json['name'] = 'custom';
        $json['vocabulary']['color.brand-2'] = '#c98a8a';
        mkdir($dir . '/themes/custom/templates', 0755, true);
        foreach ($json['stylesheets'] as $sheet) {
            @mkdir(dirname($dir . '/themes/custom/' . $sheet), 0755, true);
            file_put_contents($dir . '/themes/custom/' . $sheet, '');
        }
        file_put_contents($dir . '/themes/custom/theme.json', json_encode($json));
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql']))->preflight());

        self::assertSame(Check::WARN, $checks['theme-vocabulary']->status);
        self::assertStringContainsString('brand colours are set in Appearance', $checks['theme-vocabulary']->message);
    }

    public function testAnAppThemeWithoutAVocabularyFailsBeforeActivation(): void
    {
        $dir = $this->tempProjectWithEnv("APP_ENV=production\nRENDER_THEME=custom\n");
        mkdir($dir . '/themes/custom/templates', 0755, true);
        file_put_contents($dir . '/themes/custom/theme.json', json_encode(['name' => 'custom']));
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql']))->preflight());

        self::assertSame(Check::FAIL, $checks['theme-vocabulary']->status);
        self::assertStringContainsString('vocabulary is missing', $checks['theme-vocabulary']->message);
        self::assertStringContainsString('RENDER_THEME', $checks['theme-vocabulary']->message);
    }

    /** Both break the site as RENDER_THEME, and lose a chosen theme its place. */
    public function testAThemeTheSiteCannotServeFailsAndNamesTheProblem(): void
    {
        $bad = [
            'unknown setting `settings.sidebar`' => [['settings' => ['sidebar' => true]], ''],
            'assets/site.css:2 @import' => [[], "\n@import 'x.css';"],
        ];
        foreach ($bad as $problem => [$json, $css]) {
            $dir = $this->tempProjectWithEnv("APP_ENV=production\nRENDER_THEME=custom\n");
            $this->writeTheme($dir, $json, $css);
            foreach (['', 'custom'] as $chosen) {
                $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql'], null, $chosen))->preflight());

                self::assertSame(Check::FAIL, $checks['theme-vocabulary']->status);
                self::assertStringContainsString($problem, $checks['theme-vocabulary']->message);
                self::assertStringContainsString(
                    'php glueful render:theme:check custom',
                    $checks['theme-vocabulary']->message,
                );
                self::assertArrayNotHasKey('style-artifact', $checks);
            }
        }
    }

    public function testACssProblemIsAWarningWhileThePageCacheIsOff(): void
    {
        foreach (['false' => Check::WARN, '0' => Check::WARN, '' => Check::WARN, 'true' => Check::FAIL] as $on => $is) {
            $dir = $this->tempProjectWithEnv("RENDER_THEME=custom\nRENDER_CACHE_ENABLED={$on}\n");
            $this->writeTheme($dir, [], "@import 'x.css';");
            foreach (['', 'custom'] as $chosen) {
                $check = $this->byName(
                    (new Doctor($dir, '8.3.0', ['pdo_pgsql'], null, $chosen))->preflight(),
                )['theme-vocabulary'];

                self::assertSame($is, $check->status, "RENDER_CACHE_ENABLED={$on}");
                self::assertStringContainsString('assets/site.css:1 @import', $check->message);
            }
        }
        $dir = $this->tempProjectWithEnv("RENDER_THEME=custom\nRENDER_CACHE_ENABLED=false\n");
        $this->writeTheme($dir, ['settings' => ['sidebar' => true]], "@import 'x.css';");
        $check = $this->byName(
            (new Doctor($dir, '8.3.0', ['pdo_pgsql'], null, ''))->preflight(),
        )['theme-vocabulary'];
        self::assertSame(Check::FAIL, $check->status);
        self::assertStringContainsString('unknown setting', $check->message);
    }

    /** Provision runs the preflight without knowing the chosen theme: a site may not use this one. */
    public function testAProblemInAThemeTheSiteMayNotUseIsAWarning(): void
    {
        $bad = [
            'unknown setting `settings.sidebar`' => [['settings' => ['sidebar' => true]], ''],
            'assets/site.css:1 @import' => [[], "@import 'x.css';"],
        ];
        foreach ($bad as $problem => [$json, $css]) {
            $dir = $this->tempProjectWithEnv("RENDER_THEME=custom\n");
            $this->writeTheme($dir, $json, $css);
            $this->assertWarnsWhenUnknown($dir, $problem);
        }
        $dir = $this->tempProjectWithEnv("RENDER_THEME=custom\n");
        $this->writeTheme($dir, [], '');
        rmdir($dir . '/themes/custom/templates');
        $this->assertWarnsWhenUnknown($dir, 'templates');

        $dir = $this->tempProjectWithEnv("RENDER_THEME=custom\n");
        $this->writeTheme($dir, [], '');
        file_put_contents($dir . '/themes/custom/theme.json', ThemeFixture::json(''));
        $this->assertWarnsWhenUnknown($dir, '`name` must be a non-empty string');
    }

    private function assertWarnsWhenUnknown(string $dir, string $problem): void
    {
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql']))->preflight());

        self::assertSame(Check::WARN, $checks['theme-vocabulary']->status, $problem);
        self::assertStringContainsString($problem, $checks['theme-vocabulary']->message);
        self::assertStringContainsString('RENDER_THEME=custom', $checks['theme-vocabulary']->message);
        self::assertStringContainsString('render:theme:check custom', $checks['theme-vocabulary']->message);
        self::assertArrayHasKey('style-artifact', $checks);
    }

    public function testWhatAlwaysFailedStillFailsWhenTheThemeInUseIsNotKnown(): void
    {
        $bad = [
            'vocabulary' => ['vocabulary' => []],
            'assets/none.css' => ['stylesheets' => ['assets/none.css']],
            // The settings problem comes first in the list; the message names what stops it.
            'assets/gone.css' => ['stylesheets' => ['assets/gone.css'], 'settings' => ['sidebar' => true]],
        ];
        foreach ($bad as $problem => $json) {
            $dir = $this->tempProjectWithEnv("RENDER_THEME=custom\n");
            $this->writeTheme($dir, $json, '');
            $check = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql']))->preflight())['theme-vocabulary'];

            self::assertSame(Check::FAIL, $check->status, $problem);
            self::assertStringContainsString($problem, $check->message);
        }
        file_put_contents($dir . '/themes/custom/theme.json', '{nope');
        $check = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql']))->preflight())['theme-vocabulary'];
        self::assertSame(Check::FAIL, $check->status);
        self::assertStringContainsString('not valid JSON', $check->message);
    }

    public function testAnIdleRenderThemeWithAProblemIsAWarningBesideTheThemeInUse(): void
    {
        foreach ([['settings' => ['sidebar' => true]], ['vocabulary' => []]] as $json) {
            $dir = $this->tempProjectWithEnv("RENDER_THEME=custom\n");
            $this->writeTheme($dir, $json, '');
            $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql'], null, 'default'))->preflight());

            self::assertSame(Check::OK, $checks['theme-vocabulary']->status);
            self::assertSame(Check::WARN, $checks['theme-fallback']->status);
            self::assertStringContainsString('RENDER_THEME=custom', $checks['theme-fallback']->message);
            self::assertStringContainsString('render:theme:check custom', $checks['theme-fallback']->message);
            self::assertArrayHasKey('style-artifact', $checks);
        }
    }

    public function testRenderThemeIsInUseWhenTheChosenThemeIsBroken(): void
    {
        $dir = $this->tempProjectWithEnv("RENDER_THEME=custom\n");
        $this->writeTheme($dir, ['settings' => ['sidebar' => true]], '');
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql'], null, 'ghost'))->preflight());

        self::assertSame(Check::FAIL, $checks['theme-vocabulary']->status);
        self::assertSame(Check::FAIL, $checks['theme-fallback']->status);
    }

    public function testAHealthyFallbackHasNoRow(): void
    {
        $dir = $this->tempProjectWithEnv("RENDER_THEME=custom\n");
        $this->writeTheme($dir, [], '');
        foreach (['default', 'custom', '', null] as $chosen) {
            $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql'], null, $chosen))->preflight());
            self::assertSame(Check::OK, $checks['theme-vocabulary']->status);
            self::assertArrayNotHasKey('theme-fallback', $checks);
        }

        // A brand colour it maps is ignored, which breaks nothing.
        $json = (array) json_decode(ThemeFixture::json('custom'), true);
        $json['vocabulary']['color.brand-2'] = '#b4552f';
        file_put_contents($dir . '/themes/custom/theme.json', json_encode($json));
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql'], null, 'default'))->preflight());
        self::assertArrayNotHasKey('theme-fallback', $checks);
    }

    /** As the application reads them: comments, quotes and spaces are not part of the value. */
    public function testEnvValuesAreReadAsTheApplicationReadsThem(): void
    {
        $off = ['=false # dev', '="false" # dev', "='false'", ' = false', '=False'];
        $on = ['=true # false', '="true"', '=1 # 0'];
        foreach ([...array_fill_keys($off, Check::WARN), ...array_fill_keys($on, Check::FAIL)] as $set => $is) {
            $dir = $this->tempProjectWithEnv("RENDER_THEME=custom # ours\nRENDER_CACHE_ENABLED{$set}\n");
            $this->writeTheme($dir, [], "@import 'x.css';");
            $check = $this->byName(
                (new Doctor($dir, '8.3.0', ['pdo_pgsql'], null, ''))->preflight(),
            )['theme-vocabulary'];

            self::assertSame($is, $check->status, "RENDER_CACHE_ENABLED{$set}");
            self::assertStringContainsString('assets/site.css:1 @import', $check->message);
        }
    }

    /** @param array<string,mixed> $json */
    private function writeTheme(string $dir, array $json, string $css): void
    {
        ThemeFixture::write($dir . '/themes/custom', 'custom', $json);
        file_put_contents($dir . '/themes/custom/assets/site.css', $css);
    }

    public function testAMissingAppThemeDirectoryFails(): void
    {
        $dir = $this->tempProjectWithEnv("APP_ENV=production\nRENDER_THEME=ghost\n");
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql']))->preflight());

        self::assertSame(Check::FAIL, $checks['theme-vocabulary']->status);
        self::assertStringContainsString('themes/ghost', $checks['theme-vocabulary']->message);
    }

    public function testTheThemeChosenOnTheAppearancePageIsCheckedOverRenderTheme(): void
    {
        $dir = $this->tempProjectWithEnv("APP_ENV=production\n");
        mkdir($dir . '/themes/custom/templates', 0755, true);
        file_put_contents($dir . '/themes/custom/theme.json', json_encode(['name' => 'custom']));
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql'], null, 'custom'))->preflight());

        self::assertSame(Check::FAIL, $checks['theme-vocabulary']->status);
        self::assertStringContainsString('"custom"', $checks['theme-vocabulary']->message);
        self::assertStringContainsString('Appearance', $checks['theme-vocabulary']->message);
        self::assertStringContainsString('RENDER_THEME=default', $checks['theme-vocabulary']->message);
    }

    /** @param array<string,string> $server what the application got from outside `.env` */
    private function themeRows(
        string $dir,
        array $server = [],
        ?string $stored = null,
        ?array $workspaces = null,
        bool $updating = false,
    ): array {
        $doctor = new Doctor(
            $dir,
            '8.3.0',
            ['pdo_pgsql'],
            storedTheme: $stored,
            environment: static fn (string $key): ?string => $server[$key] ?? null,
            workspaceThemes: $workspaces,
            updating: $updating,
        );
        return $this->byName($doctor->preflight());
    }

    private function badTheme(string $dir, string $name): void
    {
        ThemeFixture::write("{$dir}/themes/{$name}", $name, ['settings' => ['sidebar' => true]]);
    }

    /** The application keeps a variable the server sets, and takes the rest from `.env`. */
    public function testTheServersEnvironmentWinsOverTheEnvFile(): void
    {
        $dir = $this->tempProjectWithEnv("RENDER_THEME=good\nRENDER_CACHE_ENABLED=true\n");
        ThemeFixture::write($dir . '/themes/good', 'good');
        $this->badTheme($dir, 'bad');
        ThemeFixture::write($dir . '/themes/css', 'css');
        file_put_contents($dir . '/themes/css/assets/site.css', "@import 'x';");

        self::assertSame(Check::OK, $this->themeRows($dir, stored: '')['theme-vocabulary']->status);
        $row = $this->themeRows($dir, ['RENDER_THEME' => 'bad'], '')['theme-vocabulary'];
        self::assertSame(Check::FAIL, $row->status);
        self::assertStringContainsString("RENDER_THEME=bad in the server's environment", $row->message);

        $css = ['RENDER_THEME' => 'css'];
        self::assertSame(Check::FAIL, $this->themeRows($dir, $css, '')['theme-vocabulary']->status);
        $off = $this->themeRows($dir, $css + ['RENDER_CACHE_ENABLED' => 'false'], '')['theme-vocabulary'];
        self::assertSame(Check::WARN, $off->status);
    }

    /** A site with a themes folder and an empty RENDER_THEME has no theme to serve. */
    public function testAnEmptyRenderThemeIsNotTheDefault(): void
    {
        foreach (['', 'null', '(empty)', 'false'] as $value) {
            $dir = $this->tempProjectWithEnv("RENDER_THEME={$value}\n");
            self::assertSame(Check::OK, $this->themeRows($dir, stored: '')['theme-vocabulary']->status);
            mkdir($dir . '/themes');

            $row = $this->themeRows($dir, stored: '')['theme-vocabulary'];
            self::assertSame(Check::FAIL, $row->status, $value);
            self::assertStringContainsString('RENDER_THEME is empty', $row->message);
            self::assertSame(Check::WARN, $this->themeRows($dir)['theme-vocabulary']->status);
        }
    }

    /** An update went through before the doctor read the server's environment, and still does. */
    public function testAnUpdateDoesNotStopOnWhatOnlyTheServersEnvironmentNames(): void
    {
        $dir = $this->tempProjectWithEnv("RENDER_THEME=good\n");
        ThemeFixture::write($dir . '/themes/good', 'good');
        ThemeFixture::write($dir . '/themes/broken', 'broken', ['vocabulary' => []]);
        $server = ['RENDER_THEME' => 'broken'];

        self::assertSame(Check::FAIL, $this->themeRows($dir, $server)['theme-vocabulary']->status);
        $row = $this->themeRows($dir, $server, updating: true)['theme-vocabulary'];
        self::assertSame(Check::WARN, $row->status);
        self::assertStringContainsString('"broken"', $row->message);

        // What stopped one before still does.
        file_put_contents($dir . '/.env', "RENDER_THEME=broken\n");
        self::assertSame(Check::FAIL, $this->themeRows($dir, updating: true)['theme-vocabulary']->status);
        $other = $this->themeRows($dir, ['RENDER_THEME' => 'ghost'], updating: true)['theme-vocabulary'];
        self::assertSame(Check::FAIL, $other->status);
        $good = $this->themeRows($dir, ['RENDER_THEME' => 'good'], updating: true)['theme-vocabulary'];
        self::assertSame(Check::OK, $good->status);
    }

    /** ThemeLocator serves the default theme when RENDER_THEME's folder is not there. */
    public function testWithNoRenderThemeFolderTheSiteFallsBackToTheDefaultTheme(): void
    {
        $dir = $this->tempProjectWithEnv("RENDER_THEME=ghost\n");
        $this->badTheme($dir, 'bad');
        ThemeFixture::write($dir . '/themes/good', 'good');

        $rows = $this->themeRows($dir, stored: 'bad');
        self::assertSame(Check::FAIL, $rows['theme-vocabulary']->status);
        self::assertStringContainsString('the site serves the default theme', $rows['theme-vocabulary']->message);
        self::assertStringNotContainsString('serves RENDER_THEME', $rows['theme-vocabulary']->message);
        self::assertSame(Check::WARN, $rows['theme-fallback']->status);
        self::assertStringContainsString('themes/ghost', $rows['theme-fallback']->message);
        self::assertStringContainsString('the site is on the default theme', $rows['theme-fallback']->message);

        $idle = $this->themeRows($dir, stored: 'good')['theme-fallback'];
        self::assertSame(Check::WARN, $idle->status);
        self::assertStringContainsString('falls back to the default theme', $idle->message);

        // A folder that is there and broken is served, and fails.
        mkdir($dir . '/themes/ghost');
        self::assertSame(Check::FAIL, $this->themeRows($dir, stored: 'bad')['theme-fallback']->status);
    }

    public function testWithWorkspacesOnABrokenRenderThemeFailsOnlyWhenOneUsesIt(): void
    {
        $themes = ['bad' => ['settings' => ['sidebar' => true]], 'broken' => ['vocabulary' => []]];
        foreach ($themes as $name => $json) {
            $dir = $this->tempProjectWithEnv("RENDER_THEME={$name}\n");
            ThemeFixture::write("{$dir}/themes/{$name}", $name, $json);
            $this->badTheme($dir, 'worse');
            ThemeFixture::write($dir . '/themes/good', 'good');

            $idle = $this->themeRows($dir, workspaces: ['good', 'default'])['theme-vocabulary'];
            self::assertSame(Check::WARN, $idle->status);
            self::assertStringContainsString('No workspace uses it', $idle->message);
            self::assertStringContainsString("render:theme:check {$name}", $idle->message);

            // None chosen, the same one chosen, and one chosen that no longer loads.
            foreach (['', $name, 'worse'] as $chosen) {
                $used = $this->themeRows($dir, workspaces: ['good', $chosen])['theme-vocabulary'];
                self::assertSame(Check::FAIL, $used->status, $chosen);
                self::assertStringContainsString('used by 1 workspace', $used->message);
            }
        }
        // With nothing read of them, what it always said.
        self::assertSame(Check::FAIL, $this->themeRows($dir)['theme-vocabulary']->status);
        $good = $this->tempProjectWithEnv("RENDER_THEME=default\n");
        self::assertSame(Check::OK, $this->themeRows($good, workspaces: ['', 'x'])['theme-vocabulary']->status);
    }

    public function testAMissingAppearanceThemeSaysTheSiteFallsBack(): void
    {
        $dir = $this->tempProjectWithEnv("APP_ENV=production\n");
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql'], null, 'ghost'))->preflight());

        self::assertSame(Check::FAIL, $checks['theme-vocabulary']->status);
        self::assertStringContainsString('themes/ghost', $checks['theme-vocabulary']->message);
        self::assertStringContainsString('Appearance', $checks['theme-vocabulary']->message);
    }

    public function testAnUnsafeAppearanceThemeNameIsRefusedWithoutTouchingThePath(): void
    {
        $dir = $this->tempProjectWithEnv("APP_ENV=production\n");
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql'], null, '../etc'))->preflight());

        self::assertSame(Check::FAIL, $checks['theme-vocabulary']->status);
        self::assertStringContainsString('not a valid theme name', $checks['theme-vocabulary']->message);
    }

    public function testAValidAppearanceThemeIsOkAndNamesItsSource(): void
    {
        $dir = $this->tempProjectWithEnv("APP_ENV=production\nRENDER_THEME=ghost\n");
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql'], null, 'default'))->preflight());

        self::assertSame(Check::OK, $checks['theme-vocabulary']->status);
        self::assertStringContainsString('Appearance', $checks['theme-vocabulary']->message);
    }

    public function testNoStoredChoiceFallsBackToRenderTheme(): void
    {
        $dir = $this->tempProjectWithEnv("APP_ENV=production\nRENDER_THEME=ghost\n");
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql'], null, ''))->preflight());

        self::assertSame(Check::FAIL, $checks['theme-vocabulary']->status);
        self::assertStringContainsString('RENDER_THEME=ghost', $checks['theme-vocabulary']->message);
    }

    public function testTheStyleArtifactCheckWarnsUntilProvisionCompilesIt(): void
    {
        $dir = $this->tempProjectWithEnv("APP_ENV=production\n");
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql']))->preflight());
        self::assertSame(Check::WARN, $checks['style-artifact']->status);
        self::assertStringContainsString('thallo:provision', $checks['style-artifact']->message);

        $json = json_decode((string) file_get_contents(
            dirname(__DIR__, 3) . '/packages/thallo-render/themes/default/theme.json',
        ), true);
        $hash = \Thallo\Render\Style\StyleCompiler::hash(\Thallo\Render\Style\ThemeVocabulary::fromThemeJson(
            $json,
            dirname(__DIR__, 3) . '/packages/thallo-render/themes/default',
        ));
        mkdir($dir . '/storage/cache/style', 0755, true);
        file_put_contents($dir . '/storage/cache/style/settings-' . $hash . '.css', '@layer settings {}');
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql']))->preflight());
        self::assertSame(Check::OK, $checks['style-artifact']->status);
        self::assertStringContainsString('settings-' . $hash . '.css', $checks['style-artifact']->message);
    }

    public function testTheStyleArtifactCheckIsSkippedWhenTheVocabularyIsBroken(): void
    {
        $dir = $this->tempProjectWithEnv("APP_ENV=production\nRENDER_THEME=custom\n");
        mkdir($dir . '/themes/custom/templates', 0755, true);
        file_put_contents($dir . '/themes/custom/theme.json', json_encode(['name' => 'custom']));
        $checks = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql']))->preflight());
        self::assertArrayNotHasKey('style-artifact', $checks, 'the vocabulary failure is the verdict');
    }

    public function testALogFileUnderTheWebRootWarnsAndSaysWhatToDelete(): void
    {
        // A relative LOG_FILE_PATH once wrote request logs into public/storage/logs/, which the web
        // server serves. The config no longer does it; a site that already has such files must
        // be told, because nothing else will remove them.
        $dir = $this->tempProject(withEnv: true, withExample: true);
        $clean = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql']))->preflight());
        self::assertSame(Check::OK, $clean['log-exposure']->status);

        mkdir($dir . '/public/storage/logs', 0755, true);
        file_put_contents($dir . '/public/storage/logs/framework.log', 'x');
        $exposed = $this->byName((new Doctor($dir, '8.3.0', ['pdo_pgsql']))->preflight());
        self::assertSame(Check::WARN, $exposed['log-exposure']->status);
        self::assertStringContainsString('public/storage/logs/framework.log', $exposed['log-exposure']->message);
        self::assertStringContainsString('LOG_FILE_PATH', $exposed['log-exposure']->message);
    }
}
