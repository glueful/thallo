<?php

declare(strict_types=1);

namespace Thallo\Render\Http\Controllers;

use Glueful\Auth\UserIdentity;
use Glueful\Http\Response;
use Glueful\Routing\Attributes\ApiOperation;
use Glueful\Routing\Attributes\ApiRequestBody;
use Glueful\Routing\Attributes\ApiResponse;
use Glueful\Routing\Attributes\QueryParam;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Thallo\Contracts\Themes\ThemeChangeAuthority;
use Thallo\Render\Http\ThemeDuplicateBody;
use Thallo\Render\Http\ThemeDuplicateReviewBody;
use Thallo\Render\Http\ThemeInstallBody;
use Thallo\Render\Http\ThemeRefusals;
use Thallo\Render\Http\ThemeReviewBody;
use Thallo\Render\Http\ThemeUploadRequest;
use Thallo\Render\Http\ThemeZip;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Archive\ThemeArchiveWriter;
use Thallo\Render\Themes\Check\ThemeProblem;
use Thallo\Render\Themes\Store\ResolvedTheme;
use Thallo\Render\Themes\Store\ThemeManifest;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeChangeRefused;
use Thallo\Render\Themes\ThemeChanges;
use Thallo\Render\Themes\ThemeConfirmations;
use Thallo\Render\Themes\ThemeGallery;
use Thallo\Render\Themes\ThemeReviews;
use Thallo\Render\Themes\ThemeUploads;
use Thallo\Render\Themes\ThemeUsage;

/**
 * Uploading, reviewing, installing, duplicating and downloading a theme. Every route asks for
 * templates.manage; what changes the themes is also asked of {@see ThemeChangeAuthority}, before anything of
 * the request is looked at, since every workspace uses the same files. A confirmation is a review's token and
 * the boxes that were ticked: what is made is what that review showed.
 */
final class ThemesAdminController
{
    /** The most rows of one list about a download. */
    private const MOST_ROWS = 500;

