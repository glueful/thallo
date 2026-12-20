<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Contracts\Themes\ContentLoss;

/**
 * What an owner was shown about one change to the themes, and what their confirmation is tied to. It is
 * made and kept by {@see ThemeReviews}, and never changes.
 */
final class ThemeReview
{
    /**
     * @param int $created when, by the server's clock
     * @param string $action `install`, `duplicate`, `replace`, `restore`, `delete`
     * @param string $destination the name the theme will have, or has
     * @param ?string $upload the id of the upload it is made from
     * @param ?string $source the name of the theme it is made from
     * @param list<WorkspaceEffect> $goesLiveOn who ends on this theme
     * @param array<string,mixed> $shown
     * @param array<string,mixed> $binding
     * @param ?string $search the one for the content that visitors would lose; null: they lose none
     * @param ?ContentLoss $disappears what that has found, where the review was made just now. It names content,
     *        and whoever reads the review later may be somebody else, so it is not stored
     */
    public function __construct(
        public readonly string $token,
        public readonly string $userUuid,
        public readonly int $created,
        public readonly string $action,
        public readonly string $destination,
        public readonly ?string $upload,
        public readonly ?string $source,
        public readonly array $goesLiveOn,
        private readonly array $shown,
        private readonly array $binding,
        public readonly ?string $search = null,
        public readonly ?ContentLoss $disappears = null,
    ) {
    }

    /** @param ?ContentLoss $disappears what its search has found by now */
    public function with(?ContentLoss $disappears): self
    {
        return new self(
            $this->token,
            $this->userUuid,
            $this->created,
            $this->action,
            $this->destination,
            $this->upload,
            $this->source,
            $this->goesLiveOn,
            $this->shown,
            $this->binding,
            $this->search,
            $disappears,
        );
    }

    /**
     * For the owner: plain text in every field, with no path on the server and no URL. `more` has how many
     * rows of `conflicts` and of `overridden` are not in them, where some are not. `in_use` has what keeps the
     * theme from being deleted, a sentence for each. `keeps_current` says of replace and restore whether the
     * version served now is kept, so that Restore brings it back afterwards; null for the others.
     *
     * @param ?ContentLoss $readable `disappears` with the rows that whoever asks may read; without, it has none
     * @return array{
     *   token:string, action:string, destination:string, source:?string, taken:?string, installable:bool,
     *   card:array<string,mixed>, screenshot:?string, check:array<string,mixed>, left_out:list<string>,
     *   notices:list<string>, in_use:list<string>,
     *   conflicts:list<array<string,mixed>>, overridden:list<array<string,mixed>>, more:array<string,int>,
     *   uses:list<array<string,mixed>>,
     *   reserved:?array<string,mixed>, goes_live_on:list<array<string,mixed>>, keeps_current:?bool,
     *   disappears:?array<string,mixed>
     * }
     */
    public function toArray(?ContentLoss $readable = null): array
    {
        return [
            'token' => $this->token,
            'action' => $this->action,
            'destination' => $this->destination,
            'source' => $this->source,
        ] + $this->shown + [
            'keeps_current' => $this->binding['keeps_current'],
            'disappears' => ($readable ?? $this->disappears?->withoutRows())?->toArray(),
        ];
    }

    /** Whether the theme may take its place, as far as the review could tell. */
    public function installable(): bool
    {
        return $this->shown['installable'] === true;
    }

    /** @return array<string,mixed> what the confirmation is tied to; not for the owner */
    public function binding(): array
    {
        return $this->binding;
    }

    /** @return array<string,mixed> all of it, for {@see fromStored()} */
    public function toStored(): array
    {
        return [
            'token' => $this->token,
            'user' => $this->userUuid,
            'created' => $this->created,
            'action' => $this->action,
            'destination' => $this->destination,
            'upload' => $this->upload,
            'source' => $this->source,
            'goes_live_on' => array_map(static fn (WorkspaceEffect $effect): array => [
                'workspace' => get_object_vars($effect->workspace),
                'before' => $effect->before,
                'after' => $effect->after,
            ], $this->goesLiveOn),
            'shown' => $this->shown,
            'binding' => $this->binding,
            'search' => $this->search,
        ];
    }

