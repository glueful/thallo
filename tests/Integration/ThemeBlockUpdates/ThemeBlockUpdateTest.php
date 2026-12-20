<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlockUpdates;

use PHPUnit\Framework\Attributes\DataProvider;
use Thallo\Contracts\Delivery\EntryTargetResolver;
use Thallo\Contracts\ThemeBlocks\ThemeBlockRepairs;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Blocks\Migration\BlockBackfillRunner;
use Thallo\Core\Content\Blocks\Migration\BlockMigrationService;
use Thallo\Core\Content\Validation\ValidationException;
use Thallo\Core\Tests\Integration\ThemeBlocksLive\ChangesOfTheme;
use Thallo\Core\Tests\Integration\ThemeReplacement\ReplacedThemes;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Unit\Content\Blocks\BlockUpdateRulesTest;
use Thallo\Render\RenderContextExtension;
use Thallo\Render\Themes\ThemeChangeRefused;
use Thallo\Render\Themes\ThemeReview;
use Thallo\Render\TwigFactory;

/**
 * Replace and Restore of a live theme follow the contract for a block's definition (spec: Updates), and what
 * was entered under one version is there, and shown, under the next.
 */
final class ThemeBlockUpdateTest extends AppTestCase
{
    use ChangesOfTheme;
    use ReplacedThemes {
        ReplacedThemes::choose insteadof ChangesOfTheme;
    }

    private const NOTE = [
        'blocks/shop_note.json' => '{"format":1,"label":"Note","fields":[{"name":"text","type":"string"}]}',
        'templates/blocks/shop_note.twig' => '[N:{{ data.text }}]',
    ];

    protected function tearDown(): void
    {
        foreach ($this->installed as $name) {
            @unlink("{$this->themesDir()}/.installed/{$name}.waiting.json");
        }
        $this->removeReviewedThemes();
        parent::tearDown();
    }

    /**
     * The theme's files for one version of `shop_tile`.
     *
     * @param list<array<string,mixed>> $fields
     * @return array<string,string>
     */
    private static function tile(array $fields, ?string $template = null): array
    {
        // The check wants each field of inner blocks drawn in an element of its own.
        $template ??= 'tile' . implode('', array_map(
            static fn (array $field): string => ($field['type'] ?? '') === 'blocks'
                ? "<i{{ slot_attrs('{$field['name']}') }}>{{ blocks(data.{$field['name']}|default([])) }}</i>"
                : '',
            $fields,
        ));
        return [
            'blocks/shop_tile.json' => json_encode(
                ['format' => 1, 'label' => 'Tile', 'fields' => $fields],
                JSON_THROW_ON_ERROR,
            ),
            'templates/blocks/shop_tile.twig' => $template,
        ];
    }

    /** @param array<string,string> $files */
    private function live(array $files): string
    {
        $this->replaceWorld();
        $name = $this->installed($files)->name;
        $answer = $this->save(['theme' => $name]);
        self::assertSame(200, $answer->getStatusCode(), (string) $answer->getContent());
        return $name;
    }

    /** @return list<array<string,mixed>> */
    private function storedFields(): array
    {
        $types = $this->container()->get(BlockTypeRepository::class);
        $types->resetSchemaMemo();
        return (array) $types->findBySlug('shop_tile')['schema'];
    }

    /** @param list<array<string,mixed>> $fields */
    private function editHere(array $fields): void
    {
        $this->connection()->table('block_types')->where('slug', '=', 'shop_tile')
            ->update(['schema' => json_encode($fields, JSON_THROW_ON_ERROR)]);
        $this->container()->get(BlockTypeRepository::class)->resetSchemaMemo();
    }

    /** @return array<string,mixed> the review's blocks */
    private static function blocksOf(ThemeReview $review): array
    {
        return $review->toArray()['blocks'] ?? [];
    }

    /** @param list<array<string,mixed>> $fields */
    private static function sameFields(array $expected, array $fields): void
    {
        $normal = static fn (array $list): array => array_map(static function (array $field): array {
            ksort($field);
            return $field;
        }, $list);
        self::assertSame($normal($expected), $normal($fields));
    }