    /** @param \Closure(): string $workspace the uuid of the one that asks; '' on a single site */
    public function __construct(
        private readonly ThemeChangeAuthority $authority,
        private readonly ThemeUploadRequest $sent,
        private readonly ThemeUploads $uploads,
        private readonly ThemeReviews $reviews,
        private readonly ThemeChanges $changes,
        private readonly ThemeConfirmations $confirmations,
        private readonly ThemeRefusals $refusals,
        private readonly ThemeGallery $gallery,
        private readonly ThemeResolver $themes,
        private readonly ThemeUsage $usage,
        private readonly ThemeArchiveWriter $writer,
        private readonly \Closure $workspace,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    #[ApiOperation(
        summary: 'Upload a theme and review installing it',
        description: 'The zip of one theme. Nothing is installed: it waits for an hour, and the answer has its '
            . 'id and a review of installing it, under the name in its theme.json or one near it. With workspaces on, '
            . 'every route that changes themes also asks for `tenancy.access_any`.',
        tags: ['Thallo Templates'],
    )]
    #[ApiRequestBody(
        inlineSchema: [
            'type' => 'object',
            'required' => ['file'],
            'properties' => ['file' => ['type' => 'string', 'format' => 'binary']],
        ],
        contentType: 'multipart/form-data',
    )]
    #[ApiResponse(201, description: '`{upload, review}`.')]
    #[ApiResponse(403, description: 'Not allowed to change themes.')]
    #[ApiResponse(413, description: 'The zip is too large; the message has the limit.')]
    #[ApiResponse(422, description: 'No zip, several, or one that is not a theme. `error.details` has '
        . '`{reason, message, list, review}`, as for every refusal here.')]
    public function upload(Request $request): Response
    {
        return $this->change($request, function (string $user) use ($request): Response {
            $zip = $this->sent->zip($request);
            ThemeChanges::takeTime();
            $upload = $this->uploads->stage($zip, $user);
            try {
                $name = ThemeManifest::nameFor((string) $this->uploads->dir($upload, $user));
                $review = $this->reviews->install($upload, $user, $name);
            } catch (\Throwable $e) {
                $this->letGo($upload, $user); // nobody is told its id
                throw $e;
            }
            return Response::created(['upload' => $upload, 'review' => $review->toArray()], 'Theme uploaded.');
        });
    }

    #[ApiOperation(
        summary: 'Review installing an upload under a name',
        description: 'A new review each time, with a token of its own.',
        tags: ['Thallo Templates'],
    )]
    #[ApiRequestBody(schema: ThemeReviewBody::class)]
    #[ApiResponse(200, description: '`{review}`.')]
    #[ApiResponse(403, description: 'Not allowed to change themes.')]
    #[ApiResponse(404, description: 'The upload is no longer there, or is another user\'s.')]
    #[ApiResponse(422, description: 'No theme may have this name.')]
    public function review(Request $request, string $id): Response
    {
        return $this->change($request, function (string $user) use ($request, $id): Response {
            if ($this->uploads->dir($id, $user) === null) {
                return ThemeRefusals::say(404, 'gone', 'The upload is no longer there. Upload the theme again.');
            }
            ThemeChanges::takeTime();
            $review = $this->reviews->install($id, $user, self::text(self::body($request), 'name'));
            return Response::success(['review' => $review->toArray()]);
        });
    }

    #[ApiOperation(
        summary: 'Install the reviewed upload',
        description: 'Takes the review\'s token and the two boxes. The same confirmation sent again, because its '
            . 'answer was lost, gets the same answer while the theme is there as it was installed.',
        tags: ['Thallo Templates'],
    )]
    #[ApiRequestBody(schema: ThemeInstallBody::class)]
    #[ApiResponse(200, description: '`{theme, themes}`: its name, and every theme that can be chosen.')]
    #[ApiResponse(403, description: 'Not allowed to change themes.')]
    #[ApiResponse(409, description: 'Something changed since the review: `error.details.review` is a new one, or '
        . 'null where it has to start again. With the reason `busy` another theme change is running.')]
    #[ApiResponse(422, description: 'Refused, and nothing was changed; `error.details.reason` says why.')]
    #[ApiResponse(503, description: 'The database could not keep other theme changes out. Nothing was changed.')]
    public function install(Request $request): Response
    {
        return $this->change($request, function (string $user) use ($request): Response {
            $body = self::body($request);
            $token = self::token($body);
            if (($body['trust'] ?? null) !== true) {
                return ThemeRefusals::say(
                    422,
                    'trust',
                    'A theme can run code in your visitors\' browsers. Say that you trust where this theme came from.',
                );
            }
            return $this->confirm('install', $token, $user, ($body['live'] ?? null) === true);
        });
    }

    #[ApiOperation(
        summary: 'Review copying a theme to a new name',
        tags: ['Thallo Templates'],
    )]
    #[ApiRequestBody(schema: ThemeDuplicateReviewBody::class)]
    #[ApiResponse(200, description: '`{review}`.')]
    #[ApiResponse(403, description: 'Not allowed to change themes.')]
    #[ApiResponse(422, description: 'No such theme, or no theme may have this name.')]
    public function reviewDuplicate(Request $request): Response
    {
        return $this->change($request, function (string $user) use ($request): Response {
            $body = self::body($request);
            ThemeChanges::takeTime();
            $review = $this->reviews->duplicate(self::text($body, 'from'), $user, self::text($body, 'name'));
            return Response::success(['review' => $review->toArray()]);
        });
    }

    #[ApiOperation(
        summary: 'Make the reviewed copy of a theme',
        description: 'Takes the token of a review from `POST /v1/admin/render/themes/duplicate/review`, not a '
            . 'name and a source.',
        tags: ['Thallo Templates'],
    )]
    #[ApiRequestBody(schema: ThemeDuplicateBody::class)]
    #[ApiResponse(200, description: '`{theme, themes}`: its name, and every theme that can be chosen.')]
    #[ApiResponse(403, description: 'Not allowed to change themes.')]
    #[ApiResponse(409, description: 'Something changed since the review: `error.details.review` is a new one, or '
        . 'null where it has to start again. With the reason `busy` another theme change is running.')]
    #[ApiResponse(422, description: 'Refused, and nothing was changed; `error.details.reason` says why.')]
    #[ApiResponse(503, description: 'The database could not keep other theme changes out. Nothing was changed.')]
    public function duplicate(Request $request): Response
    {
        return $this->change($request, function (string $user) use ($request): Response {
            $body = self::body($request);
            if (!isset($body['review']) && isset($body['name'])) {
                return ThemeRefusals::say(
                    422,
                    'invalid',
                    'Duplicating a theme starts with a review now, and nothing was copied. Reload the page and try '
                        . 'again. Over the API, ask for the review with POST /v1/admin/render/themes/duplicate/review, '
                        . 'and send its token here.',
                );
            }
            return $this->confirm('duplicate', self::token($body), $user, ($body['live'] ?? null) === true);
        });
    }

    #[ApiOperation(summary: 'Throw an upload away', tags: ['Thallo Templates'])]
    #[ApiResponse(200, description: 'It is not there any more, or never was.')]
    #[ApiResponse(403, description: 'Not allowed to change themes.')]
    public function discard(Request $request, string $id): Response
    {
        return $this->change($request, function (string $user) use ($id): Response {
            $this->letGo($id, $user);
            return Response::success(null, 'The upload was thrown away.');
        });
    }

    #[ApiOperation(summary: 'Download a theme as a zip', tags: ['Thallo Templates'])]
    #[QueryParam('overrides', 'boolean', 'With this workspace\'s changes in the Theme editor.')]
    #[ApiResponse(200, description: 'The zip.', contentType: 'application/zip', body: 'binary')]
    #[ApiResponse(404, description: 'No such theme.')]
    public function download(Request $request, string $name): HttpResponse
    {
        return $this->zipped($request, $name, fn (ResolvedTheme $theme, string $folder, string $zip): HttpResponse
            => new ThemeZip($folder, $zip, $this->writer->fileName($theme)));
    }

    #[ApiOperation(
        summary: 'What a download of a theme leaves out, and why another site would refuse it',
        tags: ['Thallo Templates'],
    )]
    #[QueryParam('overrides', 'boolean', 'With this workspace\'s changes in the Theme editor.')]
    #[ApiResponse(200, description: '`{left_out, problems, more}`; `more` has how many rows of each are not in it.')]
    #[ApiResponse(404, description: 'No such theme.')]
    public function checkDownload(Request $request, string $name): HttpResponse
    {
        return $this->zipped($request, $name, static function (
            ResolvedTheme $theme,
            string $folder,
            string $zip,
            array $said,
        ): Response {
            ThemeZip::remove($folder);
            $problems = array_slice($said['problems'], 0, self::MOST_ROWS);
            return Response::success([
                'left_out' => array_slice($said['leftOut'], 0, self::MOST_ROWS),
                'problems' => array_map(static fn (ThemeProblem $p): array => $p->toArray(), $problems),
                'more' => [
                    'left_out' => max(0, count($said['leftOut']) - self::MOST_ROWS),
                    'problems' => max(0, count($said['problems']) - self::MOST_ROWS),
                ],
            ]);
        });
    }

    /** @param \Closure(string): Response $do gets the user's uuid */
    private function change(Request $request, \Closure $do): Response
    {
        $user = self::userUuid($request);
        if ($user === null || !$this->authority->allows($request)) {
            return ThemeRefusals::say(
                403,
                'forbidden',
                'You may not change themes. Where a site has workspaces, they all use the same themes, so it takes '
                    . 'somebody who may open every workspace.',
            );
        }
        try {
            return $do($user);
        } catch (\Throwable $e) {
            return $this->refusals->answer($e);
        }
    }

    /** @param 'install'|'duplicate' $action */
    private function confirm(string $action, string $token, string $user, bool $live): Response
    {
        try {
            $theme = $this->changes->$action($token, $user, $live);
        } catch (ThemeChangeRefused $e) {
            // Sent again, because the answer to the first one never came.
            $theme = $this->confirmations->made($token, $user, $action) ?? throw $e;
        }
        return Response::success([
            'theme' => $theme->name,
            'themes' => $this->gallery->names(),
        ], $action === 'install' ? 'Theme installed.' : 'Theme created.');
    }

    private function letGo(string $upload, string $user): void
    {
        try {
            $this->uploads->discard($upload, $user);
        } catch (\RuntimeException $e) {
            // It is no upload any more, and the rest goes when its hour is over.
            $this->logger?->warning("[Thallo] Some of a theme upload stays: {$e->getMessage()}");
        }
    }

    /**
     * @param \Closure(ResolvedTheme, string, string, array{leftOut: list<string>, problems: list<ThemeProblem>}):
     *        HttpResponse $answer gets the zip and its folder, and removes the folder
     */
    private function zipped(Request $request, string $name, \Closure $answer): HttpResponse
    {
        try {
            $theme = $this->themes->resolve($name);
        } catch (ThemeConfigError) {
            $theme = null;
        }
        if ($theme === null) {
            return Response::error('There is no such theme, or it cannot be read.', 404);
        }
        $withOverrides = in_array($request->query->all()['overrides'] ?? null, ['1', 'true'], true);
        $overrides = $withOverrides ? $this->usage->overrideSources($name, ($this->workspace)()) : [];
        $folder = null;
        try {
            $folder = ThemeZip::newFolder();
            $zip = "{$folder}/theme.zip";
            return $answer($theme, $folder, $zip, $this->writer->write($theme, $overrides, $zip));
        } catch (\Throwable $e) {
            $folder === null ?: ThemeZip::remove($folder);
            if ($e::class !== \RuntimeException::class) {
                throw $e;
            }
            $this->logger?->error("[Thallo] The theme {$name} could not be zipped: {$e->getMessage()}");
            return Response::error(
                'The server could not make the zip: its temporary folder may be full, or the theme was just removed. '
                    . 'Try again. If it happens again, the server\'s log says more.',
                500,
            );
        }
    }

    /** @return array<string,mixed> */
    private static function body(Request $request): array
    {
        $body = json_decode((string) $request->getContent(), true);
        return is_array($body) ? $body : [];
    }

    /** @param array<string,mixed> $body @return string empty where there is none, which no theme is called */
    private static function text(array $body, string $key): string
    {
        return is_string($body[$key] ?? null) ? $body[$key] : '';
    }

    /** @param array<string,mixed> $body */
    private static function token(array $body): string
    {
        return is_string($body['review'] ?? null) && $body['review'] !== ''
            ? $body['review']
            : throw new \InvalidArgumentException('Send `review`, the token of the review that is confirmed.');
    }

    /** Whose uploads and reviews these are; null for a request with no user of its own. */
    private static function userUuid(Request $request): ?string
    {
        $identity = $request->attributes->get('auth.user');
        $user = $request->attributes->get('user');
        $uuid = match (true) {
            $identity instanceof UserIdentity => $identity->id(),
            is_array($user) => $user['uuid'] ?? null,
            default => null,
        };
        return is_string($uuid) && $uuid !== '' && $uuid !== ThemeChanges::TERMINAL ? $uuid : null;
    }
}
