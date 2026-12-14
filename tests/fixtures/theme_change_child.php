<?php

/**
 * A second process that changes the site's themes, or chooses one. It prints each step as it is done, and
 * waits at one of them to be told to go on, or to be killed.
 *
 *   install|duplicate|replace|restore|delete
 *           <token> <user> <live: 0|1> <small default theme's folder> <wait at> [no-lock] [disk]
 *                       confirms a review; prints `done`, or why it was refused. The last is what is
 *                       different about the disk (theme_disk_faults.php)
 *   clone <name>        copies the shipped theme with the command, and prints what it says and its exit code
 *   check <zip> <how>   checks a zip with the command, and prints `unpacked` when it is; how it ends then is
 *                       `well`, `memory` (a fatal error) or the number of a signal it gets
 *   command <wait> <name> <arguments>...
 *                       runs the command as a terminal does, with this process's input. With `signal` for
 *                       <wait> it gets SIGINT when its change has been recorded
 *   choose <theme>      holds the lock on theme changes shared, as whoever chooses a theme does; then
 *                       waits, and chooses it
 *   visit               keeps asking for the home page, as a worker that serves one visitor after another, and
 *                       then for the script and the styles that page links; prints `visited` after the first,
 *                       and at the end how many times the four were not of one version
 *   ask <theme>         says it is ready and waits; then chooses it with the admin's own controller, and
 *                       prints the status it answers
 */

declare(strict_types=1);

use Glueful\Application as SiteApplication;
use Glueful\Bootstrap\ApplicationContext;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\StreamOutput;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Contracts\Themes\ThemeChangeLockUnavailable;
use Thallo\Core\Http\Controllers\GeneralSettingsController;
use Thallo\Core\Http\DTOs\UpdateGeneralSettingsData;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Support\ThemeChangeServices;
use Thallo\Render\Console\ThemeCheckCommand;
use Thallo\Render\Console\ThemeCloneCommand;
use Thallo\Render\Console\ThemeDeleteCommand;
use Thallo\Render\Console\ThemeInstallCommand;
use Thallo\Render\Console\ThemeReplaceCommand;
use Thallo\Render\Console\ThemeRestoreCommand;
use Thallo\Render\Themes\Archive\ThemeArchiveReader;
use Thallo\Render\Themes\Check\ThemeCheck;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeChangeRefused;
use Thallo\Render\Themes\ThemeChanges;
use Thallo\Render\Themes\ThemeReviews;
use Thallo\Render\Themes\ThemeUploads;

$themeDisk = $argv[1] === 'command' ? '' : $argv[8] ?? '';
require __DIR__ . '/theme_disk_faults.php';
$container = require __DIR__ . '/thallo_child_boot.php';
$mode = $argv[1];

$say = static function (string $line): void {
    echo $line . "\n";
    flush();
};