    /** @param list<array<string,mixed>> $blocks */
    private function shown(array $blocks): string
    {
        $context = self::bootAppWithConfigOverride('render', ['cache_enabled' => false]);
        $extension = new RenderContextExtension(null, $context->getContainer()->get(EntryTargetResolver::class));
        $html = $extension->blocks($context->getContainer()->get(TwigFactory::class)->environment(), [], $blocks);
        return trim(strip_tags($html));
    }

    /** @return list<array<string,mixed>> the published body of the page */
    private function published(string $entry): array
    {
        $fields = json_decode((string) $this->row(
            'entry_versions',
            ['uuid' => $this->publishedVersionUuid($entry)],
        )['fields'], true, flags: JSON_THROW_ON_ERROR);
        return $fields['body'];
    }

    /** Replaces, confirming what visitors lose where the review asks. */
    private function replaceConfirmed(string $name, string $says, array $files): ThemeReview
    {
        $review = $this->replaceReview($name, $says, $files);
        $this->services()->changes()->replace($review->token, self::ADA, true, $review->search);
        return $review;
    }

    private function restoreConfirmed(string $name): ThemeReview
    {
        $review = $this->services()->reviews()->restore($name, self::ADA);
        $this->services()->changes()->restore($review->token, self::ADA, true, $review->search);
        return $review;
    }

    public static function contract(): iterable
    {
        return BlockUpdateRulesTest::contract();
    }

    #[DataProvider('contract')]
    public function testEachLineOfTheContractThroughARealReplace(
        array $before,
        array $after,
        array $stored,
        ?array $out,
        string $case,
    ): void {
        $name = $this->live(self::tile($before));
        if ($stored !== $before) {
            $this->editHere($stored);
        }
        $review = $this->replaceReview($name, 'two', self::tile($after));
        $blocks = self::blocksOf($review);
        if ($out === null) {
            self::assertFalse($review->installable(), $case);
            self::assertSame('shop_tile', $blocks['conflicts'][0]['block']);
            self::assertNotEmpty($blocks['conflicts'][0]['field']);
            try {
                $this->services()->changes()->replace($review->token, self::ADA, true);
                self::fail("{$case}: refused");
            } catch (ThemeChangeRefused $refusal) {
                self::assertSame(ThemeChangeRefused::CONFLICT, $refusal->reason);
                $what = 'shop_tile.' . $blocks['conflicts'][0]['field'];
                self::assertStringContainsString($what, $refusal->getMessage());
                self::assertStringContainsString('new field', $refusal->getMessage());
                self::sameFields($stored, $this->storedFields());
            }
            return;
        }
        self::assertTrue($review->installable(), $case . ' ' . json_encode($blocks));
        $this->services()->changes()->replace($review->token, self::ADA, true, $review->search);
        self::sameFields($out, $this->storedFields());
        $said = implode(' ', array_merge(...array_column($blocks['changed'] ?? [], 'notices')));
        if (in_array($case, ['gone', 'gone slot', 'renamed'], true)) {
            self::assertStringContainsString($before[0]['name'], $said, $case);
        }
    }

