<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Content\Blocks;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Thallo\Contracts\Style\StyleTargets;
use Thallo\Contracts\ThemeBlocks\BlockConflict;
use Thallo\Contracts\ThemeBlocks\BlockDefinition;
use Thallo\Contracts\ThemeBlocks\BlockPlan;
use Thallo\Core\Content\Blocks\Theme\BlockShape;
use Thallo\Core\Content\Blocks\Theme\BlockUpdateRules;
use Thallo\Core\Content\Schema\ContentTypeSchema;

final class BlockUpdateRulesTest extends TestCase
{
    private const TITLE = ['name' => 'title', 'type' => 'string'];
    private const COUNT = ['name' => 'count', 'type' => 'number'];
    private const MODE = ['name' => 'mode', 'type' => 'enum', 'enum' => ['a', 'b']];
    private const ITEMS = ['name' => 'items', 'type' => 'blocks'];

    private static function block(array $fields, array $meta = []): BlockDefinition
    {
        return new BlockDefinition('shop_tile', $meta['label'] ?? 'Tile', $fields, ...array_diff_key(
            $meta,
            ['label' => true],
        ));
    }

    private static function plan(
        BlockShape $now,
        BlockDefinition $wanted,
        ?BlockDefinition $last,
        string $theme = 'alpha',
        array $away = [],
    ): BlockPlan {
        $plan = BlockUpdateRules::apply($now, $wanted, $last, $theme, $away);
        self::assertInstanceOf(BlockPlan::class, $plan, $plan->why ?? '');
        self::assertSame($plan->stored, $plan->shape->stored);
        ContentTypeSchema::fromArray($plan->stored->fields, block: true);
        return $plan;
    }

    /** Old and new file, expected stored fields (null for refusal), with the site's edits beside each. */
    public static function contract(): iterable
    {
        $t = self::TITLE;
        $r = $t + ['required' => true];
        $d = $r + ['default' => 'Old'];
        $n = self::COUNT;
        $e = self::MODE;
        $three = ['enum' => ['a', 'b', 'c']] + $e;
        $children = self::ITEMS + ['block_types' => ['heading']];
        $more = self::ITEMS + ['block_types' => ['heading', 'image']];
        $asset = ['name' => 'photo', 'type' => 'asset'];
        $ref = ['name' => 'post', 'type' => 'reference'];
        $extra = ['name' => 'local', 'type' => 'string'];
        $number = $n + ['required' => true, 'default' => 0];
        $newDefault = $r + ['default' => 'New'];
        $own = $r + ['default' => 'Here'];
        $cases = [
            'optional appended' => [[$t], [$n, $t], [$t, $n]],
            'required with zero' => [[$t], [$t, $number], [$t, $number]],
            'required without default' => [[$t], [$t, $n + ['required' => true]], null],
            'new option' => [[$e], [$three], [$three]],
            'optional now' => [[$r], [$t], [$t]],
            'optional loses unusable default' => [[$d], [$t], [$t]],
            'wider limits' => [[$n + ['min' => 1, 'max' => 5]], [$n + ['min' => 0]], [$n + ['min' => 0]]],
            'more children' => [[$children], [$more], [$more]],
            'all children' => [[$children], [self::ITEMS], [self::ITEMS]],
            'now required' => [[$t], [$d], [$d]],
            'now required without default' => [[$t], [$r], null],
            'changed default' => [[$d], [$newDefault], [$newDefault], [$own], [$own]],
            'removed default' => [[$d], [$r], [$d], [$own], [$own]],
            'gone' => [[$r], [], [$t]],
            'gone slot' => [[self::ITEMS + ['required' => true]], [], [self::ITEMS]],
            'renamed' => [[$r], [$extra], [$t, $extra]],
            'type' => [[$t], [['type' => 'number'] + $t], null],
            'lost option' => [[$three], [$e], null],
            'minimum' => [[$n], [$n + ['min' => 1]], null],
            'maximum' => [[$n + ['max' => 5]], [$n + ['max' => 4]], null],
            'pattern' => [[$t], [$t + ['pattern' => '[a-z]+']], null],
            'relaxed pattern' => [[$t + ['pattern' => '[a-z]+']], [$t], [$t]],
            'several to one' => [[$asset + ['multiple' => true]], [$asset], null],
            'fewer items' => [[$asset + ['multiple' => true]], [$asset + ['multiple' => true, 'max_items' => 2]], null],
            'reference' => [[$ref + ['reference_type' => 'page']], [$ref + ['reference_type' => 'post']], null],
            'lost child type' => [[$more], [$children], null],
            'enforced list' => [[$children], [$children + ['enforce_block_types' => true]], null],
            'label' => [[$t], [$t + ['label' => 'New']], [$t + ['label' => 'New']],
                [$t + ['label' => 'Local']], [$t + ['label' => 'Local']]],
            'site field' => [[$t], [$t], [$t], [$t, $extra], [$t, $extra]],
            'same name, compatible' => [[], [$three], [$three], [$e], [$three]],
            'same name, incompatible' => [[], [$n], [$n], [['type' => 'string'] + $n], null],
        ];
        foreach ($cases as $name => $case) {
            [$before, $after, $expected] = $case;
            yield "{$name} untouched" => [$before, $after, $before, $expected, $name];
            // An independent local field must survive even when a theme changes something else.
            $local = ['name' => 'site_field', 'type' => 'boolean'];
            $stored = $case[3] ?? [$local, ...$before];
            $out = count($case) > 4 ? $case[4] : ($expected === null ? null : [$local, ...$expected]);
            yield "{$name} site edit" => [$before, $after, $stored, $out, $name];
        }
    }

