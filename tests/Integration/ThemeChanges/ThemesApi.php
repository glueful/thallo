<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeChanges;

use Glueful\Application;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Thallo\Core\Tests\Support\Rbac\SignsInWithApiKeys;
use Thallo\Core\Tests\Support\ThemeFixture;

/** Requests to the theme routes, sent through the whole kernel. */
trait ThemesApi
{
    use ReviewedThemes;
    use SignsInWithApiKeys;

    /** @var list<string> */
    private array $zips = [];

    /** @var array<string,string> */
    private array $alwaysSent = [];

    /**
     * @param array{uuid: string, headers: array<string,string>}|null $who
     * @param array<string,mixed>|string|null $body
     * @param array<string,mixed> $files
     * @param array<string,string> $headers
     */
    private function send(
        ?array $who,
        string $method,
        string $path,
        array|string|null $body = null,
        array $files = [],
        array $headers = [],
        ?Application $app = null,
    ): Response {
        $this->nextRequest();
        $headers += ($who['headers'] ?? ['HTTP_ACCEPT' => 'application/json']) + $this->alwaysSent;
        if ($files === []) {
            $headers += ['CONTENT_TYPE' => 'application/json'];
        }
        $content = is_array($body) ? (string) json_encode($body) : $body;
        $uri = str_starts_with($path, '/v1/') ? $path : "/v1/admin/render{$path}";
        $request = Request::create($uri, $method, [], [], $files, $headers, $content);
        $app ??= new Application($this->appContext());
        $answer = $app->handle($request);
        $app->terminate($request, $answer); // lets go of the workspace it was for
        $said = (string) $answer->getContent();
        self::assertStringNotContainsString($this->appContext()->getBasePath(), stripslashes($said));
        return $answer;
    }

    /**
     * @param array<string,mixed>|string|null $body
     * @return array<string,mixed> `data`, or what was said about the refusal
     */
    private function said(int $status, ?array $who, string $method, string $path, array|string|null $body = null): array
    {
        return self::read($status, $this->send($who, $method, $path, $body));
    }

    /** @return array<string,mixed> */
    private static function read(int $status, Response $answer): array
    {
        self::assertSame($status, $answer->getStatusCode(), (string) $answer->getContent());
        $json = json_decode((string) $answer->getContent(), true);
        if ($status < 400) {
            return $json['data'];
        }
        $details = $json['error']['details'] ?? [];
        if ($details !== []) {
            $more = ($details['reason'] ?? null) === 'would_hide' ? ['code', 'loss'] : [];
            self::assertSame(['reason', 'message', 'list', 'review', ...$more], array_keys($details));
            self::assertSame($json['message'], $details['message']);
        }
        return ['message' => $json['message']] + $details;
    }

    /**
     * @param array<string,string> $files
     * @param array<string,mixed> $json
     */
    private function zip(array $files = [], array $json = [], string $name = 'whatever'): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'theme');
        $this->zips[] = $path;
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        $files += [
            'theme.json' => ThemeFixture::json($name, $json),
            'templates/a.twig' => 'a',
            'assets/site.css' => '.a {}',
        ];
        foreach ($files as $file => $contents) {
            $zip->addFromString($file, $contents);
        }
        $zip->close();
        return new UploadedFile($path, 'theme.zip', 'application/zip', test: true);
    }

    /**
     * @param array{uuid: string, headers: array<string,string>} $who
     * @return array{upload: string, review: array<string,mixed>}
     */
    private function uploaded(array $who, ?UploadedFile $zip = null): array
    {
        return self::read(201, $this->send($who, 'POST', '/themes/uploads', files: ['file' => $zip ?? $this->zip()]));
    }

    /** @return array<string,mixed> a review of the upload under the name */
    private function reviewed(array $who, string $upload, string $name): array
    {
        return $this->said(200, $who, 'POST', "/themes/uploads/{$upload}/review", ['name' => $name])['review'];
    }

    private function removeWhatWasSent(): void
    {
        $this->signEveryoneOut();
        array_map(static fn (string $zip): bool => @unlink($zip), $this->zips);
        $this->zips = [];
        $this->removeReviewedThemes();
    }
}