    public function testOneTwoOneTwoKeepsAndShowsEverything(): void
    {
        $title = ['name' => 'title', 'type' => 'string'];
        $one = self::NOTE + self::tile(
            [$title, ['name' => 'extras', 'type' => 'blocks']],
            '[T:{{ data.title }}|E:<i{{ slot_attrs("extras") }}>{{ blocks(data.extras|default([])) }}</i>]',
        );
        $two = self::NOTE + self::tile(
            [$title, ['name' => 'price', 'type' => 'string'], ['name' => 'items', 'type' => 'blocks']],
            '[T:{{ data.title }}|P:{{ data.price }}|I:<i{{ slot_attrs("items") }}>'
                . '{{ blocks(data.items|default([])) }}</i>]',
        );
        $note = static fn (string $id, string $text): array
            => ['id' => $id, 'type' => 'shop_note', 'data' => ['text' => $text], 'settings' => []];
        $name = $this->live($one);
        $tile = ['id' => 'tile00000001', 'type' => 'shop_tile', 'settings' => [],
            'data' => ['title' => 'Hat', 'extras' => [$note('note00000001', 'old')]]];
        $entry = $this->publishedWith([$tile]);

        $review = $this->replaceConfirmed($name, 'two', $two);
        self::assertNotNull($review->search, 'the extras the new version does not show');
        $tile['data'] += ['price' => '9', 'items' => [$note('note00000002', 'new')]];
        $this->saveBody($entry, [$tile]);
        $this->publisher()->publish($entry, 'en', self::USER);
        self::assertSame('[T:Hat|P:9|I:[N:new]]', $this->shown($this->published($entry)));

        $this->restoreConfirmed($name);
        self::assertSame('[T:Hat|E:[N:old]]', $this->shown($this->published($entry)));
        $this->replaceConfirmed($name, 'two again', $two);

        self::assertEquals($tile['data'], $this->published($entry)[0]['data'], 'in any order of keys');
        self::assertSame('[T:Hat|P:9|I:[N:new]]', $this->shown($this->published($entry)));
        self::assertSame(
            ['title', 'extras', 'price', 'items'],
            array_column($this->storedFields(), 'name'),
        );
    }

    public function testADroppedInnerBlocksFieldInUseAsksAndOneNotInUseDoesNot(): void
    {
        $one = self::NOTE + self::tile([['name' => 'extras', 'type' => 'blocks']]);
        $two = self::NOTE + self::tile([]);
        $name = $this->live($one);
        $empty = ['id' => 'tile00000001', 'type' => 'shop_tile', 'settings' => [], 'data' => ['extras' => []]];
        $this->publishedWith([$empty]);
        $quiet = $this->replaceReview($name, 'two', $two);
        self::assertNull($quiet->disappears?->asks ?: null, 'an empty field hides nothing');

        $note = ['id' => 'note00000001', 'type' => 'shop_note', 'data' => ['text' => 'x'], 'settings' => []];
        $full = ['data' => ['extras' => [$note]], 'id' => 'tile00000002'] + $empty;
        $this->publishedWith([$full], 'Full');
        $review = $this->replaceReview($name, 'two', $two);
        self::assertNotNull($review->search);
        try {
            $this->services()->changes()->replace($review->token, self::ADA, true);
            self::fail('Visitors would lose the notes in the extras.');
        } catch (ThemeChangeRefused $refusal) {
            self::assertSame(ThemeChangeRefused::WOULD_HIDE, $refusal->reason);
            self::assertStringContainsString('Tile › extras', $refusal->getMessage());
            self::assertSame(['shop_tile.extras' => 'Tile › extras'], $refusal->loss?->blocks);
        }
        $this->services()->changes()->replace($review->token, self::ADA, true, $review->search);
        self::assertSame(['extras'], array_column($this->storedFields(), 'name'), 'the field and its content stay');
    }

    public function testADroppedRequiredFieldDoesNotStopANewBlockFromBeingPublished(): void
    {
        $name = $this->live(self::tile([['name' => 'title', 'type' => 'string', 'required' => true]]));
        $this->replaceConfirmed($name, 'two', self::tile([]));
        $tile = ['id' => 'tile00000001', 'type' => 'shop_tile', 'settings' => [], 'data' => []];
        try {
            $entry = $this->publishedWith([$tile]);
        } catch (ValidationException $e) {
            self::fail('A field the theme dropped is no longer required: ' . $e->getMessage());
        }
        self::assertSame([], $this->published($entry)[0]['data']);
        self::assertFalse($this->storedFields()[0]['required'] ?? false);
    }

