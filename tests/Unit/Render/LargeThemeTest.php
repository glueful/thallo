<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Thallo\Core\Tests\Support\ThemeFixture;

/** Provision and the Appearance page check every theme, so one with a lot of CSS must not end them. */
final class LargeThemeTest extends TestCase
{
    private string $project;

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/large_theme_' . bin2hex(random_bytes(4));
        ThemeFixture::write($this->project . '/themes/large', 'large');
        mkdir($this->project . '/storage');
        file_put_contents($this->project . '/.env', "RENDER_THEME=large\n");
        file_put_contents(
            $this->project . '/themes/large/assets/site.css',
            str_repeat(".a{color:red}\n.thallo-block{width:1px}\n", 128_000),
        );
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->project));
    }

    public function testFiveMegabytesOfCssIsCheckedWithin128Megabytes(): void
    {
        $asked = [
            'the check' => 'count((new \Thallo\Render\Themes\Check\ThemeLoadCheck())->problems($theme))',
            'the gallery' => 'count((new \Thallo\Render\Themes\ThemeGallery(dirname($theme), $pack, '
                . 'new \Thallo\Render\RenderThemeValidator(dirname($theme))))->cards())',
            'the doctor' => 'implode(array_map(fn ($c) => $c->name === "theme-vocabulary" ? $c->status : "", '
                . '(new \Thallo\Core\Setup\Doctor\Doctor(dirname($theme, 2), "8.3.0", ["pdo_pgsql"]))->preflight()))',
        ];
        $root = dirname(__DIR__, 3);
        $said = [];
        foreach ($asked as $who => $code) {
            $process = new Process([
                PHP_BINARY, '-d', 'memory_limit=128M', '-d', 'pcre.jit=0', '-d', 'display_errors=stderr', '-r',
                'require ' . var_export($root . '/vendor/autoload.php', true) . ';'
                    . '$theme = ' . var_export($this->project . '/themes/large', true) . ';'
                    . '$pack = ' . var_export($root . '/packages/thallo-render/themes', true) . ';'
                    . "echo {$code};",
            ], timeout: 30);
            $process->run();
            $said[$who] = $process->getOutput() . substr($process->getErrorOutput(), 0, 200);
        }

        self::assertSame(['the check' => '0', 'the gallery' => '2', 'the doctor' => 'ok'], $said);
    }
}
