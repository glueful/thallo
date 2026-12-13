<?php

declare(strict_types=1);

namespace Thallo\Render\Http;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Render\Themes\ThemeManagement;

/** The zip in a request, or why there is none: PHP leaves out what it would not take, and says little. */
final class ThemeUploadRequest
{
    private const FIELD = 'file';

    public function __construct(
        private readonly ThemeManagement $management,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @return string where it is, until the request is over
     * @throws ThemeUploadRefused
     */
    public function zip(Request $request): string
    {
        $file = $request->files->all()[self::FIELD] ?? null;
        if (is_array($file)) {
            throw new ThemeUploadRefused(422, 'invalid', 'Send one zip at a time.');
        }
        if (!$file instanceof UploadedFile) {
            // Over post_max_size PHP drops the whole body, so the length alone says what happened.
            throw (int) $request->server->get('CONTENT_LENGTH') > $this->management->maxBytes()
                ? $this->tooLarge()
                : self::noFile();
        }
        if (!$file->isValid()) {
            throw $this->refusal($file);
        }
        return (int) $file->getSize() > $this->management->maxBytes()
            ? throw $this->tooLarge()
            : $file->getPathname();
    }

    private function refusal(UploadedFile $file): ThemeUploadRefused
    {
        switch ($file->getError()) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                return $this->tooLarge();
            case UPLOAD_ERR_NO_FILE:
                return self::noFile();
            case UPLOAD_ERR_NO_TMP_DIR:
            case UPLOAD_ERR_CANT_WRITE:
            case UPLOAD_ERR_EXTENSION:
                $this->logger?->error("[Thallo] PHP did not take a theme upload: {$file->getErrorMessage()}");
                return new ThemeUploadRefused(
                    500,
                    'server',
                    'The server could not take the file: it has no temporary folder that PHP can write to, or no '
                        . 'room there, or an extension of PHP stopped it. The server\'s log says which. Or install '
                        . 'the theme from a terminal: ' . ThemeManagement::COMMAND,
                );
            default:
                return new ThemeUploadRefused(422, 'no_file', 'The zip did not arrive whole. Send it again.');
        }
    }

    private function tooLarge(): ThemeUploadRefused
    {
        $most = round($this->management->maxBytes() / 1048576, 1) . ' MB';
        return new ThemeUploadRefused(413, 'too_large', $this->management->isLimitedByPhp()
            ? "The zip is too large for this server, where an upload may be {$most} at most. PHP's "
                . 'upload_max_filesize and post_max_size set that. Or install the theme from a terminal: '
                . ThemeManagement::COMMAND
            : "The zip is too large. It may be {$most} at most.");
    }

    private static function noFile(): ThemeUploadRefused
    {
        return new ThemeUploadRefused(422, 'no_file', 'Choose the zip of a theme to upload.');
    }
}
