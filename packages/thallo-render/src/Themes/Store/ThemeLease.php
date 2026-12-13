<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

/**
 * "This version is being read": a shared lock on {version}.lease beside the version's folder. Any
 * number of readers hold it at once, and the system lets go of it when a process ends, however it
 * ends. The file is made by whoever installs the version, and a reader needs only to read it.
 *
 * Cleanup takes it alone before it drops the version from the record, and keeps it until the folder and
 * then the lease file are gone.
 */
final class ThemeLease
{
    /** A signal ends a wait early. More than one may arrive, and a disk with no locks must not hang. */
    private const TRIES = 100;

    /** @param resource|null $handle */
    private function __construct(private $handle)
    {
    }

    /**
     * Waits while the file is locked alone: {@see heldByAnyone()} does that for a moment, and cleanup
     * while it removes the version. So the version may be gone once this returns; read the record again.
     *
     * @return ?self null when there is no lease file, also when it went during the wait, or it cannot
     *         be locked
     */
    public static function hold(string $versionDir): ?self
    {
        for ($try = 0; $try < self::TRIES; $try++) {
            $handle = self::open($versionDir);
            if ($handle === false) {
                return null;
            }
            if (flock($handle, LOCK_SH) && self::isTheFile($handle, $versionDir)) {
                return new self($handle);
            }
            fclose($handle);
        }
        return null;
    }

    /**
     * For removing a version: nobody reads it, and nobody new can until this is released. Never waits.
     * A lease file that is missing is made, so that there is something to hold.
     *
     * @return ?self null when anyone holds it, or it cannot be opened
     */
    public static function takeAlone(string $versionDir): ?self
    {
        $file = self::file($versionDir);
        $handle = self::open($versionDir);
        if ($handle === false) {
            $handle = @fopen($file, 'xe');
            if ($handle === false) {
                return null;
            }
            @chmod($file, 0644);
        }
        if (flock($handle, LOCK_EX | LOCK_NB) && self::isTheFile($handle, $versionDir)) {
            return new self($handle);
        }
        fclose($handle);
        return null;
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
     * may take one as soon as it has answered, so it must never decide a removal: that needs
     * {@see takeAlone()}. True as well when nobody can tell.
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

    /**
     * Whether the locked file is still the one by that name. It may have been removed after it was
     * opened, and a lock on it then says nothing to anyone.
     *
     * @param resource $handle
     */
    private static function isTheFile($handle, string $versionDir): bool
    {
        $file = self::file($versionDir);
        clearstatcache(true, $file);
        $locked = fstat($handle);
        $named = @stat($file);
        return $locked !== false && $named !== false
            && [$locked['dev'], $locked['ino']] === [$named['dev'], $named['ino']];
    }

    /** @return resource|false */
    private static function open(string $versionDir)
    {
        // Close-on-exec: a process started in the background must not keep the lease for its own life.
        return @fopen(self::file($versionDir), 're');
    }

    /** The lease file of a version, there or not. */
    public static function file(string $versionDir): string
    {
        return rtrim($versionDir, '/') . '.lease';
    }
}
