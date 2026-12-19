<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocksLive;

use Thallo\Contracts\Content\LiveContentBusy;
use Thallo\Contracts\Content\LiveContentLock;
use Thallo\Core\Content\Http\Controllers\BlockTypeController;
use Thallo\Core\Http\Controllers\GeneralSettingsController;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Contracts\Themes\ThemeChangeLockUnavailable;
use Thallo\Render\Http\Controllers\TemplatesAdminController;
use Thallo\Render\Themes\ThemeChangeRefused;
use PHPUnit\Framework\Attributes\DataProvider;
use Thallo\Contracts\ThemeBlocks\BlockRegistry;
use Thallo\Contracts\Themes\ThemeChangeLockLost;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Tests\Integration\ThemeReplacement\ReplacedThemes;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\HeldThemeLock;
use Thallo\Render\Themes\Store\ThemeRecords;
use Thallo\Render\Themes\Store\WaitingVersions;

final class GoingLiveTest extends AppTestCase
{
    use ChangesOfTheme;
    use ReplacedThemes {
        ReplacedThemes::choose insteadof ChangesOfTheme;
    }

    public const FILES = [
        'blocks/shop_tile.json' => '{"format":1,"label":"Shop tile","fields":[]}',
        'templates/blocks/shop_tile.twig' => 'tile',
    ];

    protected function tearDown(): void
    {
        foreach ($this->installed as $name) {
            @unlink("{$this->themesDir()}/.installed/{$name}.waiting.json");
        }
        $this->removeReviewedThemes();
        parent::tearDown();
    }

    private function hasTile(): bool
    {
        return $this->container()->get(BlockTypeRepository::class)->findBySlug('shop_tile') !== null;
    }

    public function testChoosingShowsTheBlocksInTheNextListOfBlockTypes(): void
    {
        $name = $this->installed(self::FILES)->name;
        $answer = $this->save(['theme' => $name], $this->container()->get(GeneralSettingsController::class));
        self::assertSame(200, $answer->getStatusCode(), (string) $answer->getContent());
        $list = $this->container()->get(BlockTypeController::class)->index(new Request());
        $data = json_decode((string) $list->getContent(), true)['data'];
        self::assertContains('shop_tile', array_column($data['block_types'], 'slug'));
        self::assertTrue($this->hasTile());
        self::assertTrue($this->container()->get(BlockRegistry::class)->knows($name));
    }

    public function testInstallingWithoutGoingLiveWritesNoRow(): void
    {
        $name = $this->installNamed('unused', self::FILES)->name;
        self::assertFalse($this->hasTile());
        self::assertFalse($this->container()->get(BlockRegistry::class)->knows($name));
    }

    public static function lockCases(): iterable
    {
        foreach (['choose', 'leave', 'editor', 'ordinary'] as $way) {
            yield $way => [$way];
        }
    }

    private function unavailableLock(): ThemeChangeLock
    {
        $lock = $this->createStub(ThemeChangeLock::class);
        foreach (['exclusive', 'shared'] as $method) {
            $lock->method($method)->willThrowException(new ThemeChangeLockUnavailable());
        }
        return $lock;
    }

    private function damageRecord(string $name): void
    {
        self::assertNotFalse(file_put_contents("{$this->themesDir()}/.installed/{$name}.json", '{broken'));
        $this->nextRequest();
    }

    public function testLeavingADamagedThemeWithoutTheLock(): void
    {
        $broken = $this->installed()->name;
        $plain = $this->installed()->name;
        $this->choose($broken);
        $this->damageRecord($broken);

        $answer = $this->save(['theme' => $plain], $this->settingsApi(['themeLock' => $this->unavailableLock()]));
        self::assertSame(200, $answer->getStatusCode());
        self::assertSame($plain, $this->stored()['theme']);
    }

    public function testLeavingADamagedThemeWithBlockRecordsStillNeedsTheLock(): void
    {
        $broken = $this->installed(self::FILES)->name;
        $plain = $this->installed()->name;
        self::assertSame(200, $this->save(['theme' => $broken])->getStatusCode());
        self::assertTrue($this->container()->get(BlockRegistry::class)->knows($broken));
        $this->damageRecord($broken);
        $before = $this->stored();

        $answer = $this->save(
            ['theme' => $plain, 'site_name' => 'Other'],
            $this->settingsApi(['themeLock' => $this->unavailableLock()]),
        );
        self::assertSame(409, $answer->getStatusCode());
        self::assertStringNotContainsString($this->themesDir(), (string) $answer->getContent());
        self::assertSame($before, $this->stored());
    }

    public function testClearingTheChoiceWithADamagedRenderTheme(): void
    {
        $broken = $this->installed()->name;
        $this->choose($this->installed()->name);
        $this->damageRecord($broken);
        $container = self::bootAppWithConfigOverride('render', ['theme' => $broken])->getContainer();

        $answer = $this->save(['theme' => ''], $container->get(GeneralSettingsController::class));
        self::assertSame(200, $answer->getStatusCode());
        self::assertArrayNotHasKey('theme', $this->stored());
    }