    #[DataProvider('contract')]
    public function testTheContract(array $before, array $after, array $stored, ?array $out, string $case): void
    {
        $last = self::block($before);
        $now = new BlockShape(self::block($stored), $last, []);
        $wanted = self::block($after);
        if ($out === null) {
            $bad = BlockUpdateRules::apply($now, $wanted, $last, 'alpha', []);
            self::assertInstanceOf(BlockConflict::class, $bad);
            self::assertSame('shop_tile', $bad->block);
            self::assertNotEmpty($bad->field);
            self::assertStringContainsString($bad->field, $bad->why);
            self::assertStringContainsString('shop_tile', $bad->why);
            self::assertStringContainsString('new field', $bad->why);
            if ($bad->ownerCanMigrate) {
                self::assertStringContainsString('rename', $bad->why);
                self::assertStringContainsString('delete', $bad->why);
                self::assertStringContainsString('what is in it', $bad->why);
            }
            return;
        }
        $plan = self::plan($now, $wanted, $last);
        self::assertSame(self::block($out)->toArray(), $plan->stored->toArray());
        self::assertSame($now->stored->toArray() !== $plan->stored->toArray(), $plan->changes);
        if (in_array($case, ['gone', 'gone slot', 'renamed'], true)) {
            self::assertStringContainsString($before[0]['name'], implode(' ', $plan->notices));
        }
        if ($case === 'changed default' && $before === $stored) {
            self::assertStringContainsString('default', implode(' ', $plan->notices));
        }
        $again = self::plan($plan->shape, $wanted, $wanted);
        self::assertFalse($again->changes);
        self::assertEquals($plan->shape, $again->shape);
    }

    public function testReturningNeverFailsBecauseOfAnotherTheme(): void
    {
        $title = self::TITLE + ['required' => true];
        $mode = self::MODE + ['required' => true];
        $other = ['enum' => ['a', 'b', 'c'], 'default' => 'c'] + $mode;
        $a = self::block([$title, $mode, self::COUNT + ['max' => 5]], ['icon' => 'star']);
        $b = self::block([$other, self::COUNT + ['max' => 10], self::ITEMS], ['icon' => 'sun', 'label' => 'B']);
        $first = self::plan(new BlockShape($a, $a, []), $b, null, 'beta');
        self::assertFalse($first->stored->fields[0]['required'] ?? false);
        self::assertSame('beta', $first->shape->setBy['field.title.required']);
        $back = self::plan($first->shape, $a, $a);
        self::assertSame('Tile', $back->stored->label);
        self::assertSame('star', $back->stored->icon);
        self::assertSame('alpha', $back->shape->setBy['field.title.required']);
        self::assertSame('beta', $back->shape->setBy['field.mode.default']);
        self::assertSame('beta', $back->shape->setBy['field.mode.enum.c']);
        $expected = self::block([$title, $other, self::COUNT + ['max' => 10], self::ITEMS]);
        self::assertSame($expected->toArray()['fields'], $back->stored->toArray()['fields']);
        $again = self::plan($back->shape, $b, $b, 'beta');
        self::assertEquals($first->stored, $again->stored);
    }

