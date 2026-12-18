<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocksUpkeep;

use Glueful\Application;
use Glueful\Cache\CacheStore;
use PHPUnit\Framework\Attributes\DataProvider;
use Thallo\Contracts\ThemeBlocks\BlockDefinition;
use Thallo\Contracts\ThemeBlocks\BlockRegistry;
use Thallo\Contracts\ThemeBlocks\ThemeParts;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Contracts\Themes\ThemeVersionConfirmation;
use Thallo\Core\Content\Repositories\RouteRepository;
use Thallo\Core\Http\Controllers\GeneralSettingsController;
use Thallo\Core\Http\DTOs\UpdateGeneralSettingsData;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Setup\Doctor\Doctor;
use Thallo\Core\Tests\Integration\ThemeBlocks\LostBlocks;
use Thallo\Core\Tests\Integration\Themes\InstalledThemes;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\ChildProcesses;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Store\ThemeRecords;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\Store\WaitingVersion;
use Thallo\Render\Themes\Store\WaitingVersions;
use Thallo\Render\Themes\ThemeGallery;

final class WaitingVersionTest extends AppTestCase
{
    use ChildProcesses;
    use InstalledThemes;
    use LostBlocks;

    protected function tearDown(): void
    {
        foreach ($this->installed as $name) {
            @unlink("{$this->themesDir()}/.installed/{$name}.waiting.json");
        }
        $this->removeInstalledThemes();
        $cache = $this->container()->get(CacheStore::class);
        $cache->deletePattern('render:*');
        $cache->delete('thallo:block-defaults');
        $this->container()->get(SettingsStore::class)->clearCache();
        self::resetSharedRepositoryConnection();
        self::restoreSharedPermissionProvider();
        parent::tearDown();
    }

    private array $warm = [];

    public static function unavailable(): iterable
    {
        yield 'database unavailable' => [
            false,
            'The database cannot say yet whether the last change of this theme was made. Try again.',
        ];
        yield 'broken note' => [
            true,
            'The last theme change cannot be read. Run thallo:doctor to check the theme files.',
        ];
    }

    #[DataProvider('unavailable')]
    public function testSavingAThemeWaitsForAnotherThemesUnresolvedChange(bool $broken, string $message): void
    {
        $old = $this->installed();
        $other = $this->installed();
        $records = new ThemeRecords($this->themesDir());
        $records->note(WaitingVersion::fromRecord($old->replacedBy($this->version($old->name)), true));
        $settings = $this->container()->get(SettingsStore::class);
        $before = $settings->all();
        $pdo = $this->connection()->newPdo();
        if ($broken) {
            file_put_contents("{$this->themesDir()}/.installed/{$old->name}.waiting.json", '{broken');
        } else {
            $pdo->exec('ALTER TABLE theme_confirmations RENAME TO theme_confirmations_away');
        }
        try {
            $answer = $this->container()->get(GeneralSettingsController::class)
                ->update(new UpdateGeneralSettingsData(theme: $other->name, site_name: 'Must not be saved'));
        } finally {
            if (!$broken) {
                $pdo->exec('ALTER TABLE theme_confirmations_away RENAME TO theme_confirmations');
            }
        }
        self::assertSame(409, $answer->getStatusCode());
        self::assertSame($message, json_decode((string) $answer->getContent(), true)['message']);
        $settings->clearCache();
        self::assertEquals($before, $settings->all());
        self::assertFileExists("{$this->themesDir()}/.installed/{$old->name}.waiting.json");
    }

    public static function requests(): iterable
    {
        foreach (['page', 'cached page', 'asset', 'delivery'] as $what) {
            yield $what => [$what];
        }
    }

    #[DataProvider('requests')]
    public function testARequestBetweenTheNoteAndTheCommitGetsTheOldVersionWhole(string $what): void
    {
        $this->requestAt($what, 'written', 'before');
    }

    #[DataProvider('requests')]
    public function testOneRightAfterTheCommitGetsTheNewOneThoughNothingIsSettled(string $what): void
    {
        $this->requestAt($what, 'committed', 'after');
    }