if ($mode === 'clone') {
    $command = new CommandTester($container->get(ThemeCloneCommand::class));
    $exit = $command->execute(['name' => $argv[2]], ['interactive' => false]);
    $say($command->getDisplay() . "exit {$exit}");
    exit;
}
if ($mode === 'check') {
    $how = $argv[3];
    $check = static function () use ($container, $say, $how): ThemeCheck {
        $say('unpacked ' . count(glob(sys_get_temp_dir() . '/thallo-check-*/theme.json') ?: []));
        if ($how === 'memory') {
            ini_set('memory_limit', (string) (memory_get_usage(true) + 4194304));
            str_repeat('x', 1 << 30);
        } elseif ($how !== 'well') {
            posix_kill(getmypid(), (int) $how);
            pcntl_signal_dispatch();
        }
        return $container->get(ThemeCheck::class);
    };
    $console = new Application();
    $console->add(new ThemeCheckCommand(
        $check,
        '',
        '',
        $container->get(ThemeResolver::class),
        static fn (): ThemeArchiveReader => $container->get(ThemeArchiveReader::class),
    ));
    $console->run(new ArrayInput(['command' => 'render:theme:check', 'name' => $argv[2]]), new StreamOutput(STDOUT));
    exit;
}
if ($mode === 'command') {
    $console = new Application();
    if ($argv[2] === 'signal') {
        $themesDir = $container->get(ApplicationContext::class)->getBasePath() . '/themes';
        $services = new ThemeChangeServices($container, $themesDir, $themesDir . '/../packages/thallo-render/themes/'
            . 'default');
        $console->add(new ThemeReplaceCommand(
            static fn (): ThemeUploads => $container->get(ThemeUploads::class),
            static fn (): ThemeReviews => $services->reviews(),
            static fn (): ThemeChanges => $services->changes(static function (string $step) use ($say): void {
                $say($step);
                $step !== 'recorded' ?: posix_kill(getmypid(), \SIGINT);
            }),
            $themesDir,
        ));
    } else {
        $commands = [
            ThemeInstallCommand::class, ThemeReplaceCommand::class, ThemeRestoreCommand::class,
            ThemeDeleteCommand::class,
        ];
        array_map(static fn (string $command) => $console->add($container->get($command)), $commands);
    }
    $console->run(new ArgvInput(['glueful', ...array_slice($argv, 3)]), new StreamOutput(STDOUT));
    exit;
}
if ($mode === 'choose') {
    $container->get(ThemeChangeLock::class)->shared(static function () use ($container, $say, $argv): void {
        $say('held');
        fgets(STDIN);
        $container->get(SettingsStore::class)->putMany(['theme' => $argv[2]]);
    });
    $say('chosen');
    exit;
}
if ($mode === 'ask') {
    $controller = $container->get(GeneralSettingsController::class);
    $say('ready');
    fgets(STDIN);
    $say('asking');
    $say((string) $controller->update(new UpdateGeneralSettingsData(theme: $argv[2]))->getStatusCode());
    exit;
}

if ($mode === 'visit') {
    $app = new SiteApplication($container->get(ApplicationContext::class));
    $get = static function (string $url) use ($app, $container): string {
        $container->get(ThemeResolver::class)->forget();
        $response = $app->handle(Request::create($url));
        return $response->getStatusCode() === 200 ? (string) $response->getContent() : 'status ' . $response
            ->getStatusCode();
    };
    stream_set_blocking(STDIN, false);
    $visits = $wrong = 0;
    $versions = [];
    do {
        $page = explode('|', html_entity_decode($get('/')));
        $isRight = count($page) === 4;
        if ($isRight) {
            [$version, $part, $script, $styles] = $page;
            $versions[$version] = true;
            usleep(random_int(0, 30_000)); // a browser asks for the rest a moment later
            $isRight = $part === $version && $get($script) === $version
                && str_contains($get(trim($styles)), ".is-{$version} ");
        }
        if (!$isRight) {
            $wrong++;
            $say('wrong: ' . implode('|', $page));
        }
        if ($visits++ === 0) {
            $say('visited');
        }
    } while (fgets(STDIN) === false && !feof(STDIN));
    $say("{$visits} visits, " . count($versions) . " versions, {$wrong} wrong");
    exit;
}

[, , $token, $user, $live, $default, $waitAt] = $argv;
$none = new class implements ThemeChangeLock {
    public function exclusive(callable $work): mixed
    {
        throw new ThemeChangeLockUnavailable();
    }

    public function shared(callable $work): mixed
    {
        throw new ThemeChangeLockUnavailable();
    }

    public function assertHeld(): void
    {
        throw new \LogicException();
    }
};
$themesDir = $container->get(ApplicationContext::class)->getBasePath() . '/themes';
$changes = (new ThemeChangeServices($container, $themesDir, $default))->changes(
    static function (string $step) use ($say, $waitAt): void {
        $say($step);
        if ($step === $waitAt) {
            fgets(STDIN);
        }
    },
    ($argv[7] ?? '') === 'no-lock' ? $none : null,
);
$say('ready');
try {
    if ($mode === 'delete') {
        $say('left behind: ' . ($changes->delete($token, $user) ?? 'nothing'));
    } else {
        $changes->$mode($token, $user, $live === '1');
    }
    $say('done');
} catch (ThemeChangeRefused $e) {
    $say("{$e->reason}: {$e->getMessage()}");
}
