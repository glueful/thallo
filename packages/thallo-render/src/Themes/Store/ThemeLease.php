<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

/**
 * "This version is being read": a shared lock on {version}.lease beside the version's folder. Any
 * number of readers hold it at once, and the system lets go of it when a process ends, however it
 * ends. The file is made by whoever installs the version, and a reader needs only to read it.
 */
final class ThemeLease
{
    /** @param resource|null $handle */
    private function __construct(private $handle)
    {
    }

    /**
     * Waits while the file is locked alone: {@see heldByAnyone()} does that for a moment, and cleanup
     * while it removes the version. So the version may be gone once this returns; look again.
     *
     * @return ?self null when there is no lease file, or it cannot be locked
     */
    public static function hold(string $versionDir): ?self
    {
        $handle = self::open($versionDir);
        return $handle !== false && flock($handle, LOCK_SH) ? new self($handle) : null;
    }

    /** Closed, not unlocked: a forked process that shares the handle keeps its share. */
    public function release(): void
    {
        if ($this->handle !== null) {
            fclose($this->handle);
            $this->handle = null;
        }
    }

    /**
     * Whether any process holds a lease on it, this one included. Only true of this moment: a reader
     * may take one as soon as it has answered. True as well when nobody can tell.
     */
    public static function heldByAnyone(string $versionDir): bool
    {
        $handle = self::open($versionDir);
        if ($handle === false) {
            $file = self::file($versionDir);
            clearstatcache(true, $file);
            return file_exists($file);
        }
        $alone = flock($handle, LOCK_EX | LOCK_NB);
        fclose($handle);
        return !$alone;
    }

    /** @return resource|false */
    private static function open(string $versionDir)
    {
        // Close-on-exec: a process started in the background must not keep the lease for its own life.
        return @fopen(self::file($versionDir), 're');
    }

    private static function file(string $versionDir): string
    {
        return rtrim($versionDir, '/') . '.lease';
    }
}
