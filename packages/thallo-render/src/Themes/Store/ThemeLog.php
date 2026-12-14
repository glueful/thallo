<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

use Psr\Log\LoggerInterface;

/** What theme changes have to say on the side. A log that cannot be written never changes how one ends. */
final class ThemeLog
{
    public static function error(?LoggerInterface $logger, string $message): void
    {
        self::write(static fn () => $logger?->error("[Thallo] {$message}"));
    }

    public static function warning(?LoggerInterface $logger, string $message): void
    {
        self::write(static fn () => $logger?->warning("[Thallo] {$message}"));
    }

    private static function write(\Closure $write): void
    {
        try {
            $write();
        } catch (\Throwable) {
            // There is nowhere left to say so.
        }
    }
}
