<?php

declare(strict_types=1);

use Thallo\Core\Http\Controllers\GeneralSettingsController;
use Thallo\Core\Http\DTOs\UpdateGeneralSettingsData;
use Thallo\Core\Tests\Support\ThemeChangeServices;

$container = require __DIR__ . '/thallo_child_boot.php';
[, $action, $pause, $name, $token, $default] = $argv;
$step = static function (string $at) use ($pause): void {
    if ($at === $pause) {
        echo $at . "\n";
        flush();
        fgets(STDIN);
    }
};
if ($action === 'save') {
    $args = ['step' => $step];
    foreach ((new ReflectionMethod(GeneralSettingsController::class, '__construct'))->getParameters() as $p) {
        if ($p->name !== 'step' && $container->has($p->getType()->getName())) {
            $args[$p->name] = $container->get($p->getType()->getName());
        }
    }
    $response = (new GeneralSettingsController(...$args))->update(new UpdateGeneralSettingsData(theme: $name));
    echo $response->getContent();
} else {
    $services = new ThemeChangeServices($container, dirname(__DIR__, 2) . '/themes', $default);
    $services->changes($step)->replace($token, 'ada-uuid', true);
}
