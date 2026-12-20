<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

final readonly class BlockDefinition
{
    /** @param list<array<string,mixed>> $fields */
    public function __construct(
        public string $slug,
        public string $label,
        public array $fields,
        public ?string $icon = null,
        public ?string $category = null,
        public ?string $description = null,
        public ?array $styleCapabilities = null,
        public ?array $styleTargets = null,
        public ?array $flags = null,
        public ?array $starterContent = null,
    ) {
    }

    /** Field and option order matters. Object key order does not. */
    public function toArray(): array
    {
        return self::ordered([
            'slug' => $this->slug,
            'label' => $this->label,
            'fields' => $this->fields,
            'icon' => $this->icon,
            'category' => $this->category,
            'description' => $this->description,
            'style_capabilities' => $this->styleCapabilities,
            'style_targets' => $this->styleTargets,
            'flags' => $this->flags,
            'starter_content' => $this->starterContent,
        ]);
    }

    private static function ordered(array $values): array
    {
        if (!array_is_list($values)) {
            ksort($values, SORT_STRING);
        }
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = self::ordered($value);
            }
        }
        return $values;
    }
}