    public function testWhatTheSiteSetStaysThroughThereAndBack(): void
    {
        $field = self::TITLE + ['required' => true, 'default' => 'A'];
        $a = self::block([$field], ['icon' => 'a']);
        $site = self::block([['default' => 'Mine', 'label' => 'Local'] + $field], [
            'icon' => 'mine', 'label' => 'Mine',
        ]);
        $b = self::block([['default' => 'B', 'label' => 'Other'] + $field], ['icon' => 'b', 'label' => 'Other']);
        $there = self::plan(new BlockShape($site, $a, []), $b, null, 'beta');
        $back = self::plan($there->shape, $a, $a);
        foreach ([$there, $back] as $plan) {
            self::assertEquals($site, $plan->stored);
            self::assertNotEquals($site, $plan->shape->byThemes);
        }
        $optional = self::block([self::TITLE]);
        $back = self::plan(new BlockShape($optional, $a, []), $a, $a);
        self::assertEquals($optional, $back->stored);
    }

    public function testAReturnWithAChangedFileIsHeldToTheRulesForThatChangeAlone(): void
    {
        $a = self::block([self::TITLE + ['required' => true], self::MODE]);
        $b = self::block([self::TITLE, ['enum' => ['a', 'b', 'c']] + self::MODE]);
        $now = new BlockShape($b, $b, ['field.title.required' => 'beta']);
        $ok = self::plan($now, self::block($a->fields, ['label' => 'New']), $a);
        self::assertTrue($ok->stored->fields[0]['required']);
        self::assertSame(['a', 'b', 'c'], $ok->stored->fields[1]['enum']);
        $bad = self::block([$a->fields[0], ['enum' => ['a']] + self::MODE]);
        $result = BlockUpdateRules::apply($now, $bad, $a, 'alpha', []);
        self::assertInstanceOf(BlockConflict::class, $result);
        self::assertSame('mode', $result->field);
        self::assertTrue($result->ownerCanMigrate);
    }

    public function testAFieldMigratedAwayStaysAwayUnlessItIsDeclaredDifferently(): void
    {
        $a = self::block([self::TITLE]);
        $now = new BlockShape(self::block([self::COUNT]), $a, []);
        $kept = self::plan($now, $a, $a, away: ['title']);
        self::assertEquals($now->stored, $kept->stored);
        self::assertStringContainsString('title', implode(' ', $kept->notices));
        $replacement = ['name' => 'title', 'type' => 'number'];
        $next = self::plan($now, self::block([$replacement]), $a, away: ['title']);
        self::assertSame([self::COUNT, $replacement], $next->stored->fields);
        self::assertSame('alpha', $next->shape->setBy['field.title.type']);
    }

    public function testARestoreTakesNothingAway(): void
    {
        $v1 = self::block([self::MODE, self::COUNT + ['max' => 5], self::TITLE], ['label' => 'First']);
        $more = ['enum' => ['a', 'b', 'c']] + self::MODE;
        $raised = self::COUNT + ['max' => 10];
        $sub = ['name' => 'sub', 'type' => 'string'];
        $v2 = self::block([$more, $raised, self::TITLE + ['label' => 'Heading'], $sub], ['label' => 'Second']);
        $update = self::plan(BlockShape::introduced($v1, 'alpha'), $v2, $v1);

        // The site migrated title away after the update.
        $live = self::block([$more, $raised, $sub], ['label' => 'Second']);
        $now = new BlockShape($live, $update->shape->byThemes, $update->shape->setBy);
        $replace = BlockUpdateRules::apply($now, $v1, $v2, 'alpha', ['title']);
        self::assertInstanceOf(BlockConflict::class, $replace);
        self::assertSame('mode', $replace->field);

        $restore = BlockUpdateRules::apply($now, $v1, lastApplied: $v1, theme: 'alpha', migratedAway: ['title']);
        self::assertInstanceOf(BlockPlan::class, $restore, $restore->why ?? '');
        self::assertSame('First', $restore->stored->label);
        self::assertSame($live->toArray()['fields'], $restore->stored->toArray()['fields']);
        self::assertStringContainsString('sub', implode(' ', $restore->notices));
        self::assertStringContainsString('title', implode(' ', $restore->notices));
    }

