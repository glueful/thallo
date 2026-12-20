<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Archive;

/** The blocks and pages made for a zip cannot go into it: nothing is sent. */
final class ThemePartsRefused extends \RuntimeException
{
    /** @param list<string> $list what, one by one */
    private function __construct(
        string $message,
        public readonly bool $isChange,
        public readonly array $list,
        public readonly bool $isMissing = false,
    ) {
        parent::__construct($message);
    }

    /** @param list<string> $paths files the zip was to hold and does not */
    public static function missing(array $paths): self
    {
        sort($paths, SORT_STRING);
        return new self(
            'A file the blocks need did not go into the zip, so nothing was downloaded. Put the file itself in its '
                . 'place, not a link to it, and review again.',
            false,
            $paths,
            true,
        );
    }

    /** @param list<string> $sources what was read again and is not as it was */
    public static function changed(array $sources): self
    {
        sort($sources, SORT_STRING);
        return new self(
            'Something changed since the review. Nothing was downloaded. Review again.',
            true,
            array_values(array_unique($sources)),
        );
    }

    /** @param list<string> $places each file and place with an id of this site */
    public static function holdsIds(array $places): self
    {
        return new self(
            'A file made for the zip still holds an id of this site, so nothing was downloaded. Change what is '
                . 'named below, or leave it out, and review again.',
            false,
            $places,
        );
    }
}
