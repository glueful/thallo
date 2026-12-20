<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Glueful\Cache\CacheStore;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Store\ResolvedTheme;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemeResolver;

/**
 * What became of the reviews that were confirmed in the last hour. A review is gone once it is used, so
 * somebody who sends a confirmation again, because the answer to the first never came, would be told to start
 * again, with their theme already there. It is kept in the cache, which forgets it by itself; without one
 * that works nothing is known, and they are told to look.
 */
final class ThemeConfirmations
{
    public function __construct(
        private readonly ThemeResolver $themes,
        private readonly ?CacheStore $cache = null,
    ) {
    }

    public function keep(ThemeReview $review, ResolvedTheme $made): void
    {
        $this->note($review, ['name' => $made->name, 'revision' => $made->revision, 'notice' => $made->notice]);
    }

    /** @param ?string $leftBehind as {@see ThemeChanges::delete()} answers it */
    public function keepDeleted(ThemeReview $review, ?string $leftBehind): void
    {
        $this->note($review, ['name' => $review->destination, 'left_behind' => $leftBehind]);
    }

    /** @return ?ResolvedTheme what this confirmation made, if it is there as it was made; null also when unknown */
    public function made(string $token, string $userUuid, string $action): ?ResolvedTheme
    {
        $made = $this->noted($token, $userUuid, $action);
        if ($made === null) {
            return null;
        }
        // Another process made it, maybe since this one looked.
        $this->themes->forget();
        try {
            $theme = $this->themes->resolve($made['name']);
        } catch (ThemeConfigError) {
            return null;
        }
        return $theme !== null && $theme->revision === ($made['revision'] ?? null)
            ? $theme->with($made['notice'] ?? null)
            : null;
    }

    /**
     * @return ?array{name: string, left_behind: ?string} the theme that this confirmation deleted, in small
     *         letters; null also when unknown, and when there is one of that name again
     */
    public function deleted(string $token, string $userUuid): ?array
    {
        $made = $this->noted($token, $userUuid, 'delete');
        if ($made === null) {
            return null;
        }
        $this->themes->forget();
        try {
            $isThere = in_array($made['name'], array_map(strtolower(...), $this->themes->names()), true);
        } catch (ThemeConfigError) {
            return null;
        }
        return $isThere ? null : ['name' => $made['name'], 'left_behind' => $made['left_behind'] ?? null];
    }

    /** @param array<string,?string> $made */
    private function note(ThemeReview $review, array $made): void
    {
        $key = self::key($review->token, $review->userUuid, $review->action);
        try {
            $this->cache?->set($key, $made, ThemeIncoming::LIFETIME);
        } catch (\Throwable) {
            // It is done all the same.
        }
    }

    /** @return ?array<string,mixed> */
    private function noted(string $token, string $userUuid, string $action): ?array
    {
        try {
            $made = $this->cache?->get(self::key($token, $userUuid, $action));
        } catch (\Throwable) {
            return null;
        }
        return is_array($made) && is_string($made['name'] ?? null) ? $made : null;
    }

    /** The token is a secret of its user's, so it is not in the key as it is. */
    private static function key(string $token, string $userUuid, string $action): string
    {
        return 'theme:confirmed:' . hash('sha256', "{$action}\0{$userUuid}\0{$token}");
    }
}
