<?php

declare(strict_types=1);

namespace Thallo\Render\Http;

use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Thallo\Render\Themes\Store\ThemeFiles;

/**
 * A theme's zip, sent piece by piece from a folder of its own in the system's temporary folder. The folder
 * goes with the answer: also where it was never sent, as for a HEAD request, or only in part.
 */
final class ThemeZip extends BinaryFileResponse
{
    /** @param string $folder from {@see newFolder()}, with the zip in it */
    public function __construct(private readonly string $folder, string $zip, string $fileName)
    {
        parent::__construct($zip, public: false, autoLastModified: false);
        $this->headers->set('Content-Type', 'application/zip');
        $this->headers->set('Content-Length', (string) filesize($zip));
        $this->headers->set(
            'Content-Disposition',
            $this->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $fileName),
        );
        $this->headers->set('Cache-Control', 'private, no-store');
        $this->headers->set('X-Content-Type-Options', 'nosniff');
    }

    public function __destruct()
    {
        self::remove($this->folder);
    }

    /** @throws \RuntimeException */
    public static function newFolder(): string
    {
        return ThemeFiles::temporary('theme-zip');
    }

    public static function remove(string $folder): void
    {
        ThemeFiles::removeTemporary($folder);
    }
}
