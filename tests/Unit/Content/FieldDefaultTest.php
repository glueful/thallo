<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Content;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Thallo\Core\Content\Http\DTOs\FieldDefinitionData;
use Thallo\Core\Content\Schema\ContentTypeSchema;
use Thallo\Core\Content\Schema\SchemaParseException;

final class FieldDefaultTest extends TestCase
{
    public static function refused(): iterable
    {
        foreach (['blocks', 'asset', 'reference', 'json', 'box', 'token'] as $type) {
            yield $type => [['type' => $type, 'reference_type' => 'page', 'domain' => 'color']];
        }
        yield 'rich' => [['type' => 'text', 'format' => 'rich']];
        yield 'multiple' => [['multiple' => true]];
        yield 'optional' => [['required' => false]];
        yield 'empty' => [['default' => '']];
        yield 'wrong type' => [['default' => false]];
        yield 'pattern' => [['pattern' => '[0-9]+']];
        yield 'min' => [['type' => 'number', 'min' => 1, 'default' => 0]];
        yield 'max' => [['type' => 'number', 'max' => 1, 'default' => 2]];
        yield 'date' => [['type' => 'datetime', 'default' => 'not a date']];
        yield 'choice' => [['type' => 'enum', 'enum' => ['other']]];
    }

    #[DataProvider('refused')]
    public function testADefaultThatIsNotAllowedIsRefused(array $field): void
    {
        $this->expectException(SchemaParseException::class);
        $this->expectExceptionMessage('default');
        ContentTypeSchema::fromArray([$field + [
            'name' => 'title', 'type' => 'string', 'required' => true, 'default' => 'Headline',
        ]], true);
    }

    public function testEntryFieldsRefuseDefaults(): void
    {
        $this->expectException(SchemaParseException::class);
        ContentTypeSchema::fromArray([['name' => 'x', 'type' => 'text', 'required' => true, 'default' => 'Hi']]);
    }

    public function testFalseAndZeroAreValues(): void
    {
        $defaults = ['boolean' => false, 'number' => 0, 'string' => '0', 'text' => 'Hello', 'datetime' => '2026-12-14'];
        foreach ($defaults as $type => $value) {
            $field = new FieldDefinitionData('example', $type, required: true, default: $value);
            $schema = ContentTypeSchema::fromArray([$field->toArray()], true);
            if ($type === 'datetime') {
                $value = '2026-12-14T00:00:00Z';
            }
            self::assertSame($value, $schema->field('example')->default);
            self::assertSame($value, $schema->toArray()[0]['default']);
        }
        self::assertArrayNotHasKey('default', (new FieldDefinitionData('example', 'string'))->toArray());
    }
}