    /**
     * @param array<string,mixed> $stored
     * @throws \TypeError when it is not what {@see toStored()} makes
     */
    public static function fromStored(array $stored): self
    {
        if (!self::fits($stored, self::stored())) {
            throw new \TypeError('This is no stored review.');
        }
        return new self(
            $stored['token'] ?? null,
            $stored['user'] ?? null,
            $stored['created'] ?? null,
            $stored['action'] ?? null,
            $stored['destination'] ?? null,
            $stored['upload'] ?? null,
            $stored['source'] ?? null,
            array_map(static fn (array $effect): WorkspaceEffect => new WorkspaceEffect(
                new WorkspaceUse(
                    $effect['workspace']['uuid'] ?? null,
                    $effect['workspace']['name'] ?? null,
                    $effect['workspace']['active'] ?? null,
                    $effect['workspace']['chose'] ?? null,
                    $effect['workspace']['live'] ?? null,
                    $effect['workspace']['choice'] ?? null,
                ),
                $effect['before'] ?? null,
                $effect['after'] ?? null,
            ), $stored['goes_live_on'] ?? null),
            $stored['shown'] ?? null,
            $stored['binding'] ?? null,
            $stored['search'] ?? null,
        );
    }

    /** @return array<string,mixed> the shape of what {@see toStored()} makes, for {@see fits()} */
    private static function stored(): array
    {
        $workspace = ['uuid' => '?string', 'name' => '?string']
            + ['active' => 'bool', 'chose' => 'bool', 'live' => 'bool'];
        $shown = [
            'taken' => '?string',
            'installable' => 'bool',
            'uses' => ['*' => $workspace],
            'goes_live_on' => ['*' => ['workspace' => $workspace, 'before' => 'string', 'after' => 'string']],
            'notices' => ['*' => 'string'],
            'in_use' => ['*' => 'string'],
            'reserved' => '?array',
            'screenshot' => '?string',
        ];
        $binding = [
            'user' => 'string',
            'created' => 'int',
            'action' => 'string',
            'destination' => 'string',
            'upload' => ['?' => ['id' => 'string', 'files' => '?string']],
            'source' => ['?' => ['name' => 'string', 'revision' => '?string', 'files' => '?string']],
            'previous' => '?string',
            'keeps_current' => '?bool',
            'there' => ['revision' => 'string', 'folders' => ['*' => 'string'], 'links' => ['*' => 'string']],
            'render_theme' => 'bool',
            'workspaces' => ['*' => [
                'uuid' => 'string',
                'active' => 'bool',
                'choice' => 'string',
                'before' => 'string',
                'after' => 'string',
                'overrides' => ['*' => 'string'],
            ]],
            'loses' => ['visitors' => ['*' => ['*' => 'string']], 'inactive' => ['*' => ['*' => 'string']]],
        ];
        return [
            'goes_live_on' => ['*' => [
                'workspace' => $workspace + ['choice' => 'string'],
                'before' => 'string',
                'after' => 'string',
            ]],
            'shown' => $shown + array_fill_keys(
                ['card', 'check', 'left_out', 'conflicts', 'overridden', 'more'],
                'array',
            ),
            'binding' => $binding,
            'search' => '?string',
        ];
    }

    /**
     * @param string|array<string,mixed> $shape a type, with `?` where it may be null; `['*' => shape]` for
     *        a list or a map of these; `['?' => shape]` for one or null; else the keys it has to have
     */
    private static function fits(mixed $value, string|array $shape): bool
    {
        if (is_string($shape)) {
            $type = get_debug_type($value);
            return $type === ltrim($shape, '?') || ($type === 'null' && $shape[0] === '?');
        }
        if (isset($shape['?'])) {
            return $value === null || self::fits($value, $shape['?']);
        }
        if (!is_array($value)) {
            return false;
        }
        $keys = isset($shape['*']) ? array_fill_keys(array_keys($value), $shape['*']) : $shape;
        foreach ($keys as $key => $of) {
            if (!array_key_exists($key, $value) || !self::fits($value[$key], $of)) {
                return false;
            }
        }
        return true;
    }
}