    public function testItIsStable(): void
    {
        $a = self::block([self::TITLE]);
        $b = self::block([self::TITLE, self::MODE], ['icon' => 'b']);
        $first = self::plan(BlockShape::introduced($a, 'alpha'), $b, $a);
        self::assertTrue($first->changes);
        $again = self::plan($first->shape, $b, $b);
        self::assertFalse($again->changes);
        self::assertEquals($first->shape, $again->shape);
        self::assertSame([], $again->notices);
        self::assertEquals($a, self::block([self::TITLE]));
    }

    public function testASiteMadeBlockGetsOnlyFieldsAndOptions(): void
    {
        $a = self::block([self::TITLE, self::MODE]);
        $mine = self::block($a->fields, ['label' => 'Mine', 'icon' => 'my-icon']);
        $first = self::plan(new BlockShape($mine, null, []), $a, null);
        self::assertEquals($mine, $first->stored);
        $plus = ['enum' => ['a', 'b', 'c']] + self::MODE;
        $new = self::block([self::TITLE + ['label' => 'New'], $plus, self::COUNT], [
            'label' => 'New', 'styleCapabilities' => ['colors'],
        ]);
        $next = self::plan($first->shape, $new, $a);
        $expected = self::block([self::TITLE, $plus, self::COUNT]);
        self::assertSame($expected->toArray()['fields'], $next->stored->toArray()['fields']);
        self::assertSame('Mine', $next->stored->label);
        self::assertSame('my-icon', $next->stored->icon);
        self::assertNull($next->stored->styleCapabilities);
        self::assertNull($next->shape->byThemes);
        $other = self::block([self::COUNT]);
        $conflict = BlockUpdateRules::apply($first->shape, $other, null, 'beta', []);
        self::assertInstanceOf(BlockConflict::class, $conflict);
        self::assertSame('title', $conflict->field);
        $styled = self::block($a->fields, ['styleCapabilities' => ['colors']]);
        self::assertInstanceOf(BlockConflict::class, BlockUpdateRules::apply($first->shape, $styled, null, 'b', []));
    }

    /** The admin and a block file write the same settings in their own order, and none as null or []. */
    public function testASiteMadeBlockWithTheSameStyleSettingsIsSharedInAnyOrder(): void
    {
        $mine = self::block([self::TITLE], [
            'styleCapabilities' => ['spacing', 'colors'],
            'styleTargets' => StyleTargets::root('box', ['spacing', 'colors']),
        ]);
        $file = self::block([self::TITLE], [
            'styleCapabilities' => ['colors', 'spacing'],
            'styleTargets' => StyleTargets::root('box', ['colors', 'spacing']),
        ]);
        $shared = self::plan(new BlockShape($mine, null, []), $file, null);
        self::assertSame(['spacing', 'colors'], $shared->stored->styleCapabilities, 'the site keeps its own');

        $none = self::block([self::TITLE]);
        self::plan(new BlockShape($none, null, []), self::block([self::TITLE], ['styleCapabilities' => []]), null);

        $more = self::block([self::TITLE], [
            'styleCapabilities' => ['colors', 'spacing', 'radius'],
            'styleTargets' => StyleTargets::root('box', ['colors', 'spacing', 'radius']),
        ]);
        self::assertInstanceOf(BlockConflict::class, BlockUpdateRules::apply(
            new BlockShape($mine, null, []),
            $more,
            null,
            'alpha',
            [],
        ));
    }

    public function testASiteMadeBlockGetsNewInnerBlockChoicesWithoutUndoingLocalEdits(): void
    {
        $before = self::block([self::ITEMS + ['block_types' => ['heading', 'image']]]);
        $wanted = self::block([self::ITEMS + ['block_types' => ['heading', 'image', 'button']]]);
        $local = self::ITEMS + ['block_types' => ['heading', 'video'], 'label' => 'Mine'];
        $now = new BlockShape(self::block([$local]), null);
        $update = self::plan($now, $wanted, $before);
        $expected = $local;
        $expected['block_types'][] = 'button';
        self::assertSame([$expected], $update->stored->fields);
        self::assertSame('alpha', $update->shape->setBy['field.items.block_types.button']);
        self::assertNull($update->shape->byThemes);
        self::assertFalse(self::plan($update->shape, $wanted, $wanted)->changes);

        // An empty list already allows every inner block.
        $all = new BlockShape(self::block([self::ITEMS]), null);
        self::assertFalse(self::plan($all, $wanted, $before)->changes);
    }

