<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeExport;

use Glueful\Extensions\Aegis\AegisPermissionProvider;
use Glueful\Extensions\Aegis\Repositories\RolePermissionRepository;
use Glueful\Helpers\Utils;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Thallo\Core\Tests\Integration\ThemeBlocksLive\HidingThemes;
use Thallo\Core\Tests\Integration\ThemeChanges\ThemesApi;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Render\Templates\TemplateLimits;
use Thallo\Render\Templates\TemplateRepository;

/**
 * Downloading a theme takes templates.manage; putting the workspace's pages and blocks into it also takes
 * content.view, asked again by the list, the review and the zip, for each of them.
 */
final class ExportPermissionTest extends AppTestCase
{
    use HidingThemes;
    use ThemesApi;

    private string $theme = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->blocksToLose();
        $this->connection()->table('block_types')->where('slug', '=', 'lostcard')->update(['label' => 'Hush card']);
        // It draws Thallo's image block its own way: that is still Thallo's block, never offered.
        $this->theme = $this->copiedByHand('home', self::CARD + ['templates/blocks/image.twig' => 'img']);
        $this->choose($this->theme);
        $this->nextRequest();
    }

    protected function tearDown(): void
    {
        $this->signEveryoneOut();
        $this->removeHidingThemes();
        $this->removeWhatWasSent();
        parent::tearDown();
    }

    public function testThePlainDownloadIsAsItWas(): void
    {
        $this->published('Hush published');
        $blind = $this->signIn('export-themes', ['templates.manage']);
        $reader = $this->signIn('export-reader', ['templates.manage', 'content.view']);
        $plain = $this->send($blind, 'GET', "/themes/{$this->theme}/download");
        self::assertSame(200, $plain->getStatusCode());
        $theirs = $this->send($reader, 'GET', "/themes/{$this->theme}/download");
        self::assertSame($this->bytes($theirs), $this->bytes($plain));
        self::assertContains('templates/blocks/lostcard.twig', $this->files($plain));
        // Nothing chosen is today's zip, for whoever may download it.
        $review = $this->review($blind, []);
        self::assertSame([[], []], [$review['pages'], $review['blocks']]);
        $zip = $this->zipOf($blind, $review['token']);
        self::assertSame(200, $zip->getStatusCode(), (string) $zip->getContent());
        self::assertSame($this->bytes($plain), $this->bytes($zip));
    }

    public function testWhatMayBeChosenIsListed(): void
    {
        $published = $this->published('Hush published');
        $draft = $this->drafted('Hush draft');
        $reader = $this->signIn('export-reader', ['templates.manage', 'content.view']);
        $listed = $this->said(200, $reader, 'GET', "/themes/{$this->theme}/export/content");
        self::assertTrue($listed['in_effect']);
        self::assertTrue($listed['may_choose']);
        self::assertSame([
            ['uuid' => $draft, 'title' => 'Hush draft', 'locale' => 'en', 'draft' => true],
            ['uuid' => $published, 'title' => 'Hush published', 'locale' => 'en', 'draft' => false],
        ], $listed['pages']);
        // Its own blocks that the theme draws: lostnest has no template in it, Thallo's are never offered.
        self::assertSame([['slug' => 'lostcard', 'label' => 'Hush card']], $listed['blocks']);
        self::assertSame(404, $this->reviewing($reader, ['blocks' => ['image']])->getStatusCode());
        // One of its own that the theme has no template for cannot go into its zip.
        $undrawn = $this->reviewing($reader, ['blocks' => ['lostnest']]);
        self::assertSame(422, $undrawn->getStatusCode());
        self::assertStringContainsString('no template for lostnest', (string) $undrawn->getContent());
        // Another theme than the one in effect has nothing to choose from.
        $other = $this->copiedByHand('other', self::CARD);
        $this->nextRequest();
        $elsewhere = $this->said(200, $reader, 'GET', "/themes/{$other}/export/content");
        self::assertSame(
            ['in_effect' => false, 'may_choose' => false, 'pages' => [], 'blocks' => [], 'more' => 0],
            $elsewhere,
        );
        $refused = $this->send($reader, 'POST', "/themes/{$other}/export/review", self::choosing($published));
        self::assertSame(422, $refused->getStatusCode());
    }

    /** @return array<string,array{string,string}> */
    public static function things(): array
    {
        $cases = [];
        foreach (['published page', 'draft', 'picture of a page', 'block as the site has it', 'trashed page'] as $one) {
            foreach (['list', 'review', 'zip'] as $route) {
                $cases["{$one} by the {$route}"] = [$one, $route];
            }
        }
        return $cases;
    }

    #[DataProvider('things')]
    public function testWithoutContentViewEachIsAsIfItWereNotThere(string $thing, string $route): void
    {
        [$chosen, $secrets] = $this->thing($thing);
        $isTrashed = $thing === 'trashed page';
        // A page in the trash is not there even for somebody who may read content.
        $who = $this->signIn('export-who', $isTrashed ? ['templates.manage', 'content.view'] : ['templates.manage']);
        if ($route === 'list') {
            $answer = $this->send($who, 'GET', "/themes/{$this->theme}/export/content");
            self::assertSame(200, $answer->getStatusCode());
            $listed = json_decode((string) $answer->getContent(), true)['data'];
            self::assertSame([], $listed['pages']);
            self::assertSame($isTrashed, $listed['may_choose']);
            self::assertSame($isTrashed ? [['slug' => 'lostcard', 'label' => 'Hush card']] : [], $listed['blocks']);
        } elseif ($route === 'review') {
            $answer = $this->reviewing($who, $chosen);
            self::assertSame(404, $answer->getStatusCode(), (string) $answer->getContent());
        } elseif ($isTrashed) {
            // Reviewed while it could be read; then it goes into the trash.
            [$chosen, $secrets] = $this->thing('published page');
            $review = $this->review($who, $chosen);
            $this->trash($chosen['pages'][0]['uuid']);
            $answer = $this->zipOf($who, $review['token']);
        } else {
            // Reviewed while it could be read; then the right goes.
            $this->rights($who['uuid'], 'content.view', true);
            $review = $this->review($who, $chosen);
            $this->rights($who['uuid'], 'content.view', false);
            $answer = $this->zipOf($who, $review['token']);
        }
        $route === 'list' ?: self::assertSame(404, $answer->getStatusCode(), (string) $answer->getContent());
        $said = stripslashes((string) $answer->getContent());
        foreach ($secrets as $secret) {
            self::assertStringNotContainsString($secret, $said);
        }
    }

    public function testARightTakenAwayAfterTheReviewStopsTheZip(): void
    {
        $page = $this->published('Hush published');
        $who = $this->signIn('export-who', ['templates.manage', 'content.view']);
        $review = $this->review($who, self::choosing($page, ['lostcard']));
        self::assertSame([['uuid' => $page, 'locale' => 'en', 'name' => 'home', 'label' => 'Home',
            'title' => 'Hush published', 'draft' => false]], $review['pages']);
        self::assertSame([['slug' => 'lostcard', 'label' => 'Hush card', 'chosen' => true,
            'used_by' => ['pages/home.json']]], $review['blocks']);
        $zipped = $this->zipOf($who, $review['token']);
        self::assertSame(200, $zipped->getStatusCode(), (string) $zipped->getContent());
        $this->rights($who['uuid'], 'content.view', false);
        $refused = $this->zipOf($who, $review['token']);
        self::assertSame(404, $refused->getStatusCode());
        self::assertStringNotContainsString('Hush', (string) $refused->getContent());
        self::assertStringNotContainsString($page, (string) $refused->getContent());
    }

    public function testAForgedSelectionGetsNothing(): void
    {
        $page = $this->published('Hush published');
        $ada = $this->signIn('export-ada', ['templates.manage', 'content.view']);
        $blind = $this->signIn('export-blind', ['templates.manage']);
        $plain = $this->bytes($this->send($blind, 'GET', "/themes/{$this->theme}/download"));
        // A page that does not exist is said of as one that may not be read.
        $none = $this->reviewing($ada, self::choosing(Utils::generateNanoID(12)));
        $hidden = $this->reviewing($blind, self::choosing($page));
        self::assertSame([404, 404], [$none->getStatusCode(), $hidden->getStatusCode()]);
        $message = static fn (Response $answer): string => json_decode((string) $answer->getContent(), true)['message'];
        self::assertSame($message($none), $message($hidden));
        // Ada's review is hers alone.
        $hers = $this->review($ada, self::choosing($page))['token'];
        self::assertSame(404, $this->zipOf($blind, $hers)->getStatusCode());
        // Their own review, with the page put into it by hand: the signature no longer fits.
        $own = $this->review($blind, [])['token'];
        $forged = self::forged($own, static function (array $data) use ($page): array {
            $data['s']['pages'] = self::choosing($page)['pages'];
            return $data;
        });
        self::assertSame(404, $this->zipOf($blind, $forged)->getStatusCode());
        // A selection sent beside the review is not looked at: the zip is what was reviewed.
        $zip = $this->send($blind, 'POST', "/themes/{$this->theme}/export", ['review' => $own] + self::choosing($page));
        self::assertSame(200, $zip->getStatusCode());
        self::assertSame($plain, $this->bytes($zip));
        // Somebody who may read both pages, sending a review of one with the other put into it, or another's review.
        $second = $this->published('Hush second');
        $reader = $this->signIn('export-reader', ['templates.manage', 'content.view']);
        $forged = self::forged($this->review($reader, self::choosing($page))['token'], static function (
            array $data,
        ) use ($second): array {
            $data['s']['pages'] = self::choosing($second)['pages'];
            $data['h'] = ["page {$second} en" => array_values($data['h'])[0]];
            return $data;
        });
        self::assertSame(404, $this->zipOf($reader, $forged)->getStatusCode());
        self::assertSame(404, $this->zipOf($reader, $hers)->getStatusCode());
        // Nor is a review for another theme.
        $other = $this->copiedByHand('other');
        $this->nextRequest();
        $elsewhere = $this->send($blind, 'POST', "/themes/{$other}/export", ['review' => $own]);
        self::assertSame(404, $elsewhere->getStatusCode());
    }

    public function testWhatChangedSinceTheReviewIsNamedAndGetsNoZip(): void
    {
        $page = $this->drafted('Hush draft');
        $who = $this->signIn('export-who', ['templates.manage', 'content.view']);
        $review = $this->review($who, self::choosing($page, ['lostcard']));
        $this->saveBody($page, [self::card('Again')], 'Hush draft');
        $this->connection()->table('block_types')->where('slug', '=', 'lostcard')->update(['label' => 'Hush card 2']);
        $answer = $this->zipOf($who, $review['token']);
        self::assertSame(409, $answer->getStatusCode());
        $error = json_decode((string) $answer->getContent(), true)['error']['details'];
        self::assertSame('EXPORT_CHANGED', $error['code']);
        self::assertSame(['block lostcard', "draft {$page} en"], $error['list']);
    }

    public function testAPageIsChosenInEachOfItsLanguagesAndNotInOneItLacks(): void
    {
        $page = $this->published('Hush published');
        $this->repo()->createLocaleDraft($page, 'fr', 1, self::USER);
        $this->repo()->saveDraft($page, 'fr', ['title' => 'Chut', 'body' => [self::card()]], 1, 0, self::USER);
        $who = $this->signIn('export-who', ['templates.manage', 'content.view']);
        $listed = $this->said(200, $who, 'GET', "/themes/{$this->theme}/export/content")['pages'];
        self::assertSame([['en', false], ['fr', true]], array_map(
            static fn (array $row): array => [$row['locale'], $row['draft']],
            array_values(array_filter($listed, static fn (array $row): bool => $row['uuid'] === $page)),
        ));
        $both = ['pages' => [
            ['uuid' => $page, 'locale' => 'en', 'name' => 'home', 'label' => 'Home'],
            ['uuid' => $page, 'locale' => 'fr', 'name' => 'accueil', 'label' => 'Accueil'],
        ], 'blocks' => []];
        $review = $this->review($who, $both);
        self::assertSame([['en', 'Hush published', false], ['fr', 'Chut', true]], array_map(
            static fn (array $row): array => [$row['locale'], $row['title'], $row['draft']],
            $review['pages'],
        ));
        self::assertSame(200, $this->zipOf($who, $review['token'])->getStatusCode());
        // In a language it does not have, it is not there; chosen twice in one, or two of one name, it is refused.
        self::assertSame(404, $this->reviewing($who, self::choosing($page, [], 'de'))->getStatusCode());
        $twice = ['pages' => [$both['pages'][0], ['name' => 'other'] + $both['pages'][0]], 'blocks' => []];
        self::assertSame(422, $this->reviewing($who, $twice)->getStatusCode());
        $sameName = ['pages' => [$both['pages'][0], ['name' => 'home'] + $both['pages'][1]], 'blocks' => []];
        self::assertSame(422, $this->reviewing($who, $sameName)->getStatusCode());
        $default = ['pages' => [['name' => 'default'] + $both['pages'][0]], 'blocks' => []];
        self::assertStringContainsString('not \"default\"', (string) $this->reviewing($who, $default)->getContent());
        // What is no id of this site is refused before anything is looked up.
        foreach ([['uuid' => str_repeat('x', 13)], ['locale' => "en\0"]] as $odd) {
            $sent = ['pages' => [$odd + $both['pages'][0]], 'blocks' => []];
            self::assertSame(422, $this->reviewing($who, $sent)->getStatusCode());
        }
        self::assertSame(422, $this->reviewing($who, ['blocks' => ["lost\0card"]])->getStatusCode());
    }

    public function testAnEntryNotBuiltFromBlocksIsNotThere(): void
    {
        $types = $this->container()->get(\Thallo\Core\Content\Repositories\ContentTypeRepository::class);
        $type = $types->create(['slug' => 'plainnote', 'name' => 'Note', 'schema' => [
            ['name' => 'title', 'type' => 'string'],
        ]]);
        $note = $this->repo()->createEntry($type, 'en', 1, self::USER);
        $this->repo()->saveDraft($note, 'en', ['title' => 'Hush note'], 1, $this->lockOf($note), self::USER);
        $who = $this->signIn('export-who', ['templates.manage', 'content.view']);
        $listed = $this->said(200, $who, 'GET', "/themes/{$this->theme}/export/content")['pages'];
        self::assertNotContains($note, array_column($listed, 'uuid'));
        self::assertSame(404, $this->reviewing($who, self::choosing($note))->getStatusCode());
    }

    public function testADraftPublishedSinceTheReviewIsNamedTwice(): void
    {
        $page = $this->drafted('Hush draft');
        $who = $this->signIn('export-who', ['templates.manage', 'content.view']);
        $review = $this->review($who, self::choosing($page));
        $this->publisher()->publish($page, 'en', self::USER);
        $answer = $this->zipOf($who, $review['token']);
        self::assertSame(409, $answer->getStatusCode());
        $error = json_decode((string) $answer->getContent(), true)['error']['details'];
        self::assertSame(["draft {$page} en", "page {$page} en"], $error['list']);
    }

    public function testABlockCountsAsDrawnOnlyByItsOwnTemplateThatTheSiteDraws(): void
    {
        $who = $this->signIn('export-who', ['templates.manage', 'content.view']);
        $offered = fn (): array => array_column(
            $this->said(200, $who, 'GET', "/themes/{$this->theme}/export/content")['blocks'],
            'slug',
        );
        // A part in a folder of its own is no template of the block; nor is an edit the site would not draw.
        $this->edit($this->theme, 'blocks/parts/lostnest.twig', 'part');
        self::assertSame(['lostcard'], $offered());
        $this->edit($this->theme, 'blocks/lostnest.twig', str_repeat('x', TemplateLimits::MAX_BYTES + 1));
        self::assertSame(['lostcard'], $offered());
        self::assertSame(422, $this->reviewing($who, ['blocks' => ['lostnest']])->getStatusCode());
        $this->edit($this->theme, 'blocks/lostnest.twig', '<div>{{ block.data.inner|length }}</div>');
        self::assertSame(['lostcard', 'lostnest'], $offered());
    }

    public function testTheTemplateThatGoesIsTheOneTheSiteDraws(): void
    {
        $who = $this->signIn('export-who', ['templates.manage', 'content.view']);
        $zipped = function () use ($who): string {
            $review = $this->review($who, ['pages' => [], 'blocks' => ['lostcard']]);
            $zip = $this->zipOf($who, $review['token']);
            self::assertSame(200, $zip->getStatusCode(), (string) $zip->getContent());
            return $this->fileIn($zip, 'templates/blocks/lostcard.twig');
        };
        // An edit the policy refuses is not drawn: the site falls through to the theme's file, and so does the zip.
        (new TemplateRepository($this->connection()))->save($this->theme, 'blocks/lostcard.twig', '{% do 1 %}', null);
        self::assertSame('card', $zipped());
        (new TemplateRepository($this->connection()))->save($this->theme, 'blocks/lostcard.twig', 'edited', null);
        self::assertSame('edited', $zipped());
    }

    public function testATemplateReachedThroughALinkIsNoneAZipCanHold(): void
    {
        $who = $this->signIn('export-who', ['templates.manage', 'content.view']);
        $file = "{$this->themesDir()}/{$this->theme}/templates/blocks/lostcard.twig";
        $elsewhere = (string) tempnam(sys_get_temp_dir(), 'card');
        file_put_contents($elsewhere, 'card');
        try {
            unlink($file);
            symlink($elsewhere, $file);
            $this->nextRequest();
            $answer = $this->reviewing($who, ['pages' => [], 'blocks' => ['lostcard']]);
            self::assertSame(422, $answer->getStatusCode());
            self::assertStringContainsString('no template for lostcard', (string) $answer->getContent());
        } finally {
            @unlink($file);
            file_put_contents($file, 'card');
            unlink($elsewhere);
        }
    }

    /**
     * @param array{uuid: string, headers: array<string,string>} $who
     * @param array<string,mixed> $chosen
     */
    private function reviewing(array $who, array $chosen): Response
    {
        return $this->send($who, 'POST', "/themes/{$this->theme}/export/review", $chosen);
    }

    /**
     * @param array{uuid: string, headers: array<string,string>} $who
     * @param array<string,mixed> $chosen
     * @return array<string,mixed>
     */
    private function review(array $who, array $chosen): array
    {
        return self::read(200, $this->reviewing($who, $chosen))['review'];
    }

    /** @param array{uuid: string, headers: array<string,string>} $who */
    private function zipOf(array $who, string $token): Response
    {
        return $this->send($who, 'POST', "/themes/{$this->theme}/export", ['review' => $token]);
    }

    /**
     * The token with its payload changed and its signature kept.
     *
     * @param \Closure(array<string,mixed>): array<string,mixed> $change
     */
    private static function forged(string $token, \Closure $change): string
    {
        [$payload, $signature] = explode('.', $token);
        $data = $change(json_decode((string) base64_decode(strtr($payload, '-_', '+/')), true));
        $json = (string) json_encode($data, JSON_UNESCAPED_SLASHES);
        return rtrim(strtr(base64_encode($json), '+/', '-_'), '=') . ".{$signature}";
    }

    /**
     * @param list<string> $blocks
     * @return array{pages: list<array<string,string>>, blocks: list<string>}
     */
    private static function choosing(string $page, array $blocks = [], string $locale = 'en'): array
    {
        return ['pages' => [['uuid' => $page, 'locale' => $locale, 'name' => 'home', 'label' => 'Home']],
            'blocks' => $blocks];
    }

    /** @return array{0: array<string,mixed>, 1: list<string>} what is chosen, and what may not be said of it */
    private function thing(string $thing): array
    {
        if ($thing === 'block as the site has it') {
            return [['pages' => [], 'blocks' => ['lostcard']], ['lostcard', 'Hush card']];
        }
        if ($thing === 'picture of a page') {
            $blob = Utils::generateNanoID(12);
            $this->connection()->table('blobs')->insert([
                'uuid' => $blob, 'name' => 'hush-picture.png', 'mime_type' => 'image/png', 'size' => 3,
                'url' => 'uploads/hush-picture.png', 'visibility' => 'public', 'status' => 'active',
                'created_by' => self::USER, 'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
            // A draft: publishing would look for the file on the media disk.
            $page = $this->drafted('Hush pictured', [
                ['id' => 'imag00000001', 'type' => 'image', 'data' => ['image' => $blob], 'settings' => []],
            ]);
            return [self::choosing($page), [$page, $blob, 'hush-picture', 'Hush pictured']];
        }
        $page = $thing === 'draft' ? $this->drafted('Hush draft') : $this->published('Hush published');
        $thing !== 'trashed page' ?: $this->trash($page);
        return [self::choosing($page), [$page, $thing === 'draft' ? 'Hush draft' : 'Hush published']];
    }

    /** @param list<array<string,mixed>>|null $body */
    private function published(string $title, ?array $body = null): string
    {
        $page = $this->drafted($title, $body);
        $this->publisher()->publish($page, 'en', self::USER);
        return $page;
    }

    /** @param list<array<string,mixed>>|null $body */
    private function drafted(string $title, ?array $body = null): string
    {
        [$page] = $this->entry();
        $this->saveBody($page, $body ?? [self::card()], $title);
        return $page;
    }

    private function trash(string $page): void
    {
        $this->connection()->table('entries')->where('uuid', '=', $page)->update(['status' => 'deleted']);
    }

    private function rights(string $user, string $permission, bool $isGiven): void
    {
        $pdo = $this->connection()->getPDO();
        $role = $pdo->prepare('SELECT role_uuid FROM user_roles WHERE user_uuid = ?');
        $role->execute([$user]);
        $role = (string) $role->fetchColumn();
        $found = $pdo->prepare('SELECT uuid FROM permissions WHERE slug = ?');
        $found->execute([$permission]);
        $found = (string) $found->fetchColumn();
        if ($isGiven) {
            (new RolePermissionRepository($this->connection()))
                ->assignPermissionToRole($role, $found, []);
        } else {
            $pdo->prepare('DELETE FROM role_permissions WHERE role_uuid = ? AND permission_uuid = ?')
                ->execute([$role, $found]);
        }
        $this->container()->get(AegisPermissionProvider::class)->invalidateAllCache();
    }

    private function bytes(Response $answer): string
    {
        ob_start();
        $answer->sendContent();
        return (string) ob_get_clean();
    }

    private function fileIn(Response $answer, string $name): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($path, $this->bytes($answer));
        $zip = new \ZipArchive();
        $zip->open($path);
        $bytes = $zip->getFromName($name);
        $zip->close();
        unlink($path);
        self::assertIsString($bytes, "{$name} is in the zip");
        return $bytes;
    }

    /** @return list<string> */
    private function files(Response $answer): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($path, $this->bytes($answer));
        $zip = new \ZipArchive();
        $zip->open($path);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = (string) $zip->getNameIndex($i);
        }
        $zip->close();
        unlink($path);
        return $names;
    }
}
