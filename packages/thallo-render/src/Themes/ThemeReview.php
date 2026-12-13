<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

/**
 * What an owner was shown about one change to the themes, and what their confirmation is tied to. It is
 * made and kept by {@see ThemeReviews}, and never changes.
 */
final class ThemeReview
{
    /**
     * @param int $created when, by the server's clock
     * @param string $action `install`, `duplicate`
     * @param string $destination the name the theme will have
     * @param ?string $upload the id of the upload it is made from
     * @param ?string $source the name of the theme it is made from
     * @param list<WorkspaceEffect> $goesLiveOn who ends on this theme
     * @param array<string,mixed> $shown
     * @param array<string,mixed> $binding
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
    ) {
    }

    /**
     * For the owner: plain text in every field, with no path on the server and no URL.
     *
     * @return array{
     *   token:string, action:string, destination:string, source:?string, taken:?string, installable:bool,
     *   card:array<string,mixed>, screenshot:?string, check:array<string,mixed>, left_out:list<string>,
     *   conflicts:list<array<string,mixed>>, overridden:list<array<string,mixed>>, uses:list<array<string,mixed>>,
     *   reserved:?array<string,mixed>, goes_live_on:list<array<string,mixed>>
     * }
     */
    public function toArray(): array
    {
        return [
            'token' => $this->token,
            'action' => $this->action,
            'destination' => $this->destination,
            'source' => $this->source,
        ] + $this->shown;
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
        ];
    }

    /**
     * @param array<string,mixed> $stored
     * @throws \TypeError when it is not what {@see toStored()} makes
     */
    public static function fromStored(array $stored): self
    {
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
        );
    }
}
