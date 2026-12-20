<?php

declare(strict_types=1);

namespace Thallo\Contracts\Themes;

/**
 * It cannot be looked for what a change would hide, and trying again does not help: something has to be done on the
 * server first. Nothing was changed. The message says what, in words for whoever runs the site.
 */
final class ContentLossUnavailable extends \RuntimeException
{
    /** The new version is there, and its migrations have not run. */
    public const UPDATE = 'update';
    /** PHP may not use as much memory as the list takes. */
    public const MEMORY = 'memory';

    /** @param self::* $reason */
    private function __construct(public readonly string $reason, string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public static function beforeMigrations(?\Throwable $previous = null): self
    {
        return new self(self::UPDATE, 'Finish the update first: run the migrations. The command is '
            . '"php glueful migrate:run", in the site\'s folder on the server. Until then no theme can be changed that '
            . 'would hide content, and nothing was changed.', $previous);
    }

    /** @param string $limit as PHP has it, such as 128M */
    public static function outOfMemory(string $limit): self
    {
        return new self(self::MEMORY, 'This theme would hide content in so many places that the server cannot list '
            . "them all: PHP may use only {$limit} of memory there. Nothing was changed. Ask your host to raise "
            . 'PHP\'s memory_limit. To install, replace or restore a theme you can also use the terminal, where you '
            . 'set it yourself: php -d memory_limit=-1 glueful render:theme:replace, for example.');
    }
}