    private function requestAt(string $what, string $step, string $expected): void
    {
        $files = static fn (string $word): array => [
            'templates/index.twig' => $word . '|{{ asset("word.js") }}',
            'assets/word.js' => $word,
        ];
        $old = $this->installed($files('before'));
        $name = $old->name;
        $source = $this->theme($files('after'));
        $this->replaceWorld();
        $registry = $this->container()->get(BlockRegistry::class);
        $tile = new BlockDefinition('tile', 'Tile', [
            ['name' => 'title', 'type' => 'string', 'required' => true, 'default' => 'before'],
        ]);
        $parts = new ThemeParts(['tile' => $tile], [], [], '');
        $plan = $registry->plan($name, $parts, false);
        $this->connection()->transaction(fn () => $registry->write($name, $parts, $plan));
        $entry = $this->draft([['id' => 'tile00000001', 'type' => 'tile', 'data' => []]]);
        (new RouteRepository($this->connection()))->assign($entry, $this->replaceType, 'en', 'waiting');
        $this->publisher()->publish($entry, 'en', self::USER);
        $this->container()->get(SettingsStore::class)->putMany(['theme' => $name]);
        $cache = $what === 'cached page';
        if ($cache) {
            self::assertStringStartsWith('before|', $this->get('/', true));
        }
        $child = $this->startChild('waiting_version_child.php', [$name, $step, $this->themeDir($source)]);
        try {
            $child->waitFor($step);
            $records = new ThemeRecords($this->themesDir());
            $note = $records->waiting($name);
            self::assertNotNull($note);
            if ($what === 'delivery') {
                $api = json_decode($this->get('/v1/content/pfrep/waiting', false), true, flags: JSON_THROW_ON_ERROR);
                self::assertSame($expected, $api['data']['fields']['body'][0]['data']['title']);
            } else {
                [$word, $url] = explode('|', $this->get('/', $cache), 2);
                self::assertSame($cache && $expected === 'before' ? 'cached-before' : $expected, $word);
                self::assertStringContainsString($expected === 'before' ? $old->revision : $note->revision, $url);
                if ($what === 'asset') {
                    self::assertSame($expected, $this->get($url, false));
                }
            }
            self::assertEquals($old, $records->read($name));
            self::assertEquals($note, $records->waiting($name));
        } finally {
            $child->kill();
        }
    }

    private function get(string $url, bool $cache): string
    {
        $context = self::bootAppWithConfigOverride('render', ['cache_enabled' => $cache]);
        $store = $context->getContainer()->get(CacheStore::class);
        foreach ($this->warm as $key => $entry) {
            $store->set($key, $entry, 3600);
        }
        $response = self::ask(new Application($context), $url);
        if ($cache && $this->warm === []) {
            foreach ($store->getKeys('render:*') as $key) {
                $entry = $store->get($key);
                if (is_array($entry) && str_starts_with($entry['body'] ?? '', 'before|')) {
                    $entry['body'] = 'cached-' . $entry['body'];
                    $this->warm[$key] = $entry;
                }
            }
            self::assertCount(1, $this->warm);
        }
        self::assertSame(200, $response->getStatusCode(), $url);
        return html_entity_decode((string) $response->getContent());
    }

    public function testTheWriterCannotSeeItsOwnUncommittedConfirmation(): void
    {
        $old = $this->installed();
        $new = $old->replacedBy($this->version($old->name));
        $waiting = $this->container()->get(WaitingVersions::class);
        $records = new ThemeRecords($this->themesDir());
        $note = WaitingVersion::fromRecord($new, true);
        $lock = $this->container()->get(ThemeChangeLock::class);
        $lock->exclusive(function () use ($waiting, $note, $records): void {
            $records->note($note);
            $this->connection()->transaction(function () use ($waiting, $note): void {
                $waiting->confirm($note->id, $note->theme, $note->version);
                self::assertFalse($waiting->isConfirmed($note->id));
            });
            self::assertTrue($waiting->isConfirmed($note->id));
        });
        $lock->exclusive(function () use ($records, $new, $note, $waiting): void {
            self::assertSame($new->revision, $records->read($note->theme)->revision);
            self::assertNull($records->waiting($note->theme));
            self::assertFalse($waiting->isConfirmed($note->id));
        });
    }

    public function testTheNextThemeChangeTidiesAConfirmationWhoseNoteIsLongGone(): void
    {
        $db = $this->connection();
        $row = static fn (string $id, int $age): array => [
            'uuid' => $id,
            'theme' => 'gone',
            'version' => 'v1',
            'confirmed_at' => gmdate('Y-m-d H:i:s', time() - $age),
        ];
        // A lock lost in the instant before the confirm leaves a row that no note will ever settle.
        $db->table('theme_confirmations')->insert($row('orphanold0000000000000000000001', 7200));
        $db->table('theme_confirmations')->insert($row('orphannew0000000000000000000001', 0));
        try {
            $waiting = $this->container()->get(WaitingVersions::class);
            $this->container()->get(ThemeChangeLock::class)->exclusive(fn () => $db->transaction(
                static fn () => $waiting->confirm('orphannext000000000000000000001', 'gone', 'v2'),
            ));

            $left = array_column($db->table('theme_confirmations')->select(['uuid'])->get(), 'uuid');
            self::assertNotContains('orphanold0000000000000000000001', $left);
            self::assertContains('orphannew0000000000000000000001', $left, 'a young row is left to its own settling');
        } finally {
            $db->table('theme_confirmations')->where('theme', '=', 'gone')->delete();
        }
    }

