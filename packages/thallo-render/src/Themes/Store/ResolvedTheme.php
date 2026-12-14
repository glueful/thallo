<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

/** A theme's name, turned into the folder it is served from ({@see ThemeResolver}). */
final class ResolvedTheme
{
    /**
     * @param string $name the record's own spelling when there is one, else the name asked for
     * @param ?string $revision what it is served under; null when no record names the theme
     * @param ?string $version the installed version's id; null for the pack's and a hand-copied folder
     * @param 'pack'|'folder'|'installed' $source
     * @param ?string $notice what its owner should know of the change that has just made it
     */
    public function __construct(
        public readonly string $name,
        public readonly string $dir,
        public readonly ?string $revision,
        public readonly ?string $version,
        public readonly string $source,
        public readonly ?string $notice = null,
    ) {
    }

    public function with(?string $notice): self
    {
        return new self($this->name, $this->dir, $this->revision, $this->version, $this->source, $notice);
    }
}