    #[DataProvider('lockCases')]
    public function testWithoutTheLockOnlyOrdinaryThemesCanBeSaved(string $way): void
    {
        $lock = $this->unavailableLock();
        $name = $this->installed(self::FILES)->name;
        $plain = $this->installed()->name;
        if ($way === 'leave') {
            $this->choose($name);
        }
        $was = $this->stored();
        if ($way === 'editor') {
            $real = $this->container()->get(TemplatesAdminController::class);
            $args = [];
            foreach ((new \ReflectionClass($real))->getConstructor()->getParameters() as $p) {
                $args[$p->name] = (new \ReflectionProperty($real, $p->name))->getValue($real);
            }
            $args['themeLock'] = $lock;
            $request = Request::create("/?theme={$name}", 'PUT', content: '{"source":"changed"}');
            $answer = (new TemplatesAdminController(...$args))->save($request, 'index.twig');
        } else {
            $answer = $this->save(
                ['theme' => $way === 'choose' ? $name : $plain, 'site_name' => 'Other'],
                $this->settingsApi(['themeLock' => $lock]),
            );
        }
        if ($way === 'ordinary') {
            self::assertSame(200, $answer->getStatusCode());
            self::assertSame($plain, $this->stored()['theme']);
            return;
        }
        self::assertSame(409, $answer->getStatusCode(), (string) $answer->getContent());
        self::assertSame($was, $this->stored());
        self::assertFalse($this->hasTile());
    }

    public function testDuplicateUnderALiveNameIsRefusedWithBlocks(): void
    {
        $name = $this->free();
        $this->choose($name);
        $source = $this->theme(self::FILES);
        $review = $this->services()->reviews()->duplicate($source, self::ADA, $name);
        $this->refusal(
            ThemeChangeRefused::LIVE,
            fn () => $this->services()->changes()->duplicate($review->token, self::ADA, true),
        );
        self::assertDirectoryDoesNotExist($this->themeDir($name));
        self::assertFalse($this->hasTile());
    }

    /** A copy made by Duplicate shares the original's block: choosing it, or deleting the original, hides nothing. */
    public function testADuplicateSharesTheBlockAndDeletingTheOriginalHidesNothing(): void
    {
        $original = $this->installed(self::FILES)->name;
        $this->choose($original);
        $this->container()->get(BlockTypeController::class)->index(new Request());
        self::assertTrue($this->hasTile());

        $copy = $this->free();
        $review = $this->services($original)->reviews()->duplicate($original, self::ADA, $copy);
        $this->services($original)->changes()->duplicate($review->token, self::ADA, false);
        $answer = $this->save(['theme' => $copy], $this->container()->get(GeneralSettingsController::class));
        self::assertSame(200, $answer->getStatusCode(), (string) $answer->getContent());
        self::assertTrue($this->container()->get(BlockRegistry::class)->knows($copy));

        $gone = $this->services($copy)->reviews()->delete($original, self::ADA);
        $this->services($copy)->changes()->delete($gone->token, self::ADA);

        $this->nextRequest();
        $list = $this->container()->get(BlockTypeController::class)->index(new Request());
        $offered = json_decode((string) $list->getContent(), true)['data']['block_types'];
        $tile = array_values(array_filter($offered, static fn (array $t): bool => $t['slug'] === 'shop_tile'));
        self::assertCount(1, $tile);
        self::assertTrue($tile[0]['offered'], 'the copy still offers the block');
        self::assertNull($this->recordOf($original), 'the original is gone');
        self::assertSame(1, $this->connection()->table('block_types')->where('slug', '=', 'shop_tile')->count());
    }

    public function testAConflictRefusesTheWholeSettingsSave(): void
    {
        $name = $this->installed(self::FILES)->name;
        $types = $this->container()->get(BlockTypeRepository::class);
        $types->create(['slug' => 'shop_tile', 'label' => 'Mine',
                'schema' => [['name' => 'price', 'type' => 'string']]]);
        $before = $this->stored();
        $answer = $this->save(['theme' => $name, 'site_name' => 'Other']);
        self::assertSame(409, $answer->getStatusCode());
        self::assertStringContainsString('shop_tile', (string) $answer->getContent());
        self::assertStringContainsString('price', (string) $answer->getContent());
        self::assertSame($before, $this->stored());
    }

