<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Support;

/** A zip written byte by byte, so that it can say what ZipArchive would not write. */
final class HandMadeZip
{
    public const FILE = 0100644;
    public const LINK = 0120777;

    /**
     * @param list<array{name: string, data?: string, mode?: int, system?: int, flags?: int, method?: int,
     *        size?: int, crc?: int, stored?: string}> $entries `size` and `crc`: what the zip says of the
     *        data; `stored`: the bytes in the zip, for a method other than storing and deflating
     */
    public static function bytes(array $entries): string
    {
        $files = $list = '';
        foreach ($entries as $entry) {
            $data = $entry['data'] ?? 'x';
            $method = $entry['method'] ?? 8;
            $stored = $entry['stored'] ?? ($method === 8 ? (string) gzdeflate($data, 9) : $data);
            $about = pack(
                'vvvvVVVvv',
                $entry['flags'] ?? 0,
                $method,
                0,
                0x21,
                $entry['crc'] ?? crc32($data),
                strlen($stored),
                $entry['size'] ?? strlen($data),
                strlen($entry['name']),
                0,
            );
            $list .= pack('VCCv', 0x02014b50, 20, $entry['system'] ?? 3, 20) . $about
                . pack('vvvVV', 0, 0, 0, ($entry['mode'] ?? self::FILE) << 16, strlen($files)) . $entry['name'];
            $files .= pack('Vv', 0x04034b50, 20) . $about . $entry['name'] . $stored;
        }
        $count = count($entries);
        return $files . $list
            . pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($list), strlen($files), 0);
    }
}
