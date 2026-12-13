<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

/**
 * A theme's screenshot as a `data:` URI, for a theme that has no address to show it from. What is sent is
 * an image to its last byte: its own parts are followed from the first to the end, so neither a file
 * that only starts like one nor anything that comes after it gets through. Nothing is drawn here.
 */
final class ThemeScreenshot
{
    /** What a browser would have to unpack: 20 million pixels take 80 MB. */
    private const MOST_PIXELS = 20_000_000;
    private const LONGEST_SIDE = 10_000;

    private const TYPES = [
        IMAGETYPE_PNG => 'image/png',
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_WEBP => 'image/webp',
    ];

    /** @return ?string null when the file is no image of a kind and size that is shown */
    public static function dataUri(string $file): ?string
    {
        $bytes = @file_get_contents($file, false, null, 0, ThemeCard::MAX_SCREENSHOT_BYTES + 1);
        if ($bytes === false || $bytes === '' || strlen($bytes) > ThemeCard::MAX_SCREENSHOT_BYTES) {
            return null;
        }
        $about = @getimagesizefromstring($bytes);
        if ($about === false) {
            return null;
        }
        [$width, $height, $type] = $about;
        if (
            !isset(self::TYPES[$type]) || $width < 1 || $height < 1
            || max($width, $height) > self::LONGEST_SIDE || $width * $height > self::MOST_PIXELS
        ) {
            return null;
        }
        $end = match ($type) {
            IMAGETYPE_PNG => self::endOfPng($bytes),
            IMAGETYPE_JPEG => self::endOfJpeg($bytes),
            default => self::endOfWebp($bytes),
        };
        return $end === null
            ? null
            : 'data:' . self::TYPES[$type] . ';base64,' . base64_encode(substr($bytes, 0, $end));
    }

    /** Length, type, contents and checksum, over and over until IEND. */
    private static function endOfPng(string $bytes): ?int
    {
        $hasPicture = false;
        for ($at = 8; $at + 12 <= strlen($bytes); $at = $next) {
            $size = self::number('N', $bytes, $at);
            $type = substr($bytes, $at + 4, 4);
            $next = $at + 12 + $size;
            if ($next > strlen($bytes)) {
                return null;
            }
            if (crc32(substr($bytes, $at + 4, 4 + $size)) !== self::number('N', $bytes, $next - 4)) {
                return null;
            }
            if ($type === 'IEND') {
                return $hasPicture ? $next : null;
            }
            $hasPicture = $hasPicture || $type === 'IDAT';
        }
        return null;
    }

    /** Segments that say how long they are; after a start of scan, data up to the next marker. */
    private static function endOfJpeg(string $bytes): ?int
    {
        $hasPicture = false;
        $at = 2;
        while (preg_match('/\G\xFF+([^\x00\xFF])/s', $bytes, $marker, 0, $at) === 1) {
            $at += strlen($marker[0]);
            if ($marker[1] === "\xD9") {
                return $hasPicture ? $at : null;
            }
            if ($at + 2 > strlen($bytes)) {
                return null;
            }
            $at += self::number('n', $bytes, $at);
            if ($marker[1] !== "\xDA") {
                continue;
            }
            $hasPicture = true;
            // FF00 is an FF of the data, and D0 to D7 stand between its parts.
            if (preg_match('/\xFF+[^\x00\xD0-\xD7\xFF]/s', $bytes, $found, PREG_OFFSET_CAPTURE, $at) !== 1) {
                return null;
            }
            $at = $found[0][1];
        }
        return null;
    }

    /** One size for all, and then parts that each say their own. */
    private static function endOfWebp(string $bytes): ?int
    {
        $end = 8 + self::number('V', $bytes, 4);
        $hasPicture = false;
        $at = 12;
        while ($at + 8 <= $end && $end <= strlen($bytes)) {
            $hasPicture = $hasPicture || in_array(substr($bytes, $at, 4), ['VP8 ', 'VP8L', 'ANMF'], true);
            $size = self::number('V', $bytes, $at + 4);
            $at += 8 + $size + $size % 2;
        }
        return $hasPicture && $at === $end ? $end : null;
    }

    private static function number(string $format, string $bytes, int $at): int
    {
        return (int) unpack($format, $bytes, $at)[1];
    }
}
