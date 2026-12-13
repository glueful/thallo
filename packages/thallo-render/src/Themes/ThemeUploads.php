<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Render\Themes\Archive\ThemeArchiveReader;
use Thallo\Render\Themes\Archive\ThemeArchiveRefused;
use Thallo\Render\Themes\Store\ThemeIncoming;

/**
 * Uploaded themes, unpacked and waiting for a decision. Each belongs to the user who sent it, for an
 * hour, and never changes: whoever installs one works on a copy.
 */
final class ThemeUploads
{
    /**
     * The most that wait for one user; a further one takes the place of the oldest. Each can come to
     * `render.themes.max_unpacked_bytes`, so this is what keeps one user from filling the disk.
     */
    public const MOST_PER_USER = 5;

    /** A theme.json is read whole, several times, and one of many MB takes more memory than PHP has. */
    private const LARGEST_MANIFEST = 1024 * 1024;

    public function __construct(
        private readonly ThemeIncoming $incoming,
        private readonly ThemeArchiveReader $reader,
    ) {
    }

    /**
     * @return string its id, 32 hex characters
     * @throws ThemeArchiveRefused with a message for the owner; nothing is kept
     * @throws \RuntimeException when the disk does not take it; nothing is kept either
     */
    public function stage(string $zip, string $userUuid): string
    {
        if ($userUuid === '') {
            throw new \InvalidArgumentException('An upload belongs to a user.');
        }
        $this->incoming->sweep();
        $id = bin2hex(random_bytes(16));
        $folder = $this->incoming->in(
            static fn (string $dir): ?string => @mkdir("{$dir}/{$id}", 0700) ? "{$dir}/{$id}" : null,
        );
        try {
            ThemeIncoming::makeFolder($folder . '/theme');
            $leftOut = $this->reader->extract($zip, $folder . '/theme');
            if ((int) @filesize($folder . '/theme/theme.json') > self::LARGEST_MANIFEST) {
                throw new ThemeArchiveRefused('"theme.json" is too large. It may have 1 MB at most.');
            }
            self::write($folder . '/' . ThemeIncoming::ABOUT, (string) json_encode(
                ['user' => $userUuid, 'created' => time(), 'left_out' => $leftOut],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
            ));
        } catch (\Throwable $e) {
            try {
                ThemeIncoming::remove($folder);
            } catch (\RuntimeException) {
                // Why it stopped is what matters; the rest is for the next sweep.
            }
            $this->incoming->tidy();
            throw $e;
        }
        $this->makeRoom($id, $userUuid);
        return $id;
    }

    /** @return ?string the folder that holds its theme.json; null when there is no such upload of this user */
    public function dir(string $id, string $userUuid): ?string
    {
        return $this->about($id, $userUuid) === null ? null : $this->folder($id) . '/theme';
    }

    /**
     * The templates in its zip that a site never takes from a theme, which were left out
     * ({@see \Thallo\Render\Themes\Archive\ThemeArchiveRules::diskOnly()}).
     *
     * @return list<string>
     */
    public function leftOut(string $id, string $userUuid): array
    {
        return $this->about($id, $userUuid)['left_out'] ?? [];
    }

    /** @throws \RuntimeException when some of it stays; it is no upload any more all the same */
    public function discard(string $id, string $userUuid): void
    {
        if ($this->about($id, $userUuid) !== null) {
            ThemeIncoming::remove($this->folder($id));
            $this->incoming->tidy();
        }
    }

    /** @return ?array{created: int, left_out: list<string>} */
    private function about(string $id, string $userUuid): ?array
    {
        if (preg_match('/\A[0-9a-f]{32}\z/', $id) !== 1 || $userUuid === '' || !$this->incoming->isUsable()) {
            return null;
        }
        $folder = $this->folder($id);
        clearstatcache(true);
        $json = is_dir($folder . '/theme') && !is_link($folder)
            ? @file_get_contents($folder . '/' . ThemeIncoming::ABOUT)
            : false;
        $about = $json === false ? null : json_decode($json, true);
        $isTheirs = is_array($about)
            && ($about['user'] ?? null) === $userUuid
            && is_int($about['created'] ?? null)
            && is_array($about['left_out'] ?? null)
            && !ThemeIncoming::isOver($about['created'], time());
        return $isTheirs
            ? [
                'created' => $about['created'],
                'left_out' => array_values(array_filter($about['left_out'], is_string(...))),
            ]
            : null;
    }

    private function makeRoom(string $newest, string $userUuid): void
    {
        $theirs = [];
        foreach (@scandir($this->incoming->path()) ?: [] as $id) {
            $about = $id === $newest ? null : $this->about($id, $userUuid);
            if ($about !== null) {
                $theirs[] = [$about['created'], $id];
            }
        }
        rsort($theirs);
        foreach (array_slice($theirs, self::MOST_PER_USER - 1) as [, $id]) {
            try {
                ThemeIncoming::remove($this->folder($id));
            } catch (\RuntimeException) {
                // The next sweep tries again.
            }
        }
    }

    private function folder(string $id): string
    {
        return $this->incoming->path() . '/' . $id;
    }

    private static function write(string $file, string $contents): void
    {
        $handle = @fopen($file, 'x');
        $written = $handle !== false
            && ThemeIncoming::close($file)
            && @fwrite($handle, $contents) === strlen($contents);
        if ($handle === false || !fclose($handle) || !$written) {
            throw new \RuntimeException("Cannot write {$file}.");
        }
    }
}
