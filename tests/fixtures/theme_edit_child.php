<?php

/**
 * A second process that changes a Theme editor edit.
 *
 *   save|delete <theme> <path>     says it is ready and waits to be told to go; then asks the admin's
 *                                  own controller, and prints the status it answers
 *   removing <theme> <path> <ms>   holds the lock on theme changes shared for that long, and only then
 *                                  switches the edit off
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Render\Http\Controllers\TemplatesAdminController;
use Thallo\Render\Templates\TemplateRepository;

$container = require __DIR__ . '/thallo_child_boot.php';
[, $mode, $theme, $path] = $argv;

if ($mode === 'removing') {
    $container->get(ThemeChangeLock::class)->shared(static function () use ($container, $theme, $path, $argv): void {
        echo "held\n";
        usleep((int) $argv[4] * 1000);
        $container->get(TemplateRepository::class)->deactivate($theme, $path);
    });
    exit;
}

$api = $container->get(TemplatesAdminController::class);
$body = (string) json_encode(['source' => 'saved by the child']);
$request = Request::create('/x?' . http_build_query(['theme' => $theme]), 'PUT', content: $body);
echo "ready\n";
fgets(STDIN);
echo "asking\n";
echo $api->$mode($request, $path)->getStatusCode() . "\n";
