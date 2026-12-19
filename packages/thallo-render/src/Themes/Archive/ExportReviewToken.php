<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Archive;

use Thallo\Contracts\ThemeBlocks\ExportSelection;

/**
 * The review of what goes into a theme's zip, signed by the site: whose it is, in which workspace, of which theme,
 * what was chosen, and the sha256 of everything that was read for it. Nothing is stored on the server, and the
 * zip believes none of it about rights: it reads and asks everything again, and compares.
 */
final class ExportReviewToken
{
    /** How long a review can be used. */
    public const LIFETIME = 3600;

    private const KIND = 'theme-export';

    /** @param array<string,string> $sources what was read => its sha256 */
    public function __construct(
        public readonly string $user,
        public readonly string $workspace,
        public readonly string $theme,
        public readonly bool $withOverrides,
        public readonly ExportSelection $selection,
        public readonly array $sources,
        public readonly int $expires,
    ) {
    }

    public function mint(string $key): string
    {
        $payload = self::b64(json_encode([
            'k' => self::KIND,
            'u' => $this->user,
            'w' => $this->workspace,
            't' => strtolower($this->theme),
            'o' => $this->withOverrides,
            's' => $this->selection->toArray(),
            'h' => $this->sources,
            'exp' => $this->expires,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        return $payload . '.' . self::b64(hash_hmac('sha256', $payload, self::keyFor($key), true));
    }

    /**
     * The review, where this site signed it for this user, workspace and theme, and it is not over.
     *
     * @return ?self null for anything else, whatever it is
     */
    public static function find(
        string $token,
        string $key,
        string $user,
        string $workspace,
        string $theme,
        int $now,
    ): ?self {
        $parts = explode('.', $token);
        if (count($parts) !== 2 || $key === '') {
            return null;
        }
        [$payload, $signature] = $parts;
        if (!hash_equals(self::b64(hash_hmac('sha256', $payload, self::keyFor($key), true)), $signature)) {
            return null;
        }
        $data = json_decode((string) base64_decode(strtr($payload, '-_', '+/'), true), true);
        $isIt = is_array($data) && ($data['k'] ?? null) === self::KIND && ($data['u'] ?? null) === $user
            && ($data['w'] ?? null) === $workspace && ($data['t'] ?? null) === strtolower($theme)
            && is_int($data['exp'] ?? null) && $data['exp'] >= $now && is_bool($data['o'] ?? null)
            && is_array($data['s'] ?? null) && is_array($data['h'] ?? null);
        if (!$isIt) {
            return null;
        }
        try {
            $selection = ExportSelection::fromArray(
                $data['s']['pages'] ?? null,
                $data['s']['blocks'] ?? null,
                $data['s']['without_pictures'] ?? null,
            );
        } catch (\InvalidArgumentException) {
            return null;
        }
        $sources = array_filter($data['h'], static fn (mixed $sha): bool => is_string($sha));
        return new self($user, $workspace, $theme, $data['o'], $selection, $sources, $data['exp']);
    }

    /** Its own key, so that no other token of the site's passes for it, nor it for another. */
    private static function keyFor(string $key): string
    {
        return hash_hmac('sha256', self::KIND, $key, true);
    }

    private static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
