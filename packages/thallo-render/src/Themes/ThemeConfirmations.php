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
        $key = self::key($review->token, $review->userUuid, $review->action);
        try {
            $this->cache?->set($key, ['name' => $made->name, 'revision' => $made->revision], ThemeIncoming::LIFETIME);
        } catch (\Throwable) {
            // The theme is there all the same.
        }
    }

    /** @return ?ResolvedTheme what this confirmation made, if it is there as it was made; null also when unknown */
    public function made(string $token, string $userUuid, string $action): ?ResolvedTheme
    {
        try {
            $made = $this->cache?->get(self::key($token, $userUuid, $action));
        } catch (\Throwable) {
            return null;
        }
        if (!is_array($made) || !is_string($made['name'] ?? null)) {
            return null;
        }
        try {
            $theme = $this->themes->resolve($made['name']);
        } catch (ThemeConfigError) {
            return null;
        }
        return $theme !== null && $theme->revision === ($made['revision'] ?? null) ? $theme : null;
    }

    /** The token is a secret of its user's, so it is not in the key as it is. */
    private static function key(string $token, string $userUuid, string $action): string
    {
        return 'theme:confirmed:' . hash('sha256', "{$action}\0{$userUuid}\0{$token}");
    }
}
