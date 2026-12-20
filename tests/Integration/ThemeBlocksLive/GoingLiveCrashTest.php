<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocksLive;

use PHPUnit\Framework\Attributes\DataProvider;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Tests\Integration\ThemeReplacement\ReplacedThemes;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\ChildProcesses;
use Thallo\Render\Themes\Store\ThemeRecords;

final class GoingLiveCrashTest extends AppTestCase
{
    use ChildProcesses;
    use ReplacedThemes;

    protected function tearDown(): void
    {
        foreach ($this->installed as $name) {
            @unlink("{$this->themesDir()}/.installed/{$name}.waiting.json");
        }
        $this->removeReviewedThemes();
        parent::tearDown();
    }

    public static function steps(): iterable
    {
        $steps = [
            'save' => ['found', 'looked', 'written', 'stored', 'committed'],
            'replace' => ['placed', 'waiting', 'content locked', 'looked', 'written', 'confirmed version',
                'committed', 'settled'],
        ];
        foreach ($steps as $action => $points) {
            foreach ($points as $step) {
                yield "{$action} {$step}" => [$action, $step];
            }
        }
    }

    #[DataProvider('steps')]
    public function testKilledAtEachStepOfASaveAndOfAReplace(string $action, string $step): void
    {
        $save = $action === 'save';
        $name = $this->installed($save ? GoingLiveTest::FILES : ['templates/index.twig' => 'old'])->name;
        $this->choose($save ? 'default' : $name);
        $token = $save ? '-' : $this->replaceReview($name, 'new', GoingLiveTest::FILES)->token;
        $child = $this->startChild('going_live_child.php', [$action, $step, $name, $token, $this->smallDefault()]);
        try {
            $child->waitFor($step);
        } finally {
            $child->kill();
        }
        $new = in_array($step, ['committed', 'settled'], true);
        $types = $this->container()->get(BlockTypeRepository::class);
        self::assertSame($new, $types->findBySlug('shop_tile') !== null);
        self::assertSame($new, $this->connection()->table('theme_blocks')->where(['theme' => $name])->count() === 1);
        if ($save) {
            $row = $this->connection()->table('settings')->where(['key' => 'theme'])->first();
            self::assertSame($new ? $name : 'default', ((array) $row)['value']);
        } else {
            self::assertSame($new ? 'new' : 'old', $this->homeOf($name));
            $this->container()->get(ThemeChangeLock::class)->exclusive(static fn () => null);
            self::assertNull((new ThemeRecords($this->themesDir()))->waiting($name));
            self::assertSame($new ? 'new' : 'old', $this->homeOf($name));
        }
    }
}