    public function testOwnerChangesToOneOptionDoNotFreezeTheWholeList(): void
    {
        $before = self::MODE + ['enum_labels' => ['a' => 'A', 'b' => 'B']];
        $mine = ['enum' => ['a', 'b', 'local'], 'enum_labels' => ['a' => 'Mine', 'b' => 'B']] + $before;
        $new = ['enum' => ['a', 'b', 'c'], 'enum_labels' => ['a' => 'New A', 'b' => 'New B', 'c' => 'C']] + $before;
        $a = self::block([$before]);
        $now = new BlockShape(self::block([$mine]), $a);
        $plan = self::plan($now, self::block([$new]), $a);
        self::assertSame(['a', 'b', 'local', 'c'], $plan->stored->fields[0]['enum']);
        self::assertSame(['a' => 'Mine', 'b' => 'New B', 'c' => 'C'], $plan->stored->fields[0]['enum_labels']);
        self::assertSame(['a', 'b', 'c'], $plan->shape->byThemes->fields[0]['enum']);
        self::assertSame('alpha', $plan->shape->setBy['field.mode.enum_labels.b']);
    }

    public function testWideningOneBoundLeavesASeparateSiteEditAlone(): void
    {
        $a = self::block([self::COUNT + ['min' => 1, 'max' => 10]]);
        $site = self::block([self::COUNT + ['min' => 0, 'max' => 10]]);
        $b = self::block([self::COUNT + ['min' => -1, 'max' => 15]]);
        $plan = self::plan(new BlockShape($site, $a), $b, $a);
        self::assertSame(['min' => 0, 'max' => 15], array_intersect_key(
            $plan->stored->fields[0],
            ['min' => true, 'max' => true],
        ));
        self::assertSame(1, $plan->shape->byThemes->fields[0]['min']);
    }

    public function testASiteAddedOptionAndAWiderRangeSurviveANewerFileFromAReturningTheme(): void
    {
        $a = self::block([self::COUNT + ['max' => 10], self::MODE]);
        $b = self::block([self::COUNT + ['max' => 20], ['enum' => ['a', 'b', 'c']] + self::MODE]);
        $here = self::block([self::COUNT + ['max' => 20], ['enum' => ['a', 'b', 'c', 'local']] + self::MODE]);
        $new = self::block([self::COUNT + ['max' => 15], ['enum' => ['a', 'b', 'd']] + self::MODE]);
        $plan = self::plan(new BlockShape($here, $b), $new, $a);
        self::assertSame(20, $plan->stored->fields[0]['max']);
        self::assertSame(['a', 'b', 'c', 'local', 'd'], $plan->stored->fields[1]['enum']);
    }

    public function testANewRequiredFieldMustSupportItsDefault(): void
    {
        $a = self::block([self::TITLE]);
        $bad = self::block([self::ITEMS + ['required' => true, 'default' => 'text']]);
        $result = BlockUpdateRules::apply(new BlockShape($a, $a), $bad, $a, 'alpha', []);
        self::assertInstanceOf(BlockConflict::class, $result);
        self::assertFalse($result->ownerCanMigrate);
    }

    public function testAddingAChoiceDoesNotTakeOverALocalField(): void
    {
        $a = self::block([]);
        $site = self::block([self::MODE]);
        $want = self::block([['enum' => ['a', 'b', 'c']] + self::MODE]);
        $add = self::plan(new BlockShape($site, $a), $want, $a);
        self::assertSame([], $add->shape->byThemes->fields);
        self::assertSame('alpha', $add->shape->setBy['field.mode.enum.c']);
        $back = self::plan($add->shape, $want, $want);
        self::assertFalse($back->changes);
    }

    public function testAnUnchangedThemeCannotOverwriteALocalChangeToAFieldType(): void
    {
        $a = self::block([self::TITLE + ['required' => true, 'default' => 'Tile']]);
        $local = self::block([['name' => 'title', 'type' => 'number', 'required' => true]]);
        $plan = self::plan(new BlockShape($local, $a), $a, $a);
        self::assertEquals($local, $plan->stored);
    }