    public function testTheLiveLockMustBeAvailableWhenAReplacementAlsoHidesContent(): void
    {
        $this->blocksToLose();
        $this->region('footer', [self::card()]);
        $name = $this->installed(['templates/blocks/lostcard.twig' => 'card'])->name;
        $this->choose($name);
        $before = $this->versionsOnDisk($name);
        $review = $this->replaceReview($name, 'new', self::FILES);
        self::assertNotNull($review->search);
        $busy = $this->createMock(LiveContentLock::class);
        $busy->expects(self::once())->method('whileNobodyWrites')->willThrowException(new LiveContentBusy());
        try {
            $this->services()->changes(live: $busy)->replace($review->token, self::ADA, true, $review->search);
            self::fail('The live lock is required');
        } catch (LiveContentBusy) {
            self::assertFalse($this->hasTile());
            self::assertSame($before, $this->versionsOnDisk($name));
        }
        $this->services()->changes()->replace($review->token, self::ADA, true, $review->search);
        self::assertTrue($this->hasTile());
    }

    public function testRestoringAHandCopiedFolderStillLeavesOutItsBrokenParts(): void
    {
        $name = $this->copiedByHand('old', ['blocks/shop_tile.json' => self::FILES['blocks/shop_tile.json']]);
        $this->choose($name);
        $this->replaceWith($name, 'new');
        $this->putBack($name);
        self::assertSame('old', $this->homeOf($name));
        self::assertFalse($this->hasTile());
        self::assertFalse($this->container()->get(BlockRegistry::class)->knows($name));
    }

    public function testRestoreKeepsNewerOptionsAndAnUnchangedDefinitionDoesNotWait(): void
    {
        $files = static function (array $values): array {
            $field = ['name' => 'size', 'type' => 'enum', 'enum' => $values];
            return ['blocks/shop_tile.json' => json_encode([
                'format' => 1, 'label' => 'Shop tile', 'fields' => [$field],
            ], JSON_THROW_ON_ERROR)] + self::FILES;
        };
        $name = $this->installed($files(['a']))->name;
        self::assertSame(200, $this->save(['theme' => $name])->getStatusCode());
        $this->replaceWith($name, 'new', $files(['a', 'b']));
        $this->putBack($name);
        $row = $this->container()->get(BlockTypeRepository::class)->findBySlug('shop_tile');
        self::assertSame(['a', 'b'], $row['schema'][0]['enum']);
        $review = $this->replaceReview($name, 'newer', $files(['a']));
        $steps = [];
        $this->services()->changes(static function (string $at) use (&$steps): void {
            $steps[] = $at;
        })->replace($review->token, self::ADA, true);
        self::assertNotContains('content locked', $steps);
        self::assertSame('newer', $this->homeOf($name));
    }

    public static function failures(): iterable
    {
        foreach (['waiting', 'content locked', 'looked', 'written', 'lost lock', 'confirmed version'] as $step) {
            yield $step => [$step];
        }
    }

    #[DataProvider('failures')]
    public function testAFailureAtEachStepChangesNothing(string $step): void
    {
        $name = $this->installed(['templates/index.twig' => 'old'])->name;
        $this->choose($name);
        $before = $this->versionsOnDisk($name);
        $review = $this->replaceReview($name, 'new', self::FILES);
        $lock = new HeldThemeLock();
        $pause = function (string $at) use ($step, $lock): void {
            if ($step === 'lost lock' && $at === 'written') {
                self::assertTrue($this->connection()->hasActiveTransaction());
                self::assertTrue($this->hasTile());
                self::assertSame(0, $this->connection()->table('theme_confirmations')->count());
                $lock->lostAfter = 0;
            } elseif ($at === $step) {
                throw new \LogicException('stop here');
            }
        };
        try {
            $this->services()->changes($pause, $lock)->replace($review->token, self::ADA, true);
            self::fail('Change went ahead');
        } catch (ThemeChangeLockLost) {
            self::assertSame('lost lock', $step);
        } catch (\LogicException $e) {
            self::assertSame('stop here', $e->getMessage());
        }
        $this->container()->get(ThemeChangeLock::class)->exclusive(static fn () => null);
        self::assertFalse($this->hasTile());
        self::assertFalse($this->container()->get(BlockRegistry::class)->knows($name));
        self::assertSame('old', $this->homeOf($name));
        self::assertSame($before, $this->versionsOnDisk($name));
    }

    public function testNoAnswerAfterCommitDirectsTheOwnerToAppearance(): void
    {
        $name = $this->installed()->name;
        $this->choose($name);
        $review = $this->replaceReview($name, 'new', self::FILES);
        $lock = $this->container()->get(ThemeChangeLock::class);
        $waiting = new WaitingVersions(
            $this->themesDir(),
            $this->connection(),
            $lock,
            static fn () => throw new \PDOException('offline'),
        );
        $made = $this->services()->changes(waiting: $waiting)->replace($review->token, self::ADA, true);
        self::assertStringContainsString('Appearance', (string) $made->notice);
        self::assertNotNull((new ThemeRecords($this->themesDir()))->waiting($name));
        self::assertTrue($this->hasTile());
        self::assertSame('new', $this->homeOf($name));
        $lock->exclusive(static fn () => null);
        self::assertNull((new ThemeRecords($this->themesDir()))->waiting($name));
    }
}
