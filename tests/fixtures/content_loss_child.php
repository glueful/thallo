<?php

/**
 * A second process that chooses a theme with the admin's own controller, as often as it is told to.
 *
 * Each line it reads is one save: {"stop": "found" | "looked" | "", "settings": {…}}. It prints the number of the
 * save and each step it comes to, waits for another line at the one to stop at, and at the end prints the status
 * and, for a refusal, the search that its answer names.
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request;
use Thallo\Core\Http\Controllers\GeneralSettingsController;
use Thallo\Core\Http\DTOs\UpdateGeneralSettingsData;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Render\Themes\Store\ThemeResolver;

$container = require __DIR__ . '/thallo_child_boot.php';
$save = 0;
$stop = '';
$step = static function (string $step) use (&$save, &$stop): void {
    echo "{$save} {$step}\n";
    if ($step === $stop) {
        fgets(STDIN);
    }
};
$arguments = [];
$constructor = new ReflectionMethod(GeneralSettingsController::class, '__construct');
foreach ($constructor->getParameters() as $parameter) {
    $type = (string) $parameter->getType()?->getName();
    $arguments[] = match (true) {
        $parameter->getName() === 'step' => $step,
        $container->has($type) => $container->get($type),
        default => $parameter->getDefaultValue(),
    };
}
$api = new GeneralSettingsController(...$arguments);
echo "ready\n";

while (($line = fgets(STDIN)) !== false) {
    ['stop' => $stop, 'settings' => $settings] = json_decode($line, true);
    $save++;
    // Each is a request of its own.
    $container->get(ThemeResolver::class)->forget();
    $container->get(SettingsStore::class)->clearCache();
    $request = Request::create('/v1/admin/settings/general', 'PUT');
    $request->attributes->set('user', ['uuid' => 'user00000001']);
    $answer = $api->update(new UpdateGeneralSettingsData(...$settings), $request);
    $body = json_decode((string) $answer->getContent(), true);
    $search = $body['error']['details']['loss']['search'] ?? '';
    echo rtrim("{$save} answers {$answer->getStatusCode()} {$search}") . "\n";
}
