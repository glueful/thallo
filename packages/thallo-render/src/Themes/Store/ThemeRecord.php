<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

/**
 * What is installed under one theme name: the version served now, the one before it, and every
 * revision a version still on disk has been served under. Never changed in place: each change is a
 * new record. A waiting version takes effect at the database commit, before the record is written.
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
     * @param ?int $folderReplaced when an installed version first took the place of the hand-copied folder
     * @param ?array{name: string, link: ?string} $deletedFolder of a deleted theme, its hand-copied folder: the
     *        name it has in themes/, and where that is a link, which one ({@see DeletedFolder}). null: it had none
     */
    private function __construct(
        public readonly string $name,
        public readonly ?string $current,
        public readonly ?string $previous,
        public readonly string $revision,
        public readonly array $revisions,
        public readonly array $retired,
        public readonly bool $deleted,
        public readonly ?int $folderReplaced = null,
        public readonly ?array $deletedFolder = null,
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
     * @param bool $isCurrentGone whether the version served until now is no longer on the disk, and the one
     *        before it is ({@see ThemeResolver::previousAfterReplacing()}): that one stays the previous one
     */
    public function replacedBy(string $version, bool $isCurrentGone = false): self
    {
        $this->refuseIfDeleted();
        self::refuseUnlessServable($version);
        if (in_array($version, $this->revisions, true)) {
            throw new \LogicException("Theme '{$this->name}' already has version {$version}.");
        }
        [$previous, $leaves] = $isCurrentGone
            ? [$this->previous, $this->current]
            : [$this->current, $this->previous];
        $retired = $this->retired;
        if ($leaves !== null && $leaves !== self::FOLDER) {
            $retired[$leaves] = time();
        }
        $folderReplaced = $this->folderReplaced ?? ($this->current === self::FOLDER ? time() : null);
        return $this->serving($version, $previous, $retired, $folderReplaced);
    }

    public function restored(): self
    {
        $this->refuseIfDeleted();
        if ($this->previous === null) {
            throw new \LogicException("Theme '{$this->name}' has no previous version.");
        }
        return $this->serving($this->previous, $this->current, $this->retired, $this->folderReplaced);
    }

    /** Also used if the process stopped between writing the new record and removing its note. */
    public static function withWaiting(?self $record, WaitingVersion $waiting): ?self
    {
        if ($record !== null && $record->name !== $waiting->theme) {
            throw new \LogicException('The waiting version belongs to another theme.');
        }
        // A previous release may have changed or deleted the record without knowing about the note.
        if ($record?->revision !== $waiting->baseRevision || isset($record->revisions[$waiting->revision])) {
            return $record;
        }
        if ($record === null && $waiting->previous === self::FOLDER && $waiting->folderRevision !== null) {
            $record = self::installed($waiting->theme, self::FOLDER)->usingRevision($waiting->folderRevision);
        }
        if (!$waiting->isCopied) {
            if ($record?->previous !== $waiting->version) {
                throw new \LogicException('The waiting Restore does not name the previous version.');
            }
            $new = $record->restored();
        } elseif ($record === null) {
            $new = self::installed($waiting->theme, $waiting->version);
        } else {
            $gone = $record->previous !== null && $waiting->previous === $record->previous;
            $new = $record->replacedBy($waiting->version, $gone);
        }
        return $new->usingRevision($waiting->revision);
    }

    private function usingRevision(string $revision): self
    {
        $revisions = $this->revisions;
        unset($revisions[$this->revision]);
        if (isset($revisions[$revision])) {
            throw new \LogicException('The waiting revision has already been used.');
        }
        $revisions[$revision] = $this->current;
        return new self(
            $this->name,
            $this->current,
            $this->previous,
            $revision,
            $revisions,
            $this->retired,
            false,
            $this->folderReplaced,
        );
    }

    /** The last one that a version it has was served under. */
    public function revisionOf(string $version): ?string
    {
        return array_key_last(array_filter($this->revisions, static fn (string $of): bool => $of === $version));
    }

    /**
     * Nothing is served any more, so no version is current or previous and each can be dropped.
     *
     * @param ?array{name: string, link: ?string} $folder the hand-copied folder that goes with it
     */
    public function markDeleted(?array $folder = null): self
    {
        if ($folder !== null && strtolower($folder['name']) !== $this->name) {
            throw new \InvalidArgumentException("'{$folder['name']}' is not the folder of theme '{$this->name}'.");
        }
        return new self(
            $this->name,
            null,
            null,
            $this->unusedId(),
            $this->revisions,
            $this->retired,
            true,
            deletedFolder: $folder,
        );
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
            $this->folderReplaced,
            $this->deletedFolder,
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
            'folder_replaced' => $this->folderReplaced,
            'deleted_folder' => $this->deletedFolder,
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
        $keys = ['name', 'current', 'previous', 'revision', 'revisions', 'retired', 'deleted', 'folder_replaced',
            'deleted_folder'];
        foreach ($keys as $key) {
            if (!array_key_exists($key, $data)) {
                throw new \InvalidArgumentException("it has no \"{$key}\"");
            }
        }
        [
            'name' => $name, 'current' => $current, 'previous' => $previous, 'revision' => $revision,
            'revisions' => $revisions, 'retired' => $retired, 'deleted' => $deleted,
            'folder_replaced' => $folderReplaced, 'deleted_folder' => $deletedFolder,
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
            'folder_replaced' => $folderReplaced === null || is_int($folderReplaced),
            'deleted_folder' => $deletedFolder === null
                || ($deleted === true && self::isFolderOf($name, $deletedFolder)),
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
        return new self(
            $name,
            $current,
            $previous,
            $revision,
            $revisions,
            $retired,
            $deleted,
            $folderReplaced,
            $deletedFolder,
        );
    }

    /** @param array<string,int> $retired */
    private function serving(string $current, ?string $previous, array $retired, ?int $folderReplaced): self
    {
        unset($retired[$current], $retired[(string) $previous]);
        $revision = $this->unusedId();
        $revisions = $this->revisions;
        $revisions[$revision] = $current;
        return new self(
            $this->name,
            $current,
            $previous,
            $revision,
            $revisions,
            $retired,
            false,
            $folderReplaced,
        );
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

    private static function isFolderOf(mixed $name, mixed $folder): bool
    {
        return is_array($folder) && array_keys($folder) === ['name', 'link']
            && is_string($folder['name']) && strtolower($folder['name']) === $name
            && ($folder['link'] === null
                || (is_string($folder['link']) && preg_match('/\A[0-9a-f]{64}\z/', $folder['link']) === 1));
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