    public function testALeftNoteIsReadOnTheSitesOwnConnectionOutsideATransaction(): void
    {
        $old = $this->installed();
        $new = $old->replacedBy($this->version($old->name));
        $note = WaitingVersion::fromRecord($new, true);
        $opened = 0;
        $db = $this->connection();
        $waiting = new WaitingVersions(
            $this->themesDir(),
            $db,
            $this->container()->get(ThemeChangeLock::class),
            static function () use (&$opened, $db): \PDO {
                $opened++;
                return $db->newPdo();
            },
        );
        self::assertFalse($waiting->isConfirmed($note->id));
        $db->table('theme_confirmations')->insert([
            'uuid' => $note->id,
            'theme' => $note->theme,
            'version' => $note->version,
            'confirmed_at' => gmdate('Y-m-d H:i:s'),
        ]);
        self::assertTrue($waiting->isConfirmed($note->id));
        // A crash can leave the note for every request until the next exclusive holder: no second connection each.
        self::assertSame(0, $opened);
        $db->transaction(function () use ($waiting, $note): void {
            self::assertTrue($waiting->isConfirmed($note->id));
        });
        self::assertSame(1, $opened);
        $db->table('theme_confirmations')->where('uuid', '=', $note->id)->delete();
    }

    public function testGalleryShowsRestoreAfterTheFirstReplaceCommitsBeforeSettlement(): void
    {
        $first = $this->installed();
        $next = $first->replacedBy($this->version($first->name));
        $records = new ThemeRecords($this->themesDir());
        $note = $records->note(WaitingVersion::fromRecord($next, true));
        $gallery = $this->container()->get(ThemeGallery::class);
        $before = $gallery->about($first->name);
        self::assertSame([$first->revision, false], [$before['revision'], $before['has_previous']]);

        $waiting = $this->container()->get(WaitingVersions::class);
        $this->connection()->transaction(fn () => $waiting->confirm($note->id, $note->theme, $note->version));
        self::assertSame($before, $gallery->about($first->name));
        $this->nextRequest();
        $after = $gallery->about($first->name);
        self::assertSame([$next->revision, true], [$after['revision'], $after['has_previous']]);
        self::assertEquals($first, $records->read($first->name));
    }

    private function warnings(): string
    {
        $doctor = new Doctor(
            $this->appContext()->getBasePath(),
            PHP_VERSION,
            get_loaded_extensions(),
            confirmations: $this->container()->get(ThemeVersionConfirmation::class),
        );
        $warnings = array_filter($doctor->preflight(), static fn ($check) => $check->name === 'waiting-theme');
        return implode(' ', array_column($warnings, 'message'));
    }

    /** The schedule settles one every five minutes: the doctor names one it could not settle. */
    public function testDoctorNamesAVersionThatHasWaitedFifteenMinutes(): void
    {
        $old = $this->installed();
        $next = $old->replacedBy($this->version($old->name));
        $note = WaitingVersion::fromRecord($next, true);
        $records = new ThemeRecords($this->themesDir());
        $records->note(new WaitingVersion($old->name, $next->current, $next->revision, $note->id, true, time() - 301));
        self::assertStringNotContainsString($next->current, $this->warnings());
        $file = "{$this->themesDir()}/.installed/{$old->name}.waiting.json";
        $waiting = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('since', $waiting);
        file_put_contents($file, json_encode(['since' => time() - 901] + $waiting, JSON_THROW_ON_ERROR));
        self::assertStringContainsString($next->current, $this->warnings());
        self::assertEquals($old, $records->read($old->name));
        self::assertNotNull($records->waiting($old->name));
    }

    public function testAMissingConfirmedVersionIsReportedAndNeverFallsBackToTheOldFolder(): void
    {
        $old = $this->installed();
        $new = $old->replacedBy($this->version($old->name));
        $waiting = $this->container()->get(WaitingVersions::class);
        $records = new ThemeRecords($this->themesDir());
        $note = WaitingVersion::fromRecord($new, true);
        $records->note($note);
        $this->connection()->transaction(fn () => $waiting->confirm($note->id, $note->theme, $note->version));
        rename($this->versionDir($new), $this->versionDir($new) . '-gone');
        $themes = $this->container()->get(ThemeResolver::class);
        self::assertStringContainsString($new->current, $this->warnings());
        self::assertNull($themes->resolveRevision($old->name, $new->revision));
        $this->expectException(ThemeConfigError::class);
        $themes->resolve($old->name);
    }
}
