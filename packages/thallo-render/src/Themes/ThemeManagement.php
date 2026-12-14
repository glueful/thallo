<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Whether this site can take a theme, for whoever may send one. It changes nothing on the disk. */
final class ThemeManagement
{
    /** What an owner types where the site itself cannot write to its themes. */
    public const COMMAND = 'php glueful render:theme:install theme.zip';

    public function __construct(private readonly string $themesDir, private readonly int $maxZipBytes)
    {
    }

    /** @return array{writable: bool, reason: ?string, max_bytes: int, command: string} */
    public function toArray(): array
    {
        $reason = ThemeChangeRefused::whyNotWritable($this->themesDir);
        return [
            'writable' => $reason === null,
            'reason' => $reason,
            'max_bytes' => $this->maxBytes(),
            'command' => self::COMMAND,
        ];
    }

    /** The largest zip that gets here: PHP has limits of its own, and drops what is over them. */
    public function maxBytes(): int
    {
        return (int) min($this->maxZipBytes, UploadedFile::getMaxFilesize());
    }

    /** Whether that is PHP's doing, which only the server's owner can change. */
    public function isLimitedByPhp(): bool
    {
        return $this->maxBytes() < $this->maxZipBytes;
    }
}
