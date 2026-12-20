<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Parts;

/** The same ceilings apply on disk and in a zip. Hosts may lower them. */
final readonly class PartLimits
{
    public int $bytes;
    public int $blocksPerPage;
    public array $files;

    public function __construct(array $settings = [])
    {
        $this->bytes = min(262144, max(1, (int) ($settings['max_part_bytes'] ?? 262144)));
        $this->blocksPerPage = min(500, max(1, (int) ($settings['max_blocks_per_page'] ?? 500)));
        $this->files = [
            'blocks' => min(100, max(0, (int) ($settings['max_block_files'] ?? 100))),
            'pages' => min(50, max(0, (int) ($settings['max_page_files'] ?? 50))),
        ];
    }

    public function tooLarge(): string
    {
        return 'is too large. The limit is ' . ($this->bytes / 1024) . ' KiB.';
    }
}
