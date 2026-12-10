<?php

declare(strict_types=1);

// The overlay scenario's site state (overlay control plan, Task 9, Step 3), run from the site's root.
//
//   php overlay-seed.php seed   — the Container as the previous release installed it (its Overlay
//                                 fields), and a published page whose Container carries Dark / 75
//                                 in its data, marked `omproof`
//   php overlay-seed.php check  — after the update: prints the page's Container (draft and published
//                                 version) as {"style": …, "data": …} per document

use Glueful\Database\Connection;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Repositories\ContentTypeRepository;
use Thallo\Core\Content\Repositories\EntryRepository;
use Thallo\Core\Content\Repositories\RouteRepository;
use Thallo\Core\Content\Services\PublishService;

$app = require getcwd() . '/bootstrap/app.php';
$c = container($app->getContext());
$db = $c->get(Connection::class);

if (($argv[1] ?? '') === 'seed') {
    $types = $c->get(BlockTypeRepository::class);
    $row = $types->findBySlug('container') ?? throw new RuntimeException('no container type');
    $schema = array_values((array) $row['schema']);
    $names = array_column($schema, 'name');
    if (!in_array('overlay', $names, true)) {
        // Verbatim as the previous release's starter Container declared them.
        array_splice($schema, count($schema) - 1, 0, [
            ['name' => 'overlay', 'type' => 'enum', 'enum' => ['none', 'light', 'dark'], 'group' => 'Background'],
            ['name' => 'overlay_opacity', 'type' => 'enum', 'enum' => ['25', '50', '75'], 'group' => 'Background'],
        ]);
        $types->applyMigratedSchema((string) $row['uuid'], $schema);
    }
    $type = (string) $c->get(ContentTypeRepository::class)->create([
        'slug' => 'landing', 'name' => 'Landing pages', 'public_delivery' => true, 'schema' => [
            ['name' => 'title', 'type' => 'string', 'required' => true],
            ['name' => 'body', 'type' => 'blocks'],
        ],
    ]);
    $owner = (string) $db->table('users')->select(['uuid'])->first()['uuid'];
    $entries = $c->get(EntryRepository::class);
    $entry = $entries->createEntry($type, 'en', 1, $owner);
    $entries->saveDraft($entry, 'en', ['title' => 'Page', 'body' => [[
        'id' => 'omproof00001', 'type' => 'container',
        'data' => ['overlay' => 'dark', 'overlay_opacity' => '75', 'content' => [[
            'id' => 'omprooftext1', 'type' => 'rich_text',
            'data' => ['body' => '<p>Overlay proof.</p>'], 'settings' => [],
        ]]],
        'settings' => ['advanced' => ['css_classes' => ['omproof']]],
    ]]], 1, 0, $owner);
    $c->get(RouteRepository::class)->assign($entry, $type, 'en', 'page');
    $c->get(PublishService::class)->publish($entry, 'en', $owner);
    echo $entry, "\n";
    exit(0);
}

$find = static function (array $blocks) use (&$find): ?array {
    foreach ($blocks as $block) {
        if (($block['id'] ?? null) === 'omproof00001') {
            return $block;
        }
        $inner = $find((array) ($block['data']['content'] ?? []));
        if ($inner !== null) {
            return $inner;
        }
    }
    return null;
};
$out = [];
foreach (['entry_drafts', 'entry_versions'] as $table) {
    foreach ($db->table($table)->select(['fields'])->get() as $row) {
        $fields = is_string($row['fields']) ? json_decode($row['fields'], true) : (array) $row['fields'];
        $block = $find((array) ($fields['body'] ?? []));
        if ($block !== null) {
            $out[$table] = ['style' => $block['settings']['style'] ?? [], 'data' => $block['data']];
        }
    }
}
echo json_encode($out), "\n";
