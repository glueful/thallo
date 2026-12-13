<?php

declare(strict_types=1);

namespace Thallo\Render\Http;

/** A request that brought no zip. The message is for the owner. */
final class ThemeUploadRefused extends \RuntimeException
{
    /** @param 'no_file'|'invalid'|'too_large'|'server' $reason */
    public function __construct(public readonly int $status, public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
