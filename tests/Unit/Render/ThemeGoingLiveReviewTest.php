<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\TestCase;
use Thallo\Contracts\ThemeBlocks\BlockDefinition;
use Thallo\Contracts\ThemeBlocks\BlockPlan;
use Thallo\Contracts\ThemeBlocks\BlockShape;
use Thallo\Contracts\ThemeBlocks\ThemeChoicePlan;
use Thallo\Render\Themes\ThemeGoingLivePlan;

/** What a new version does to the blocks, said by block, and where there are workspaces, in which. */
final class ThemeGoingLiveReviewTest extends TestCase
{
    public function testEachRowNamesItsWorkspaceWhereTheSiteHasWorkspaces(): void
    {
        $plan = new ThemeGoingLivePlan(
            [
                'a-uuid' => self::choice([self::plan('tile', created: true)], ['tile' => 2]),
                'b-uuid' => self::choice([self::plan('tile', notices: ['Changed.'], away: ['old'])]),
            ],
            workspaces: ['a-uuid' => 'Shop', 'b-uuid' => 'Blog'],
        );

        $blocks = $plan->review();

        self::assertSame([['slug' => 'tile', 'label' => 'Tile', 'workspace' => 'Shop']], $blocks['added']);
        self::assertSame(['Blog: Changed.'], $blocks['changed'][0]['notices']);
        self::assertSame(
            [['slug' => 'tile', 'label' => 'Tile', 'field' => 'old', 'workspace' => 'Blog']],
            $blocks['migrated_away'],
        );
        self::assertSame('Shop', $blocks['lacking'][0]['workspace']);
    }

    public function testOneWorkspaceOfManyIsNamedAllTheSame(): void
    {
        $plan = new ThemeGoingLivePlan(
            ['a-uuid' => self::choice([self::plan('tile', notices: ['Changed.'])], ['tile' => 1])],
            workspaces: ['a-uuid' => 'Shop'],
        );

        $blocks = $plan->review();

        self::assertSame(['Shop: Changed.'], $blocks['changed'][0]['notices']);
        self::assertSame('Shop', $blocks['lacking'][0]['workspace']);
    }

    public function testASingleSiteNamesNoWorkspace(): void
    {
        $plan = new ThemeGoingLivePlan(
            ['' => self::choice([self::plan('tile', notices: ['Changed.'], away: ['old'])], ['tile' => 1])],
        );

        $blocks = $plan->review();

        self::assertSame(['Changed.'], $blocks['changed'][0]['notices']);
        self::assertNull($blocks['lacking'][0]['workspace']);
        self::assertNull($blocks['migrated_away'][0]['workspace']);
    }

    public function testTheListsAreCappedAndSayHowManyMore(): void
    {
        $choices = [];
        foreach (range(1, 4) as $n) {
            $choices["w{$n}"] = self::choice([self::plan('tile', created: true)]);
        }
        $plan = new ThemeGoingLivePlan($choices, workspaces: ['w1' => 'A', 'w2' => 'B', 'w3' => 'C', 'w4' => 'D']);

        $blocks = $plan->review(most: 3);

        self::assertCount(3, $blocks['added']);
        self::assertSame(['added' => 1], $blocks['more']);
    }

    /** @param list<BlockPlan> $plans @param array<string,int> $lacking */
    private static function choice(array $plans, array $lacking = []): ThemeChoicePlan
    {
        return new ThemeChoicePlan('aurora', null, ['plans' => $plans, 'lacking' => $lacking]);
    }

    /** @param list<string> $notices @param list<string> $away */
    private static function plan(
        string $slug,
        bool $created = false,
        array $notices = [],
        array $away = [],
    ): BlockPlan {
        $definition = new BlockDefinition($slug, ucfirst($slug), [['name' => 'title', 'type' => 'string']]);
        $shape = new BlockShape($definition, $definition);
        return new BlockPlan($definition, $shape, $notices, true, $created, $away);
    }
}
