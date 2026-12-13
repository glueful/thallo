<?php

/**
 * A second process that changes the site's themes, or chooses one. It prints each step as it is done, and
 * waits at one of them to be told to go on, or to be killed.
 *
 *   install|duplicate <token> <user> <live: 0|1> <small default theme's folder> <wait at> [no-lock] [disk]
 *                       confirms a review; prints `done`, or why it was refused. The last is what is
 *                       different about the disk (theme_disk_faults.php)
 *   clone <name>        copies the shipped theme with the command, and prints what it says and its exit code
 *   choose <theme>      holds the lock on theme changes shared, as whoever chooses a theme does; then
 *                       waits, and chooses it
 *   ask <theme>         says it is ready and waits; then chooses it with the admin's own controller, and
 *                       prints the status it answers
 */

declare(strict_types=1);

use Glueful\Bootstrap\ApplicationContext;
use Symfony\Component\Console\Tester\CommandTester;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Contracts\Themes\ThemeChangeLockUnavailable;
use Thallo\Core\Http\Controllers\GeneralSettingsController;
use Thallo\Core\Http\DTOs\UpdateGeneralSettingsData;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Support\ThemeChangeServices;
use Thallo\Render\Console\ThemeCloneCommand;
use Thallo\Render\Themes\ThemeChangeRefused;

$themeDisk = $argv[8] ?? '';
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
    $changes->$mode($token, $user, $live === '1');
    $say('done');
} catch (ThemeChangeRefused $e) {
    $say("{$e->reason}: {$e->getMessage()}");
}
