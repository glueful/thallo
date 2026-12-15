<?php

declare(strict_types=1);

use Thallo\Contracts\Content\LiveContentLock;
use Thallo\Contracts\ThemeBlocks\BlockDefinition;
use Thallo\Contracts\ThemeBlocks\BlockRegistry;
use Thallo\Contracts\ThemeBlocks\ThemeParts;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Render\Themes\Store\ThemeCopy;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemePlacement;
use Thallo\Render\Themes\Store\ThemeRecords;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\Store\WaitingVersions;

$container = require __DIR__ . '/thallo_child_boot.php';
[, $name, $pause, $source] = $argv;
$lock = $container->get(ThemeChangeLock::class);
$waiting = $container->get(WaitingVersions::class);
$base = dirname(__DIR__, 2) . '/themes';
$records = new ThemeRecords($base);
$step = static function (string $at) use ($pause): void {
    if ($at === $pause) {
        echo $at . "\n";
        flush();
        fgets(STDIN);
    }
};
if ($source === 'settle') {
    $step('ready');
    $lock->exclusive(static function () use ($name, $records): void {
        echo $records->read($name)->revision . "\n";
    });
    exit;
}

$placement = new ThemePlacement($base, $container->get(ThemeResolver::class), $lock, $step);
$restore = $source === 'restore';
$copy = $restore ? null : ThemeCopy::ofUpload($container->get(ThemeIncoming::class), $source, $name);
$lock->exclusive(function () use (
    $name,
    $container,
    $records,
    $placement,
    $step,
    $waiting,
    $lock,
    $restore,
    $copy,
): void {
    $old = $records->read($name);
    $registry = $container->get(BlockRegistry::class);
    $tile = new BlockDefinition('tile', 'Tile', [
        ['name' => 'title', 'type' => 'string', 'required' => true, 'default' => 'after'],
    ]);
    $parts = new ThemeParts(['tile' => $tile], [], [], '');
    $plan = $registry->plan($name, $parts, false, restore: $restore);
    $commit = function (Closure $note) use ($name, $step, $waiting, $lock, $container, $registry, $parts, $plan): void {
        $change = $note();
        $step('noted');
        $container->get(LiveContentLock::class)->whileWriting(function () use (
            $change,
            $registry,
            $name,
            $parts,
            $plan,
            $lock,
            $waiting,
            $step,
        ): void {
            $step('locked');
            $lock->assertHeld();
            $step('looked');
            $registry->write($name, $parts, $plan);
            $waiting->confirm($change->id, $name, $change->version);
            $step('written');
        });
        $step('committed');
        $waiting->settle();
        $step('settled');
    };
    if ($restore) {
        $commit(fn () => $placement->note($old->restored(), false));
        return;
    }
    $place = static function (Closure $write, Closure $note) use ($commit, $step): ?string {
        $step('moved');
        $commit($note);
        return null;
    };
    $placement->put($copy, $name, $old->replacedBy(...), $place);
});
