<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Parts;

use InvalidArgumentException;
use stdClass;
use Thallo\Contracts\Style\StyleCapabilities;
use Thallo\Contracts\Style\StyleTargets;
use Thallo\Contracts\ThemeBlocks\BlockDefinition;
use Thallo\Contracts\ThemeBlocks\BlockRegistry;
use Thallo\Render\Templates\TemplateLimits;

final class BlockFile extends PartFile
{
    private const FIELD_KEYS = [
        'name', 'type', 'label', 'required', 'localized', 'filterable', 'filter_type', 'enum', 'enum_labels',
        'format', 'reference_type', 'reference_slug_field', 'multiple', 'max_items', 'block_types',
        'enforce_block_types', 'pattern', 'min', 'max', 'domain', 'default', 'options_source', 'group',
        'help', 'settings',
    ];

    public static function read(string $slug, stdClass $file, BlockRegistry $registry): BlockDefinition
    {
        self::header($file, ['fields', 'icon', 'flags', 'style_targets', 'style_capabilities', 'starter_content']);
        if (!is_array($file->fields ?? null)) {
            throw new InvalidArgumentException('fields must be a list.');
        }
        $fields = [];
        foreach ($file->fields as $i => $field) {
            if (!$field instanceof stdClass) {
                throw new InvalidArgumentException("fields.{$i} must be an object.");
            }
            self::keys($field, self::FIELD_KEYS);
            // A file's default must not depend on the day the theme is installed.
            if (($field->type ?? null) === 'datetime' && isset($field->default)) {
                $date = is_string($field->default) ? date_parse($field->default) : null;
                if (
                    $date === null || $date['error_count'] || $date['warning_count'] || isset($date['relative'])
                    || $date['year'] === false || $date['month'] === false || $date['day'] === false
                ) {
                    throw new InvalidArgumentException("fields.{$i}.default must be an absolute date.");
                }
            }
            if (
                isset($field->pattern)
                && (!is_string($field->pattern) || strlen($field->pattern) > TemplateLimits::MAX_NAME)
            ) {
                throw new InvalidArgumentException("fields.{$i}.pattern must be text of at most "
                    . TemplateLimits::MAX_NAME . ' bytes.');
            }
            foreach (['label', 'help', 'group', 'format', 'options_source', 'domain'] as $key) {
                if (isset($field->$key) && !is_string($field->$key)) {
                    throw new InvalidArgumentException("fields.{$i}.{$key} must be text.");
                }
            }
            foreach (['enum', 'block_types'] as $key) {
                if (isset($field->$key)) {
                    self::strings($field->$key, "fields.{$i}.{$key}");
                }
            }
            foreach (['required', 'localized', 'filterable', 'multiple', 'enforce_block_types'] as $key) {
                if (isset($field->$key) && !is_bool($field->$key)) {
                    throw new InvalidArgumentException("fields.{$i}.{$key} must be true or false.");
                }
            }
            $fields[] = self::arrays($field);
        }
        $fields = $registry->assertFields($fields);
        $capabilities = isset($file->style_capabilities)
            ? self::strings($file->style_capabilities, 'style_capabilities') : null;
        $targets = isset($file->style_targets) ? self::object($file->style_targets, 'style_targets') : null;
        // As for a block type made in the admin: without targets, every setting lands on `root`, the
        // outermost element. Otherwise the settings would be offered and draw nothing.
        $implied = $targets === null && $capabilities !== null && $capabilities !== [];
        if ($implied) {
            $targets = StyleTargets::root('box', $capabilities);
        }
        $caps = StyleCapabilities::fromDeclaration($capabilities);
        if ($targets !== null) {
            self::keys((object) $targets, ['targets', 'map', 'parts']);
            foreach ($targets as $key => $section) {
                if (!is_array($section) || ($section !== [] && array_is_list($section))) {
                    throw new InvalidArgumentException("style_targets.{$key} must be an object.");
                }
            }
            foreach ($targets['targets'] ?? [] as $name => $spec) {
                if (!is_string($spec['kind'] ?? null)) {
                    throw new InvalidArgumentException("style_targets.targets.{$name} needs a kind.");
                }
            }
            $errors = StyleTargets::fromDeclaration($targets)->validateAgainst($caps);
            if ($errors !== [] && $implied) {
                throw new InvalidArgumentException(
                    'Without style_targets, every setting in style_capabilities goes on the outer element, '
                    . "which can take neither text alignment nor a layout for the blocks inside it: {$errors[0]}. "
                    . 'Leave such settings out, or declare style_targets.',
                );
            }
            if ($errors !== []) {
                throw new InvalidArgumentException(implode(' ', $errors));
            }
        }
        $flags = isset($file->flags) ? self::object($file->flags, 'flags') : null;
        foreach ($flags ?? [] as $key => $value) {
            if ($key !== 'renders_children_inline' || !is_bool($value)) {
                throw new InvalidArgumentException("Invalid theme block flag {$key}.");
            }
        }
        $starter = isset($file->starter_content) ? self::object($file->starter_content, 'starter_content') : null;
        foreach ($fields as $i => $field) {
            if (isset($field['default']) && IdShapes::in([$field['name'] => $field['default']], [$field]) !== []) {
                throw new InvalidArgumentException("fields.{$i}.default contains an id that belongs to one site.");
            }
        }
        self::portable(IdShapes::inDefinition(self::arrays($file)));
        return new BlockDefinition(
            $slug,
            $file->label,
            $fields,
            $file->icon ?? null,
            $file->category ?? null,
            $file->description ?? null,
            $capabilities,
            $targets,
            $flags,
            $starter,
        );
    }
}
