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
use Thallo\Contracts\ThemeBlocks\ContentExport;
use Thallo\Contracts\ThemeBlocks\ExportedContent;
use Thallo\Contracts\ThemeBlocks\ExportSelection;
use Thallo\Contracts\ThemeBlocks\NothingToExport;
use Thallo\Contracts\Themes\ThemeChangeAuthority;
use Thallo\Render\Http\ThemeDeleteBody;
use Thallo\Render\Http\ThemeDuplicateBody;
use Thallo\Render\Http\ThemeDuplicateReviewBody;
use Thallo\Render\Http\ThemeExportBody;
use Thallo\Render\Http\ThemeExportReviewBody;
use Thallo\Render\Http\ThemeInstallBody;
use Thallo\Render\Http\ThemeRefusals;
use Thallo\Render\Http\ThemeReplaceBody;
use Thallo\Render\Http\ThemeReplaceReviewBody;
use Thallo\Render\Http\ThemeRestoreBody;
use Thallo\Render\Http\ThemeReviewBody;
use Thallo\Render\Http\ThemeUploadRequest;
use Thallo\Render\Http\ThemeZip;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Archive\ExportReviewToken;
use Thallo\Render\Themes\Archive\ThemeArchiveWriter;
use Thallo\Render\Themes\Archive\ThemePartsRefused;
use Thallo\Render\Themes\Archive\ThemePartsWriter;
use Thallo\Render\Themes\BlockTemplates;
use Thallo\Render\Themes\Check\ThemeProblem;
use Thallo\Render\Themes\Store\ResolvedTheme;
use Thallo\Render\Themes\Store\ThemeManifest;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeChangeRefused;
use Thallo\Render\Themes\ThemeChanges;
use Thallo\Render\Themes\ThemeConfirmations;
use Thallo\Render\Themes\ThemeGallery;
use Thallo\Render\Themes\ThemeReviews;
use Thallo\Render\Themes\ThemeUploads;
use Thallo\Render\Themes\ThemeUsage;

/**
 * Uploading, reviewing, installing, duplicating, replacing, putting back, deleting and downloading a theme.
 * Every route asks for templates.manage; what changes the themes is also asked of {@see ThemeChangeAuthority},
 * before anything of the request is looked at, since every workspace uses the same files. A confirmation is a
 * review's token and the boxes that were ticked: what is made is what that review showed.
 */
final class ThemesAdminController
{
    /** The most rows of one list about a download. */
    private const MOST_ROWS = 500;

    private const REVIEW = '`{review}`. Its `disappears` is the content that visitors would lose, as the content-loss '
        . 'routes answer it, and not always complete yet; null where they lose none. Its '
        . '`keeps_current` is true where the version served now is kept and can be restored afterwards, false where '
        . 'it is gone from the server, and null where nothing is replaced or restored.';

    private const ASK_AGAIN = 'Something changed since the review: `error.details.review` is a new one, or null '
        . 'where it has to start again. With the reason `busy` another theme change is running, or content is being '
        . 'published. With `would_hide`, `error.details.code` is `CONTENT_WOULD_DISAPPEAR`, and `error.details.loss` '
        . 'is what visitors would lose, as the content-loss routes answer it: go on with its `search` until it is '
        . 'complete, then confirm `error.details.review` with it as `hide_blocks`. ' . self::SERVER_FIRST;

    private const SERVER_FIRST = 'With the reason `update` or `memory` the server has to be put right first, and the '
        . 'message says how: the migrations of an update have not run, or PHP has too little memory for the list.';

