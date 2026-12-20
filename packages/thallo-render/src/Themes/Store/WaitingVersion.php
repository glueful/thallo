<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

/** A proposed change. Only a matching database commit makes it visible. */
final readonly class WaitingVersion
{
    public function __construct(
        public string $theme,
        public string $version,
        public string $revision,
        public string $id,
        public bool $isCopied,
        public int $since,
        // Keep the reviewed fallback, including a hand-copied folder's first revision.
        public ?string $previous = null,
        public ?string $folderRevision = null,
        public ?string $baseRevision = null,
    ) {
        if (
            !ThemeRecord::isName($theme)
            || (!ThemeRecord::isId($version) && ($isCopied || $version !== ThemeRecord::FOLDER))
            || !ThemeRecord::isId($revision) || ctype_digit($revision)
            || preg_match('/\A[0-9a-f]{32}\z/', $id) !== 1
            || ($previous !== null && $previous !== ThemeRecord::FOLDER && !ThemeRecord::isId($previous))
            || ($baseRevision !== null && !ThemeRecord::isId($baseRevision))
            || ($folderRevision !== null && !ThemeRecord::isId($folderRevision))
        ) {
            throw new \InvalidArgumentException('Invalid waiting theme version.');
        }
    }

    /** Only the record on disk counts. A hand-copied folder may have a synthetic revision. */
    public function basedOn(?ThemeRecord $record): self
    {
        return new self(...[...(array) $this, 'baseRevision' => $record?->revision]);
    }

    public static function fromRecord(ThemeRecord $next, bool $isCopied): self
    {
        return new self(
            $next->name,
            $next->current ?? throw new \LogicException('A deleted theme has no version to install.'),
            $next->revision,
            bin2hex(random_bytes(16)),
            $isCopied,
            time(),
            $next->previous,
            $next->revisionOf(ThemeRecord::FOLDER),
        );
    }
}