    public function testAReturnRestoresTheOwnersDefaultAfterTheFieldWasOptional(): void
    {
        $a = self::block([self::TITLE + ['required' => true, 'default' => 'A']]);
        $site = self::block([self::TITLE + ['required' => true, 'default' => 'Here']]);
        $b = self::block([]);
        $away = self::plan(new BlockShape($site, $a), $b, null, 'beta');
        self::assertSame([self::TITLE], $away->stored->fields);
        $again = self::plan($away->shape, $b, $b, 'beta');
        $back = self::plan($again->shape, $a, $a);
        self::assertEquals($site, $back->stored);
        self::assertEquals($a, $back->shape->byThemes);
    }

    public function testAReturnKeepsAnEarlierDefaultEvenAcrossAnOptionalInterval(): void
    {
        $required = self::TITLE + ['required' => true];
        $a = self::block([$required]);
        $b = self::block([$required + ['default' => 'B']]);
        $there = self::plan(BlockShape::introduced($a, 'alpha'), $b, null, 'beta');
        $away = self::plan($there->shape, self::block([]), null, 'other');
        $back = self::plan($away->shape, $a, $a);
        self::assertEquals($b, $back->stored);
        self::assertSame('beta', $back->shape->setBy['field.title.default']);
    }

    public function testMigratingAFieldClearsObsoleteOptionOwnership(): void
    {
        $a = self::block([self::MODE]);
        $old = BlockShape::introduced($a, 'alpha');
        $now = new BlockShape(self::block([]), $a, $old->setBy);
        $new = self::block([['name' => 'mode', 'type' => 'string']]);
        $plan = self::plan($now, $new, $a, away: ['mode']);
        self::assertArrayNotHasKey('field.mode.enum.a', $plan->shape->setBy);
    }

    public function testAPreviouslyRemovedStyleStaysRemovedOnReturn(): void
    {
        $a = self::block([], ['styleCapabilities' => ['colors']]);
        $local = self::block([], ['styleCapabilities' => []]);
        $b = self::block([], ['styleCapabilities' => ['spacing']]);
        $there = self::plan(new BlockShape($local, $a), $b, null, 'beta');
        self::assertSame(['spacing'], $there->stored->styleCapabilities);
        $back = self::plan($there->shape, $a, $a);
        self::assertSame([], $back->stored->styleCapabilities);
    }

    public function testSharingDoesNotTreatAnOwnersExtraOptionAsADeletion(): void
    {
        $a = self::block([self::MODE]);
        $local = self::block([['enum' => ['a', 'b', 'local']] + self::MODE]);
        $b = self::block([['enum' => ['a', 'b', 'c']] + self::MODE]);
        $there = self::plan(new BlockShape($local, $a), $b, null, 'beta');
        self::assertSame(['a', 'b', 'local', 'c'], $there->stored->fields[0]['enum']);
    }

    public function testEachPresentationPartKeepsItsOwnOwner(): void
    {
        $a = self::block([], ['icon' => 'a', 'category' => 'old', 'description' => 'old']);
        $new = [
            'label' => 'New', 'icon' => 'b', 'category' => 'new', 'description' => 'new',
            'styleCapabilities' => ['spacing'], 'starterContent' => ['title' => 'Hi'],
        ];
        $b = self::block([], $new);
        $plain = self::plan(new BlockShape($a, $a, []), $b, $a);
        self::assertEquals($b, $plain->stored);
        $local = self::block([], [
            'icon' => 'mine', 'category' => 'here', 'description' => 'here', 'label' => 'Here',
            'styleCapabilities' => ['colors'], 'starterContent' => ['title' => 'Local'],
        ]);
        $plan = self::plan(new BlockShape($local, $a, []), $b, $a);
        self::assertSame('Here', $plan->stored->label);
        self::assertSame('mine', $plan->stored->icon);
        self::assertSame('here', $plan->stored->description);
        self::assertSame('here', $plan->stored->category);
        self::assertSame($local->starterContent, $plan->stored->starterContent);
        self::assertContains('colors', $plan->stored->styleCapabilities);
        self::assertContains('spacing', $plan->stored->styleCapabilities);
        self::assertSame(['spacing'], $plan->shape->byThemes->styleCapabilities);
        $back = self::plan($plan->shape, $a, $a);
        self::assertSame(['colors'], $back->stored->styleCapabilities);
        self::assertStringContainsString('colors', implode(' ', $plan->notices));
    }
}