    public function testARefusalSaysWhatTheMigrationWouldDelete(): void
    {
        $three = ['name' => 'mode', 'type' => 'enum', 'enum' => ['a', 'b', 'c']];
        $name = $this->live(self::tile([$three]));
        $review = $this->replaceReview($name, 'two', self::tile([['enum' => ['a', 'b']] + $three]));
        $conflict = self::blocksOf($review)['conflicts'][0];
        self::assertSame(['shop_tile', 'mode'], [$conflict['block'], $conflict['field']]);
        try {
            $this->services()->changes()->replace($review->token, self::ADA, true);
            self::fail('An option removed is refused.');
        } catch (ThemeChangeRefused $refusal) {
            $said = $refusal->getMessage();
            self::assertStringContainsString('shop_tile.mode', $said);
            self::assertSame(1, substr_count($said, 'shop_tile.mode'), $said);
            self::assertStringContainsString('Keep the old field and add a new field', $said, 'the author’s way');
            self::assertStringContainsString('Settings › Block types', $said, 'the owner’s way');
            self::assertStringContainsString('delete the field with what is in it', $said);
            self::assertStringContainsString('rename the old field to keep its values', $said);
        }
    }

    /** @return iterable<string,array{string}> */
    public static function ownersWays(): iterable
    {
        yield 'delete' => ['delete'];
        yield 'rename' => ['rename'];
    }

    #[DataProvider('ownersWays')]
    public function testAfterTheOwnersMigrationTheVersionInstalls(string $op): void
    {
        $three = ['name' => 'mode', 'type' => 'enum', 'enum' => ['a', 'b', 'c']];
        $two = ['enum' => ['a', 'b']] + $three;
        $name = $this->live(self::tile([$three]));
        self::assertFalse($this->replaceReview($name, 'two', self::tile([$two]))->installable());

        $uuid = (string) $this->container()->get(BlockTypeRepository::class)->findBySlug('shop_tile')['uuid'];
        $ops = $op === 'delete'
            ? [['op' => 'delete', 'name' => 'mode']]
            : [['op' => 'rename', 'from' => 'mode', 'to' => 'old_mode']];
        $migration = $this->container()->get(BlockMigrationService::class)->migrate($uuid, $ops, self::USER);
        $this->container()->get(BlockBackfillRunner::class)->run($migration);
        $this->container()->get(ThemeBlockRepairs::class)->run();
        $kept = $op === 'delete' ? [] : ['old_mode'];
        self::assertSame($kept, array_column($this->storedFields(), 'name'), 'the repair does not bring it back');

        $this->replaceConfirmed($name, 'two', self::tile([$two]));
        self::assertSame([...$kept, 'mode'], array_column($this->storedFields(), 'name'));
        self::assertSame(['a', 'b'], array_column($this->storedFields(), 'enum', 'name')['mode']);
    }

    public function testRestoreLeavesOutWhatWasMigratedAwayAndSaysSo(): void
    {
        $title = ['name' => 'title', 'type' => 'string'];
        $sub = ['name' => 'sub', 'type' => 'string'];
        $price = ['name' => 'price', 'type' => 'string'];
        $name = $this->live(self::tile([$title, $sub]));
        $this->replaceConfirmed($name, 'two', self::tile([$title, $sub, $price]));
        $uuid = (string) $this->container()->get(BlockTypeRepository::class)->findBySlug('shop_tile')['uuid'];
        $migration = $this->container()->get(BlockMigrationService::class)
            ->migrate($uuid, [['op' => 'delete', 'name' => 'sub']], self::USER);
        $this->container()->get(BlockBackfillRunner::class)->run($migration);

        $review = $this->services()->reviews()->restore($name, self::ADA);
        $blocks = self::blocksOf($review);
        self::assertSame(
            [['slug' => 'shop_tile', 'label' => 'Tile', 'field' => 'sub', 'workspace' => null]],
            $blocks['migrated_away'],
        );
        self::assertStringContainsString('sub', implode(' ', $blocks['changed'][0]['notices']));
        $this->services()->changes()->restore($review->token, self::ADA, true, $review->search);
        self::assertSame(['title', 'price'], array_column($this->storedFields(), 'name'), 'nothing taken away');
    }
}
