<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Render\Themes\Store\ThemeIncoming;

/**
 * Where reviews are kept: each is a file of its own, written once where things wait
 * ({@see ThemeIncoming::reviews()}), and found again by its token.
 */
final class ThemeReviewStore
{
    /** How a stored review starts ({@see ThemeReview::toStored()}): whose it is, and since when. */
    private const HEAD = '/\A\{"token":"[0-9a-f]{32}","user":("(?:[^"\\\\]|\\\\.)*"),"created":(\d{1,12}),/';

    public function __construct(private readonly ThemeIncoming $incoming)
    {
    }

    /**
     * The stored review; null when unknown, used, expired, another user's or for another action.
     *
     * @param ?string $action null: for any
     */
    public function find(string $token, string $userUuid, ?string $action): ?ThemeReview
    {
        $file = $this->file($token);
        $json = $file === null || $userUuid === '' || !$this->incoming->isUsable() ? false : @file_get_contents($file);
        if ($json === false) {
            return null;
        }
        try {
            $review = ThemeReview::fromStored(json_decode($json, true, 64, JSON_THROW_ON_ERROR));
        } catch (\JsonException | \TypeError) {
            return null;
        }
        $isIt = $review->token === $token && $review->userUuid === $userUuid
            && ($action === null || $review->action === $action)
            && !ThemeIncoming::isOver($review->created, time());
        return $isIt ? $review : null;
    }

    /** Whether it is still there. */
    public function has(ThemeReview $review): bool
    {
        clearstatcache(true);
        return is_file((string) $this->file($review->token));
    }

    /** Its token is spent. Under the lock, after the change it was for is made. */
    public function used(ThemeReview $review): void
    {
        $file = $this->file($review->token);
        if ($file !== null) {
            // If it stays, the change itself keeps it from being used again: the destination is not as it was.
            @unlink($file);
            $this->incoming->tidy();
        }
    }

    /** Whether a review of this upload can still be confirmed, whoever's it is. */
    public function needUpload(string $id): bool
    {
        foreach (@scandir($this->incoming->reviews()) ?: [] as $entry) {
            $head = (string) @file_get_contents("{$this->incoming->reviews()}/{$entry}", false, null, 0, 1024);
            if (preg_match(self::HEAD, $head, $found) !== 1 || !str_contains($head, "\"upload\":\"{$id}\"")) {
                continue;
            }
            $user = (string) json_decode($found[1]);
            foreach (['install', 'replace'] as $action) {
                if ($this->find(basename($entry, '.json'), $user, $action)?->installable() === true) {
                    return true;
                }
            }
        }
        return false;
    }

    public function keep(ThemeReview $review): ThemeReview
    {
        $this->incoming->sweep();
        $this->makeRoom($review->userUuid);
        $stored = self::encode($review->toStored());
        [$file, $handle] = $this->incoming->in(static function (string $dir) use ($review): ?array {
            $file = "{$dir}/reviews/{$review->token}.json";
            $handle = @fopen($file, 'x');
            return $handle === false ? null : [$file, $handle];
        });
        $written = ThemeIncoming::close($file) && @fwrite($handle, $stored) === strlen($stored);
        if (!fclose($handle) || !$written) {
            @unlink($file);
            throw new \RuntimeException("Cannot write {$file}.");
        }
        // As whoever finds it will have it.
        return ThemeReview::fromStored(json_decode($stored, true, 64, JSON_THROW_ON_ERROR));
    }

    /** For one more of this user. */
    private function makeRoom(string $userUuid): void
    {
        $kept = [];
        foreach (@scandir($this->incoming->reviews()) ?: [] as $entry) {
            $path = $this->incoming->reviews() . '/' . $entry;
            if (!str_ends_with($entry, '.json') || $this->file(basename($entry, '.json')) === null) {
                continue;
            }
            $isOne = preg_match(self::HEAD, (string) @file_get_contents($path, false, null, 0, 1024), $head) === 1;
            // One that does not say whose it is can be found by nobody. They count together, and go first.
            $kept[$isOne ? $head[1] : ''][$path] = $isOne ? (int) $head[2] : 0;
        }
        array_walk($kept, static fn (array &$theirs) => asort($theirs));
        $own = self::encode([$userUuid]);
        $own = substr($own, 1, -1);
        while (count($kept[$own] ?? []) >= ThemeReviews::MOST_PER_USER) {
            @unlink((string) array_key_first($kept[$own]));
            array_shift($kept[$own]);
        }
        for ($all = array_sum(array_map(count(...), $kept)); $all >= ThemeReviews::MOST; $all--) {
            $most = array_search(max(array_map(count(...), $kept)), array_map(count(...), $kept), true);
            @unlink((string) array_key_first($kept[$most]));
            array_shift($kept[$most]);
        }
    }

    /** @return ?string null for what is no token */
    private function file(string $token): ?string
    {
        return preg_match('/\A[0-9a-f]{32}\z/', $token) === 1
            ? "{$this->incoming->reviews()}/{$token}.json"
            : null;
    }

    /** @param array<string,mixed> $value */
    public static function encode(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
