<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

/**
 * What is installed under one theme name: the version served now, the one before it, and every
 * revision a version still on disk has been served under. Never changed in place: each change is a
 * new record, and {@see ThemeRecords::write()} is the moment it takes effect.
 *
 * Every change to what is served draws a new revision, restoring an old version included, so that
 * nothing kept under an earlier one is ever taken for it.
 */
final class ThemeRecord
{
    /** In place of a version id: the hand-copied themes/{name}/. */
    public const FOLDER = 'folder';

    /**
     * @param ?string $current a version id or FOLDER; null only once the theme is deleted
     * @param ?string $previous the same, or null when there is nothing to go back to
     * @param array<string,string> $revisions revision => version id or FOLDER, oldest first
     * @param array<string,int> $retired version id => when it was retired
     */
    private function __construct(
        public readonly string $name,
        public readonly ?string $current,
        public readonly ?string $previous,
        public readonly string $revision,
        public readonly array $revisions,
        public readonly array $retired,
        public readonly bool $deleted,
    ) {
    }

    /** The first record of a theme. With FOLDER, the one a hand-copied theme gets before it is replaced or deleted. */
    public static function installed(string $name, string $version): self
    {
        if (!self::isName($name)) {
            throw new \InvalidArgumentException("'{$name}' is not a name a theme can be installed under.");
        }
        self::refuseUnlessServable($version);
        $revision = self::newId();
        return new self($name, $version, null, $revision, [$revision => $version], [], false);
    }

    /**
     * @param bool $isCurrentUseless whether nobody would go back to the version served until now, such as one
     *        that is no longer on the disk: the one before stays the previous one
     */
    public function replacedBy(string $version, bool $isCurrentUseless = false): self
    {
        $this->refuseIfDeleted();
        self::refuseUnlessServable($version);
        if (in_array($version, $this->revisions, true)) {
            throw new \LogicException("Theme '{$this->name}' already has version {$version}.");
        }
        [$previous, $leaves] = $isCurrentUseless
            ? [$this->previous, $this->current]
            : [$this->current, $this->previous];
        $retired = $this->retired;
        if ($leaves !== null && $leaves !== self::FOLDER) {
            $retired[$leaves] = time();
        }
        return $this->serving($version, $previous, $retired);
    }

    public function restored(): self
    {
        $this->refuseIfDeleted();
        if ($this->previous === null) {
            throw new \LogicException("Theme '{$this->name}' has no previous version.");
        }
        return $this->serving($this->previous, $this->current, $this->retired);
    }

    /** The last one that a version it has was served under. */
    public function revisionOf(string $version): ?string
    {
        return array_key_last(array_filter($this->revisions, static fn (string $of): bool => $of === $version));
    }

    /** Nothing is served any more, so no version is current or previous and each can be dropped. */
    public function markDeleted(): self
    {
        return new self($this->name, null, null, $this->unusedId(), $this->revisions, $this->retired, true);
    }

    /** For cleanup: a version that is leaving the disk goes with every revision it had. */
    public function without(string $version): self
    {
        if ($version === $this->current || $version === $this->previous) {
            throw new \LogicException("Version {$version} of theme '{$this->name}' is in use.");
        }
        $retired = $this->retired;
        unset($retired[$version]);
        return new self(
            $this->name,
            $this->current,
            $this->previous,
            $this->revision,
            array_filter($this->revisions, static fn (string $of): bool => $of !== $version),
            $retired,
            $this->deleted,
        );
    }

    /**
     * An id for a version or a revision. One made of digits alone is drawn again: PHP would turn it
     * into an integer wherever it is an array key.
     */
    public static function newId(): string
    {
        do {
            $id = bin2hex(random_bytes(8));
        } while (ctype_digit($id));
        return $id;
    }

    public static function isId(string $id): bool
    {
        return preg_match('/\A[0-9a-f]{16}\z/', $id) === 1;
    }

    /** A name a record can have: lower case, one path segment, and never the pack's own theme. */
    public static function isName(string $name): bool
    {
        return $name !== 'default' && preg_match('/\A[a-z0-9][a-z0-9_-]*\z/', $name) === 1;
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'current' => $this->current,
            'previous' => $this->previous,
            'revision' => $this->revision,
            'revisions' => (object) $this->revisions,
            'retired' => (object) $this->retired,
            'deleted' => $this->deleted,
        ];
    }

    /**
     * A record as it was stored. Its values become paths, so each must be exactly what this class
     * would have written.
     *
     * @throws \InvalidArgumentException saying what is wrong
     */
    public static function fromArray(mixed $data): self
    {
        $data = is_array($data) ? $data : throw new \InvalidArgumentException('it is not a JSON object');
        foreach (['name', 'current', 'previous', 'revision', 'revisions', 'retired', 'deleted'] as $key) {
            if (!array_key_exists($key, $data)) {
                throw new \InvalidArgumentException("it has no \"{$key}\"");
            }
        }
        [
            'name' => $name, 'current' => $current, 'previous' => $previous, 'revision' => $revision,
            'revisions' => $revisions, 'retired' => $retired, 'deleted' => $deleted,
        ] = $data;
        $right = [
            'name' => is_string($name) && self::isName($name),
            'current' => $current === null || self::isServable($current),
            'previous' => $previous === null || self::isServable($previous),
            'revision' => is_string($revision) && self::isId($revision),
            'revisions' => is_array($revisions) && self::everyKeyIsAnId($revisions)
                && array_filter($revisions, self::isServable(...)) === $revisions,
            'retired' => is_array($retired) && self::everyKeyIsAnId($retired)
                && array_filter($retired, is_int(...)) === $retired,
            'deleted' => is_bool($deleted),
        ];
        foreach ($right as $key => $isRight) {
            if (!$isRight) {
                throw new \InvalidArgumentException("its \"{$key}\" is not what Thallo writes there");
            }
        }
        if ($deleted && ($current !== null || $previous !== null)) {
            throw new \InvalidArgumentException('it is deleted and still names a version to serve');
        }
        if ($previous !== null && ($previous === $current || !in_array($previous, $revisions, true))) {
            throw new \InvalidArgumentException('its "previous" is its "current", or has no revision');
        }
        if (!$deleted && ($current === null || ($revisions[$revision] ?? null) !== $current)) {
            throw new \InvalidArgumentException('its "current" and its "revision" do not agree');
        }
        return new self($name, $current, $previous, $revision, $revisions, $retired, $deleted);
    }

    /** @param array<string,int> $retired */
    private function serving(string $current, ?string $previous, array $retired): self
    {
        unset($retired[$current], $retired[(string) $previous]);
        $revision = $this->unusedId();
        $revisions = $this->revisions;
        $revisions[$revision] = $current;
        return new self($this->name, $current, $previous, $revision, $revisions, $retired, false);
    }

    private function unusedId(): string
    {
        do {
            $id = self::newId();
        } while ($id === $this->revision || isset($this->revisions[$id]));
        return $id;
    }

    private function refuseIfDeleted(): void
    {
        if ($this->deleted) {
            throw new \LogicException("Theme '{$this->name}' is deleted.");
        }
    }

    private static function refuseUnlessServable(string $version): void
    {
        if (!self::isServable($version)) {
            throw new \InvalidArgumentException("'{$version}' is not a version id.");
        }
    }

    private static function isServable(mixed $version): bool
    {
        return $version === self::FOLDER || (is_string($version) && self::isId($version));
    }

    /** @param array<mixed> $map */
    private static function everyKeyIsAnId(array $map): bool
    {
        foreach (array_keys($map) as $key) {
            if (!self::isId((string) $key)) {
                return false;
            }
        }
        return true;
    }
}