    /**
     * @param \Closure(): string $workspace the uuid of the one that asks; '' on a single site
     * @param ?\Closure(): string $key what the site signs with; a review of what goes into a zip needs it
     */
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
        private readonly ?ContentExport $export = null,
        private readonly ?BlockTemplates $templates = null,
        private readonly ?\Closure $key = null,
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
    #[ApiResponse(409, description: self::SERVER_FIRST)]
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
            return Response::created([
                'upload' => $upload,
                'review' => $this->refusals->shown($review, $request),
            ], 'Theme uploaded.');
        });
    }

    #[ApiOperation(
        summary: 'Review installing an upload under a name',
        description: 'A new review each time, with a token of its own.',
        tags: ['Thallo Templates'],
    )]
    #[ApiRequestBody(schema: ThemeReviewBody::class)]
    #[ApiResponse(200, description: self::REVIEW)]
    #[ApiResponse(403, description: 'Not allowed to change themes.')]
    #[ApiResponse(404, description: 'The upload is no longer there, or is another user\'s.')]
    #[ApiResponse(409, description: self::SERVER_FIRST)]
    #[ApiResponse(422, description: 'No theme may have this name.')]
    public function review(Request $request, string $id): Response
    {
        return $this->change($request, function (string $user) use ($request, $id): Response {
            if ($this->uploads->dir($id, $user) === null) {
                return ThemeRefusals::say(404, 'gone', 'The upload is no longer there. Upload the theme again.');
            }
            ThemeChanges::takeTime();
            $review = $this->reviews->install($id, $user, self::text(self::body($request), 'name'));
            return Response::success(['review' => $this->refusals->shown($review, $request)]);
        });
    }

    #[ApiOperation(
        summary: 'Install the reviewed upload',
        description: 'Takes the review\'s token and the two boxes. The same confirmation sent again, because its '
            . 'answer was lost, gets the same answer while the theme is there as it was installed.',
        tags: ['Thallo Templates'],
    )]
    #[ApiRequestBody(schema: ThemeInstallBody::class)]
    #[ApiResponse(200, description: '`{theme, themes, notice}`: its name, every theme that can be chosen, and '
        . 'what to look at where content may have been published in that very moment; otherwise null.')]
    #[ApiResponse(403, description: 'Not allowed to change themes.')]
    #[ApiResponse(409, description: self::ASK_AGAIN)]
    #[ApiResponse(422, description: 'Refused, and nothing was changed; `error.details.reason` says why.')]
    #[ApiResponse(503, description: 'The database could not keep other theme changes out. Nothing was changed.')]
    public function install(Request $request): Response
    {
        return $this->change($request, function (string $user) use ($request): Response {
            $body = self::body($request);
            $token = self::token($body);
            return self::refusedWithoutTrust($body)
                ?? $this->confirm('install', $token, $user, $body);
        });
    }

    #[ApiOperation(
        summary: 'Review copying a theme to a new name',
        tags: ['Thallo Templates'],
    )]
    #[ApiRequestBody(schema: ThemeDuplicateReviewBody::class)]
    #[ApiResponse(200, description: self::REVIEW)]
    #[ApiResponse(403, description: 'Not allowed to change themes.')]
    #[ApiResponse(409, description: self::SERVER_FIRST)]
    #[ApiResponse(422, description: 'No such theme, or no theme may have this name.')]
    public function reviewDuplicate(Request $request): Response
    {
        return $this->change($request, function (string $user) use ($request): Response {
            $body = self::body($request);
            ThemeChanges::takeTime();
            $review = $this->reviews->duplicate(self::text($body, 'from'), $user, self::text($body, 'name'));
            return Response::success(['review' => $this->refusals->shown($review, $request)]);
        });
    }

    #[ApiOperation(
        summary: 'Make the reviewed copy of a theme',
        description: 'Takes the token of a review from `POST /v1/admin/render/themes/duplicate/review`, not a '
            . 'name and a source.',
        tags: ['Thallo Templates'],
    )]
    #[ApiRequestBody(schema: ThemeDuplicateBody::class)]
    #[ApiResponse(200, description: '`{theme, themes, notice}`: its name, every theme that can be chosen, and '
        . 'what to look at where content may have been published in that very moment; otherwise null.')]
    #[ApiResponse(403, description: 'Not allowed to change themes.')]
    #[ApiResponse(409, description: self::ASK_AGAIN)]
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
            return $this->confirm('duplicate', self::token($body), $user, $body);
        });
    }

    #[ApiOperation(
        summary: 'Review putting an upload in the place of a theme',
        description: 'The upload is one of `POST /v1/admin/render/themes/uploads`. `review.goes_live_on` has the '
            . 'workspaces whose visitors get it at once.',
        tags: ['Thallo Templates'],
    )]
    #[ApiRequestBody(schema: ThemeReplaceReviewBody::class)]
    #[ApiResponse(200, description: self::REVIEW)]
    #[ApiResponse(403, description: 'Not allowed to change themes.')]
    #[ApiResponse(404, description: 'The upload is no longer there, or is another user\'s.')]
    #[ApiResponse(409, description: self::SERVER_FIRST)]
    #[ApiResponse(422, description: 'No such theme, or one that cannot be replaced.')]
    public function reviewReplace(Request $request, string $name): Response
    {
        return $this->change($request, function (string $user) use ($request, $name): Response {
            $upload = self::text(self::body($request), 'upload');
            if ($upload === '') {
                throw new \InvalidArgumentException('Send `upload`, the id of the upload to put in its place.');
            }
            if ($this->uploads->dir($upload, $user) === null) {
                return ThemeRefusals::say(404, 'gone', 'The upload is no longer there. Upload the theme again.');
            }
            ThemeChanges::takeTime();
            $review = $this->reviews->replace($upload, $user, $name);
            return Response::success(['review' => $this->refusals->shown($review, $request)]);
        });
    }

    #[ApiOperation(
        summary: 'Put the reviewed upload in the place of the theme',
        description: 'Takes the review\'s token and the two boxes; `live` is needed where visitors see it at once. '
            . 'The version served until now can be gone back to. The same confirmation sent again, because its '
            . 'answer was lost, gets the same answer while the theme is as it was made.',
        tags: ['Thallo Templates'],
    )]
    #[ApiRequestBody(schema: ThemeReplaceBody::class)]
    #[ApiResponse(200, description: '`{theme, themes, notice}`: its name, every theme that can be chosen, and '
        . 'what to look at where content may have been published in that very moment; otherwise null.')]
    #[ApiResponse(403, description: 'Not allowed to change themes.')]
    #[ApiResponse(409, description: self::ASK_AGAIN)]
    #[ApiResponse(422, description: 'Refused, and nothing was changed; `error.details.reason` says why. `invalid`: '
        . 'the review is of another theme, or of something else, and can still be used for that.')]
    #[ApiResponse(503, description: 'The database could not keep other theme changes out. Nothing was changed.')]
    public function replace(Request $request, string $name): Response
    {
        return $this->change($request, function (string $user) use ($request, $name): Response {
            $body = self::body($request);
            $token = $this->tokenFor('replace', $name, $body, $user);
            return self::refusedWithoutTrust($body)
                ?? $this->confirm('replace', $token, $user, $body, $name);
        });
    }

    #[ApiOperation(summary: 'Review going back to the previous version of a theme', tags: ['Thallo Templates'])]
    #[ApiResponse(200, description: self::REVIEW)]
    #[ApiResponse(403, description: 'Not allowed to change themes.')]
    #[ApiResponse(409, description: self::SERVER_FIRST)]
    #[ApiResponse(422, description: 'No such theme, or it has no previous version.')]
    public function reviewRestore(Request $request, string $name): Response
    {
        return $this->change($request, function (string $user) use ($request, $name): Response {
            ThemeChanges::takeTime();
            $review = $this->reviews->restore($name, $user);
            return Response::success(['review' => $this->refusals->shown($review, $request)]);
        });
    }

    #[ApiOperation(
        summary: 'Go back to the previous version of a theme',
        description: 'The version served until now is then the previous one, so doing it again undoes it. A '
            . 'confirmation sent twice goes back once.',
        tags: ['Thallo Templates'],
    )]
    #[ApiRequestBody(schema: ThemeRestoreBody::class)]
    #[ApiResponse(200, description: '`{theme, themes, notice}`: its name, every theme that can be chosen, and '
        . 'what to look at where content may have been published in that very moment; otherwise null.')]
    #[ApiResponse(403, description: 'Not allowed to change themes.')]
    #[ApiResponse(409, description: self::ASK_AGAIN)]
    #[ApiResponse(422, description: 'Refused, and nothing was changed; `error.details.reason` says why. `invalid`: '
        . 'the review is of another theme, or of something else, and can still be used for that.')]
    #[ApiResponse(503, description: 'The database could not keep other theme changes out. Nothing was changed.')]
    public function restore(Request $request, string $name): Response
    {
        return $this->change($request, function (string $user) use ($request, $name): Response {
            $body = self::body($request);
            $token = $this->tokenFor('restore', $name, $body, $user);
            return $this->confirm('restore', $token, $user, $body, $name);
        });
    }

    #[ApiOperation(
        summary: 'Review deleting a theme',
        description: '`review.in_use` says what keeps it from being deleted, and `review.notices` what goes with it.',
        tags: ['Thallo Templates'],
    )]
    #[ApiResponse(200, description: '`{review}`.')]
    #[ApiResponse(403, description: 'Not allowed to change themes.')]
    #[ApiResponse(422, description: 'No such theme, or one that cannot be deleted.')]
    public function reviewDelete(Request $request, string $name): Response
    {
        return $this->change($request, function (string $user) use ($request, $name): Response {
            ThemeChanges::takeTime();
            $review = $this->reviews->delete($name, $user);
            return Response::success(['review' => $this->refusals->shown($review, $request)]);
        });
    }

    #[ApiOperation(
        summary: 'Delete a theme for good',
        description: 'The body is `{review}`, the review\'s token. The theme goes with every version of it and its '
            . 'hand-copied folder. Its changes in the Theme editor are switched off, and their history stays.',
        tags: ['Thallo Templates'],
    )]
    #[ApiRequestBody(schema: ThemeDeleteBody::class)]
    #[ApiResponse(200, description: '`{theme, themes, left_behind}`: its name, every theme that can be chosen, and '
        . 'where some of its files are on the server still, a sentence that says why; otherwise null.')]
    #[ApiResponse(403, description: 'Not allowed to change themes.')]
    #[ApiResponse(409, description: 'Something changed since the review: `error.details.review` is a new one, or '
        . 'null where it has to start again. With the reason `busy` another theme change is running.')]
    #[ApiResponse(422, description: 'Refused, and nothing was changed; `error.details.reason` says why. `invalid`: '
        . 'the review is of another theme, or of something else, and can still be used for that.')]
    #[ApiResponse(503, description: 'The database could not keep other theme changes out. Nothing was changed.')]
    public function delete(Request $request, string $name): Response
    {
        return $this->change($request, function (string $user) use ($request, $name): Response {
            $token = $this->tokenFor('delete', $name, self::body($request), $user);
            try {
                $leftBehind = $this->changes->delete($token, $user);
            } catch (ThemeChangeRefused $e) {
                // Sent again, because the answer to the first one never came.
                $deleted = $this->confirmations->deleted($token, $user) ?? throw $e;
                self::refuseAnother('delete', $name, $deleted['name']);
                $leftBehind = $deleted['left_behind'];
            }
            return Response::success([
                'theme' => $name,
                'themes' => $this->gallery->names(),
                'left_behind' => $leftBehind,
            ], 'Theme deleted.');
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

    #[ApiOperation(
        summary: 'The pages and blocks of this workspace that may go into the zip of the theme in effect',
        tags: ['Thallo Templates'],
    )]
    #[ApiResponse(200, description: '`{in_effect, may_choose, pages, blocks, more}`. `may_choose` is false without '
        . '`content.view` and for a theme that is not in effect: there is nothing to choose. `pages`: '
        . '`{uuid, title, locale, draft}`, one for each language, '
        . 'built from blocks, as published or, where it never was in that language, its draft. `blocks`: '
        . '`{slug, label}`, the '
        . 'site\'s own that the theme has a template for. Both empty without `content.view`, and for a theme that is '
        . 'not in effect. `more`: how many pages are not in the list.')]
    #[ApiResponse(404, description: 'No such theme.')]
    public function exportContent(Request $request, string $name): Response
    {
        if ($this->resolved($name) === null) {
            return Response::error('There is no such theme, or it cannot be read.', 404);
        }
        $inEffect = $this->isInEffect($name);
        $choices = $inEffect && $this->export !== null ? $this->export->choices($request, $name) : null;
        $drawn = $choices === null ? [] : $this->drawn($name, array_column($choices->blocks, 'slug'));
        return Response::success([
            'in_effect' => $inEffect,
            'may_choose' => $choices?->mayChoose ?? false,
            'pages' => $choices?->pages ?? [],
            'blocks' => array_values(array_filter(
                $choices?->blocks ?? [],
                static fn (array $block): bool => in_array($block['slug'], $drawn, true),
            )),
            'more' => $choices?->more ?? 0,
        ]);
    }

    #[ApiOperation(
        summary: 'Review the pages and blocks chosen for the zip of the theme in effect',
        description: 'Reads everything chosen, as `content.view` allows it in this workspace, from one snapshot of '
            . 'the database, and makes every file of the zip. Nothing is written to the theme on the server. The '
            . 'token is for what was chosen and for the sha256 of everything read and made for it, for an hour.',
        tags: ['Thallo Templates'],
    )]
    #[ApiRequestBody(schema: ThemeExportReviewBody::class)]
    #[ApiResponse(200, description: '`{review: {token, pages, blocks, notes, pictures, size, left_out, problems, '
        . 'more}}`. `blocks`: `{slug, label, chosen, used_by}`, those chosen and those a page or another block uses, '
        . 'which go with it. `notes`: `{file, place, kind, what, becomes}`, what became of each thing of this site '
        . 'that a file depended on, and first, with kind `replaces`, each block file of the theme\'s own that one '
        . 'made here takes the place of. `pictures`: `{uuid, path, size, files}`. `size`: `{zip, limit}` in bytes, the '
        . 'largest zip another site like this one takes. `left_out` and `problems` as the download\'s check has '
        . 'them.')]
    #[ApiResponse(404, description: 'No such theme, or something chosen is not there or may not be read.')]
    #[ApiResponse(422, description: 'What was sent is not a choice, the theme is not in effect, a block has no '
        . 'template in it, a page is named like one of the theme\'s own starter pages, or a file made for the zip '
        . 'still holds an id of this site: `error.details.list` names each place.')]
    public function reviewExport(Request $request, string $name): Response
    {
        $user = self::userUuid($request);
        if ($user === null || $this->resolved($name) === null) {
            return Response::error('There is no such theme, or it cannot be read.', 404);
        }
        $body = self::body($request);
        $withOverrides = ($body['overrides'] ?? null) === true;
        try {
            $selection = ExportSelection::fromArray(
                $body['pages'] ?? null,
                $body['blocks'] ?? null,
                $body['without_pictures'] ?? null,
            );
        } catch (\InvalidArgumentException $e) {
            return Response::error($e->getMessage(), 422);
        }
        $key = $this->signingKey();
        if ($key === null) {
            return $this->withoutKey();
        }
        $made = $this->made($request, $name, $selection, $withOverrides);
        if ($made instanceof HttpResponse) {
            return $made;
        }
        ['folder' => $folder, 'zip' => $zip, 'read' => $read, 'sources' => $sources, 'said' => $said] = $made;
        $replaced = $made['replaced'];
        $bytes = (int) @filesize($zip);
        ThemeZip::remove($folder);
        $token = new ExportReviewToken(
            $user,
            ($this->workspace)(),
            $name,
            $withOverrides,
            $selection,
            $sources,
            time() + ExportReviewToken::LIFETIME,
        );
        $chosen = array_flip($selection->blocks);
        $pictures = [];
        foreach ($read?->pictures ?? [] as $path => $picture) {
            $pictures[] = ['uuid' => $picture['uuid'], 'path' => $path, 'size' => $picture['size'],
                'files' => $picture['files']];
        }
        // First, so that they are never among the notes not shown.
        $notes = [...array_map(static fn (string $path): array => ['file' => $path, 'place' => '',
            'kind' => 'replaces', 'what' => "The theme has a {$path} of its own.",
            'becomes' => 'This one takes its place in the zip.'], $replaced), ...$read?->notes ?? []];
        $problems = array_slice($said['problems'], 0, self::MOST_ROWS);
        return Response::success(['review' => [
            'token' => $token->mint($key),
            'pages' => array_map(
                static fn (array $page): array => array_intersect_key(
                    $page,
                    array_flip(['uuid', 'locale', 'name', 'label', 'title', 'draft']),
                ),
                $read?->pages ?? [],
            ),
            'blocks' => array_map(static fn (array $block): array => [
                'slug' => $block['slug'],
                'label' => $block['label'],
                'chosen' => isset($chosen[$block['slug']]),
                'used_by' => $read->usedBy[$block['slug']] ?? [],
            ], array_values($read?->blocks ?? [])),
            'notes' => array_slice($notes, 0, self::MOST_ROWS),
            'pictures' => $pictures,
            'size' => ['zip' => $bytes, 'limit' => $this->writer->largestZip()],
            'left_out' => array_slice($said['leftOut'], 0, self::MOST_ROWS),
            'problems' => array_map(static fn (ThemeProblem $p): array => $p->toArray(), $problems),
            'more' => [
                'notes' => max(0, count($notes) - self::MOST_ROWS),
                'left_out' => max(0, count($said['leftOut']) - self::MOST_ROWS),
                'problems' => max(0, count($said['problems']) - self::MOST_ROWS),
            ],
        ]]);
    }

    #[ApiOperation(
        summary: 'Download the theme in effect with the pages and blocks that were reviewed',
        description: 'Everything is read and asked again, from one snapshot of the database, and every file is made '
            . 'again and compared with the review before a byte is sent: a right taken away since the review, or '
            . 'anything changed since it, gets no zip.',
        tags: ['Thallo Templates'],
    )]
    #[ApiRequestBody(schema: ThemeExportBody::class)]
    #[ApiResponse(200, description: 'The zip.', contentType: 'application/zip', body: 'binary')]
    #[ApiResponse(404, description: 'No such theme, no such review, or something chosen is not there or may not '
        . 'be read any more.')]
    #[ApiResponse(409, description: '`EXPORT_CHANGED`: something changed since the review. `error.details.list` '
        . 'names what: `page {uuid} {locale}`, `draft {uuid} {locale}`, `block {slug}`, `picture {uuid}`, '
        . '`template {path}`, `theme`, or a file of the zip by its path where only what it was made into changed. '
        . 'Review again.')]
    #[ApiResponse(422, description: 'A file made for the zip holds an id of this site: `error.details.list` names '
        . 'each place.')]
    public function export(Request $request, string $name): HttpResponse
    {
        $body = self::body($request);
        $user = self::userUuid($request);
        $key = $this->signingKey();
        if ($key === null) {
            return $this->withoutKey();
        }
        $review = $user === null || $this->resolved($name) === null || !is_string($body['review'] ?? null)
            ? null
            : ExportReviewToken::find(
                $body['review'],
                $key,
                $user,
                ($this->workspace)(),
                $name,
                time(),
            );
        if ($review === null) {
            return Response::error(
                'There is no such review: it is over an hour old, or another\'s. Review again.',
                404,
            );
        }
        if ($review->selection->isEmpty()) {
            $request->query->set('overrides', $review->withOverrides ? '1' : '0');
            return $this->download($request, $name);
        }
        $made = $this->made($request, $name, $review->selection, $review->withOverrides, $review->sources);
        if ($made instanceof HttpResponse) {
            return $made;
        }
        $changed = self::changed($made['sources'], $review->sources);
        if ($changed !== []) {
            ThemeZip::remove($made['folder']);
            return self::changedSinceReview($changed);
        }
        return new ThemeZip($made['folder'], $made['zip'], $this->writer->fileName($made['theme']));
    }

    /**
     * The zip of the theme with what was chosen, made as the review and the zip make it alike.
     *
     * @param ?array<string,string> $reviewed the review's sources, for the zip; null for the review itself
     * @return HttpResponse|array{folder: string, zip: string, theme: ResolvedTheme, read: ?ExportedContent,
     *         sources: array<string,string>, said: array{leftOut: list<string>, problems: list<ThemeProblem>},
     *         replaced: list<string>}
     *         the answer where there is no zip; else the zip, in a folder of its own that the caller removes
     */
    private function made(
        Request $request,
        string $name,
        ExportSelection $selection,
        bool $withOverrides,
        ?array $reviewed = null,
    ): HttpResponse|array {
        $folder = null;
        try {
            $read = $this->exported($request, $name, $selection);
            $read === null || $read->held === [] ?: throw ThemePartsRefused::holdsIds($read->held);
            $theme = $this->resolved($name) ?? throw new NothingToExport();
            $edits = $this->usage->overrideSources($name, ($this->workspace)());
            $overrides = $withOverrides ? $edits : [];
            $sources = $read?->sources ?? [];
            $templates = [];
            // Where the site draws no edits, the theme's file is what it draws.
            $drawnEdits = $this->templates?->drawnEdits($edits) ?? $edits;
            foreach (array_keys($read?->blocks ?? []) as $slug) {
                // The template the site really uses goes with its block, edits included.
                $path = "blocks/{$slug}.twig";
                $source = $drawnEdits[$path] ?? @file_get_contents("{$theme->dir}/templates/{$path}");
                if (isset($drawnEdits[$path])) {
                    $overrides[$path] = $drawnEdits[$path];
                }
                $sources["template {$path}"] = hash('sha256', is_string($source) ? $source : '');
                $templates[] = "templates/{$path}";
            }
            $parts = $read === null ? null : new ThemePartsWriter(
                $read->files,
                $read->pictures,
                fn (string $file): array => ($this->export ?? throw new \LogicException('No export.'))->idsIn($file),
                $templates,
            );
            $folder = ThemeZip::newFolder();
            $zip = "{$folder}/theme.zip";
            $said = $this->writer->write($theme, $overrides, $zip, $parts);
            $made = array_flip([...array_keys($read?->files ?? []), ...array_keys($read?->pictures ?? [])]);
            $digests = $parts?->digests() ?? [];
            $sources['theme'] = hash('sha256', (string) json_encode(array_diff_key($digests, $made)));
            foreach (array_intersect_key($digests, $made) as $path => $sha) {
                $sources["file {$path}"] = $sha;
            }
            ksort($sources, SORT_STRING);
            return ['folder' => $folder, 'zip' => $zip, 'theme' => $theme, 'read' => $read, 'sources' => $sources,
                'said' => $said, 'replaced' => $parts?->replaced() ?? []];
        } catch (\Throwable $e) {
            $folder === null ?: ThemeZip::remove($folder);
            return match (true) {
                $e instanceof NothingToExport => Response::error($e->getMessage(), 404),
                // Read again for the zip, a choice that was fine is not any more: it changed.
                $e instanceof \InvalidArgumentException => $reviewed === null
                    ? Response::error($e->getMessage(), 422)
                    : ThemeRefusals::say(409, 'changed', $e->getMessage(), more: ['code' => 'EXPORT_CHANGED']),
                $e instanceof ThemePartsRefused && $e->isChange => self::changedSinceReview($e->list),
                $e instanceof ThemePartsRefused => ThemeRefusals::say(422, 'holds_ids', $e->getMessage(), $e->list),
                $e::class === \RuntimeException::class => $this->notZipped($name, $e),
                default => throw $e,
            };
        }
    }

    /**
     * What changed: what was read from, and only where nothing of that changed, the files made of it.
     *
     * @param array<string,string> $now
     * @param array<string,string> $before
     * @return list<string>
     */
    private static function changed(array $now, array $before): array
    {
        $changed = array_keys(array_diff_assoc($now, $before) + array_diff_assoc($before, $now));
        sort($changed, SORT_STRING);
        $read = array_values(array_filter($changed, static fn (string $key): bool => !str_starts_with($key, 'file ')));
        return $read !== [] ? $read : array_map(static fn (string $key): string => substr($key, 5), $changed);
    }

    /** @param list<string> $changed */
    private static function changedSinceReview(array $changed): Response
    {
        return ThemeRefusals::say(
            409,
            'changed',
            'Something changed since the review. Nothing was downloaded. Review again.',
            $changed,
            more: ['code' => 'EXPORT_CHANGED'],
        );
    }

    private function notZipped(string $name, \RuntimeException $e): Response
    {
        $this->logger?->error("[Thallo] The theme {$name} could not be zipped: {$e->getMessage()}");
        return Response::error(
            'The server could not make the zip: its temporary folder may be full, or the theme was just removed. '
                . 'Try again. If it happens again, the server\'s log says more.',
            500,
        );
    }

    /**
     * What was chosen, read as this request may read it; null for nothing chosen, which is the theme alone.
     *
     * @throws NothingToExport
     * @throws \InvalidArgumentException where it cannot be put into this theme's zip
     */
    private function exported(Request $request, string $name, ExportSelection $selection): ?ExportedContent
    {
        if ($selection->isEmpty()) {
            return null;
        }
        if (!$this->isInEffect($name)) {
            throw new \InvalidArgumentException(
                'Pages and blocks go only into the zip of the theme the site uses now. Choose nothing, or download '
                    . 'that theme.',
            );
        }
        foreach ($selection->pages as $file) {
            // As the theme's own pages are read: pages/{name}.json.
            ThemeRecord::isName($file['name']) && strlen($file['name']) <= TemplateRepository::LONGEST_THEME
                ?: throw new \InvalidArgumentException(
                    "\"{$file['name']}\" cannot be the name of a page. Use small letters without accents, numbers, "
                        . 'hyphens and underscores, starting with a letter or number, and not "default".',
                );
            // The theme's own starter page is never taken out of its zip for another.
            $theme = $this->resolved($name);
            if ($theme !== null && is_file("{$theme->dir}/pages/{$file['name']}.json")) {
                throw new \InvalidArgumentException(
                    "The theme has a starter page of its own called \"{$file['name']}\". Give this page another name.",
                );
            }
        }
        $export = $this->export ?? throw new NothingToExport();
        $read = $export->read($request, $name, $selection);
        $undrawn = array_diff(array_keys($read->blocks), $this->drawn($name, array_keys($read->blocks)));
        if ($undrawn !== []) {
            $named = array_map(static fn (string $slug): string => $slug . (isset($read->usedBy[$slug])
                ? ' (used by ' . implode(', ', $read->usedBy[$slug]) . ')' : ''), array_values($undrawn));
            throw new \InvalidArgumentException(
                'The theme has no template for ' . implode(', ', $named)
                    . '. A block goes into its zip only with one.',
            );
        }
        return $read;
    }

    /**
     * Those of the blocks that the theme has a template for: in its own folder, or as this workspace edited it.
     *
     * @param list<string> $slugs
     * @return list<string>
     */
    private function drawn(string $name, array $slugs): array
    {
        $theme = $this->resolved($name);
        if ($theme === null || $slugs === [] || $this->templates === null) {
            return [];
        }
        $edits = $this->usage->overrideSources($name, ($this->workspace)());
        return $this->templates->ownOf($theme->dir, $edits, $slugs);
    }

    private function isInEffect(string $name): bool
    {
        $inEffect = $this->usage->inEffect($this->usage->choiceOf(($this->workspace)()));
        return strtolower($inEffect) === strtolower($name);
    }

    private function resolved(string $name): ?ResolvedTheme
    {
        try {
            return $this->themes->resolve($name);
        } catch (ThemeConfigError) {
            return null;
        }
    }

    /** What the site signs with; null where it has nothing to sign with. */
    private function signingKey(): ?string
    {
        $key = $this->key === null ? '' : ($this->key)();
        return $key !== '' ? $key : null;
    }

    private function withoutKey(): Response
    {
        $this->logger?->error('[Thallo] A review of a theme\'s download cannot be signed: APP_KEY is not set.');
        return ThemeRefusals::say(
            500,
            'server',
            'The server has no APP_KEY, so it cannot sign the review. Set one, then try again.',
        );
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
            return $this->refusals->answer($e, $request);
        }
    }

    /** @param array<string,mixed> $body */
    private static function refusedWithoutTrust(array $body): ?Response
    {
        return ($body['trust'] ?? null) === true ? null : ThemeRefusals::say(
            422,
            'trust',
            'A theme can run code in your visitors\' browsers. Say that you trust where this theme came from.',
        );
    }

    /**
     * The token of a review for what the address says. One for anything else is left as it is, so that it can
     * still be confirmed there.
     *
     * @param 'replace'|'restore'|'delete' $action
     * @param array<string,mixed> $body
     */
    private function tokenFor(string $action, string $name, array $body, string $user): string
    {
        $token = self::token($body);
        $review = $this->reviews->find($token, $user);
        $review === null ?: self::refuseAnother($action, $name, $review->destination, $review->action);
        return $token;
    }

    /**
     * @param string $of the theme that the review is of, in any case of its name
     * @param ?string $for what the review is for; null: for this
     */
    private static function refuseAnother(string $action, string $name, string $of, ?string $for = null): void
    {
        if (strtolower($of) !== strtolower($name) || ($for ?? $action) !== $action) {
            $doing = ['replace' => 'replacing', 'restore' => 'going back with', 'delete' => 'deleting'][$action];
            throw new \InvalidArgumentException(
                "This is not the token of a review of {$doing} \"{$name}\". Nothing was changed. Review that first.",
            );
        }
    }

    /**
     * @param 'install'|'duplicate'|'replace'|'restore' $action
     * @param array<string,mixed> $body with the boxes that were ticked
     * @param ?string $name the theme that it has to be of; null: whichever was reviewed
     */
    private function confirm(string $action, string $token, string $user, array $body, ?string $name = null): Response
    {
        $live = ($body['live'] ?? null) === true;
        $hideBlocks = self::text($body, 'hide_blocks');
        try {
            $theme = $this->changes->$action($token, $user, $live, $hideBlocks === '' ? null : $hideBlocks);
        } catch (ThemeChangeRefused $e) {
            // Sent again, because the answer to the first one never came.
            $theme = $this->confirmations->made($token, $user, $action) ?? throw $e;
            $name === null ?: self::refuseAnother($action, $name, $theme->name);
        }
        $names = $this->gallery->names();
        // As the list has it, which may be with capitals.
        $listed = array_filter($names, static fn (string $one): bool => strtolower($one) === strtolower($theme->name));
        return Response::success([
            'theme' => array_values($listed)[0] ?? $theme->name,
            'themes' => $names,
            'notice' => $theme->notice,
        ], [
            'install' => 'Theme installed.',
            'duplicate' => 'Theme created.',
            'replace' => 'Theme replaced.',
            'restore' => 'The previous version is back.',
        ][$action]);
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
