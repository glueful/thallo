<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeExportZip;

use Glueful\Database\Connection;
use Glueful\Storage\StorageManager;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\Response;
use Thallo\Contracts\Authorization\PermissionRequirementAuthority;
use Thallo\Contracts\Style\BlockStyleRegistry;
use Thallo\Contracts\Style\StyleClassProvider;
use Thallo\Contracts\ThemeBlocks\BlockRegistry;
use Thallo\Contracts\ThemeBlocks\ExportSelection;
use Thallo\Core\Content\Blocks\Sources\BlockContentTypes;
use Thallo\Core\Content\Export\ExportableContent;
use Thallo\Core\Content\Export\PagePortability;
use Thallo\Core\Content\Export\WorkspaceIds;
use Thallo\Core\Content\Patterns\StarterPageInserter;
use Thallo\Core\Content\Style\Classes\StyleClassRepository;
use Thallo\Core\Tests\Integration\ThemeBlocksLive\HidingThemes;
use Thallo\Core\Tests\Integration\ThemeChanges\ThemesApi;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Render\RenderContextExtension;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\TwigFactory;

/**
 * The zip with the blocks and pages of the site: what was reviewed, made from one snapshot, searched for the
 * site's ids last, checked as Download checks it, and never written to the theme on the server.
 */
final class ThemeExportTest extends AppTestCase
{
    use HidingThemes;
    use ThemesApi;

    /** A picture of one pixel. */
    private const PNG = "\x89PNG\r\n\x1a\n\0\0\0\rIHDR\0\0\0\x01\0\0\0\x01\x08\x06\0\0\0\x1f\x15\xc4\x89\0\0\0\r"
        . "IDATx\x9cc\xf8\x0f\x00\x00\x01\x01\x00\x05\x18\xd8N\x00\x00\x00\x00IEND\xaeB`\x82";

    private const PICTURE = 'expic0000001';

    private const NEST = '<div class="nest"{{ slot_attrs(\'inner\') }}>{{ blocks(data.inner) }}</div>';

    private string $theme = '';

    /** @var list<array<string,mixed>> the body of the page made last */
    private array $body = [];

    /** @var array{uuid: string, headers: array<string,string>} */
    private array $who = ['uuid' => '', 'headers' => []];

    protected function setUp(): void
    {
        parent::setUp();
        $this->blocksToLose();
        $this->theme = $this->copiedByHand('home', self::CARD);
        $this->choose($this->theme);
        $this->nextRequest();
        $this->who = $this->signIn('export-author', ['templates.manage', 'content.view']);
    }

    protected function tearDown(): void
    {
        $this->container()->get(StorageManager::class)->disk('uploads')->delete('/uploads/export-shop.png');
        $this->signEveryoneOut();
        $this->removeHidingThemes();
        $this->removeWhatWasSent();
        parent::tearDown();
    }

    public function testTheZipPassesThisSitesOwnCheck(): void
    {
        // The nest is drawn only by an edit in the Theme editor, and the zip is asked for without the edits.
        $this->editTemplate('lostnest', self::NEST);
        $page = $this->published('Shop', [self::nested(), $this->image()]);
        $review = $this->review(self::choosing($page));
        self::assertSame([], $review['problems']);
        self::assertSame(
            [['lostcard', false, ['pages/home.json']], ['lostnest', false, ['pages/home.json']]],
            self::blocksOf($review)
        );
        $zip = $this->zipOf($review['token']);
        self::assertSame(200, $zip->getStatusCode(), (string) $zip->getContent());
        $files = $this->unzipped($zip);
        self::assertSame(self::NEST, $files['templates/blocks/lostnest.twig']);
        self::assertSame(self::PNG, $files['assets/img/' . substr(hash('sha256', self::PNG), 0, 16) . '.png']);
        // Another site like this one takes it: its upload's review reads the page and both blocks.
        $theirs = $this->uploaded($this->who, $this->asUpload($zip))['review'];
        self::assertTrue($theirs['check']['passes'], json_encode($theirs['check']) ?: '');
        $read = json_encode($theirs) ?: '';
        foreach (['lostcard', 'lostnest', 'home'] as $name) {
            self::assertStringContainsString($name, $read);
        }
    }

    public function testWithNothingChosenTheBytesAreTodays(): void
    {
        $this->editTemplate('lostcard', 'edited card');
        foreach ([false, true] as $withEdits) {
            $query = $withEdits ? '?overrides=1' : '';
            $today = $this->send($this->who, 'GET', "/themes/{$this->theme}/download{$query}");
            $review = $this->review(['pages' => [], 'blocks' => [], 'overrides' => $withEdits]);
            self::assertSame(self::bytes($today), self::bytes($this->zipOf($review['token'])));
        }
    }

    /** @return array<string,array{string}> */
    public static function sources(): array
    {
        $names = ['a page published again', 'a draft saved', 'a block\'s label', 'a block\'s field',
            'a Theme editor template', 'a picture replaced', 'a theme replaced', 'a style class edited'];
        return array_combine($names, array_map(static fn (string $name): array => [$name], $names));
    }

    #[DataProvider('sources')]
    public function testWhatChangedSinceTheReviewNeedsANewOne(string $source): void
    {
        $class = $this->styleClass('color.text');
        $heading = ['id' => 'head00000001', 'type' => 'heading', 'data' => ['text' => 'Hello', 'level' => 'h2'],
            'settings' => ['classes' => [$class]]];
        $page = $source === 'a draft saved'
            ? $this->drafted('Shop', [self::card(), $this->image(), $heading])
            : $this->published('Shop', [self::card(), $this->image(), $heading]);
        $review = $this->review(self::choosing($page));
        $expected = match ($source) {
            'a page published again' => $this->publishAgain($page),
            'a draft saved' => $this->saveDraftAgain($page),
            'a block\'s label' => $this->changeBlock(['label' => 'Card again']),
            'a block\'s field' => $this->changeBlock(['schema' => json_encode([
                ['name' => 'title', 'type' => 'string'], ['name' => 'more', 'type' => 'text'],
            ])]),
            'a Theme editor template' => $this->editTemplate('lostcard', 'edited card'),
            'a picture replaced' => $this->replacePicture(),
            'a theme replaced' => $this->changeTheTheme(),
            'a style class edited' => $this->editStyleClass($class, 'color.accent'),
        };
        $answer = $this->zipOf($review['token']);
        self::assertSame(409, $answer->getStatusCode(), (string) $answer->getContent());
        $details = json_decode((string) $answer->getContent(), true)['error']['details'];
        self::assertSame('EXPORT_CHANGED', $details['code']);
        self::assertSame($expected, $details['list']);
        self::assertStringNotContainsString('PK', (string) $answer->getContent());
        // A new review gets the zip.
        self::assertSame(200, $this->zipOf($this->review(self::choosing($page))['token'])->getStatusCode());
    }

    public function testABlockInTheAdminBecomesAFileWithItsTemplate(): void
    {
        $this->editTemplate('lostcard', '<p class="card">{{ block.data.title }}</p>');
        $review = $this->review(['pages' => [], 'blocks' => ['lostcard']]);
        self::assertSame([['lostcard', true, []]], self::blocksOf($review));
        $files = $this->unzipped($this->zipOf($review['token']));
        self::assertSame('<p class="card">{{ block.data.title }}</p>', $files['templates/blocks/lostcard.twig']);
        $definition = json_decode($files['blocks/lostcard.json'], true);
        self::assertSame(1, $definition['format']);
        self::assertSame('Card', $definition['label']);
        self::assertSame([['name' => 'title', 'type' => 'string']], $definition['fields']);
        // A page whose block has no template in the theme cannot go: it names the page.
        $page = $this->published('Nested', [self::nested()]);
        $refused = $this->reviewing(self::choosing($page));
        self::assertSame(422, $refused->getStatusCode());
        self::assertStringContainsString('lostnest (used by pages/home.json)', (string) $refused->getContent());
    }

    public function testTheThemeOnTheServerIsUntouched(): void
    {
        $dir = $this->now($this->theme)?->dir ?? '';
        $before = self::filesIn($dir);
        $this->editTemplate('lostcard', 'edited card');
        $page = $this->published('Shop', [self::card(), $this->image()]);
        $review = $this->review(self::choosing($page, ['lostcard']));
        self::assertSame(200, $this->zipOf($review['token'])->getStatusCode());
        self::assertSame($before, self::filesIn($dir));
        self::assertFileDoesNotExist("{$dir}/pages/home.json");
        self::assertFileDoesNotExist("{$dir}/blocks/lostcard.json");
    }

    public function testAnIdThatIsLeftStopsTheZip(): void
    {
        // In ordinary text, where nothing knows it for a reference: the last search finds it all the same.
        $other = $this->published('Other');
        $page = $this->published('Shop', [self::card("See {$other} for more")]);
        $answer = $this->reviewing(self::choosing($page));
        self::assertSame(422, $answer->getStatusCode(), (string) $answer->getContent());
        $details = json_decode((string) $answer->getContent(), true)['error']['details'];
        self::assertSame('holds_ids', $details['reason']);
        self::assertSame(['pages/home.json, blocks.0.data.title: an id of this site (entry)'], $details['list']);
        // In the template that goes with a block, reviewed while it had none.
        $clean = $this->published('Clean', [self::card()]);
        $review = $this->review(self::choosing($clean));
        $this->editTemplate('lostcard', "card\n{# {$other} #}");
        $stopped = $this->zipOf($review['token']);
        self::assertSame(422, $stopped->getStatusCode(), (string) $stopped->getContent());
        self::assertSame(
            ['templates/blocks/lostcard.twig, line 2: an id of this site (entry)'],
            json_decode((string) $stopped->getContent(), true)['error']['details']['list'],
        );
        self::assertStringNotContainsString('PK', (string) $stopped->getContent());
    }

    /** The theme's own starter page is never taken out of its zip, and a name is never a path out of it. */
    public function testAPageNameTheThemeHasOrThatIsNoNameIsRefused(): void
    {
        $page = $this->published('Shop', [self::card()]);
        $dir = $this->now($this->theme)?->dir ?? '';
        @mkdir("{$dir}/pages");
        file_put_contents("{$dir}/pages/home.json", '{"format":1,"label":"Home","blocks":[]}');
        $answer = $this->reviewing(self::choosing($page));
        self::assertSame(422, $answer->getStatusCode(), (string) $answer->getContent());
        self::assertStringContainsString('starter page of its own called \"home\"', (string) $answer->getContent());
        foreach (['../home', 'pages/home', 'Home', '-home', str_repeat('a', 65)] as $name) {
            $chosen = self::choosing($page);
            $chosen['pages'][0]['name'] = $name;
            self::assertSame(422, $this->reviewing($chosen)->getStatusCode(), $name);
        }
    }

    public function testTheSizeLimitCountsThePictures(): void
    {
        $page = $this->published('Shop', [self::card(), $this->image()]);
        $with = $this->review(self::choosing($page));
        $without = $this->review(self::choosing($page) + ['without_pictures' => [self::PICTURE]]);
        self::assertSame([['uuid' => self::PICTURE, 'path' => 'assets/img/' . substr(hash('sha256', self::PNG), 0, 16)
            . '.png', 'size' => strlen(self::PNG), 'files' => ['pages/home.json']]], $with['pictures']);
        self::assertSame([], $without['pictures']);
        self::assertGreaterThan($without['size']['zip'], $with['size']['zip']);
        self::assertSame($with['size']['limit'], $without['size']['limit']);
        self::assertGreaterThan(0, $with['size']['limit']);
        // Left out, the picture is a placeholder to fill in, and the zip is what was reviewed.
        $files = $this->unzipped($this->zipOf($without['token']));
        $made = json_decode($files['pages/home.json'], true);
        self::assertSame([[1, 'data', 'image']], array_column($made['placeholders'], 'at'));
        self::assertSame([], preg_grep('#^assets/img/#', array_keys($files)));
        // Only ids, in a list.
        foreach ([[str_repeat('x', 13)], 'expic0000001', ['a' => 'expic0000001']] as $odd) {
            $sent = self::choosing($page) + ['without_pictures' => $odd];
            self::assertSame(422, $this->reviewing($sent)->getStatusCode());
        }
    }

    /** A page without placeholders, exported and inserted again, draws as the page it was made of. */
    public function testExportedThenInsertedLooksTheSame(): void
    {
        $body = [
            ['id' => 'head00000001', 'type' => 'heading', 'data' => ['text' => 'Hello', 'level' => 'h2'],
                'settings' => ['style' => ['spacing' => ['margin' => ['top' => [
                    'base' => ['type' => 'token', 'value' => 'spacing.lg'],
                ]]]]]],
            self::card('A card'),
            // As the editor makes one: every choice has its value.
            ['id' => 'butt00000001', 'type' => 'button', 'data' => ['label' => 'Away',
                'url' => 'https://elsewhere.example/', 'variant' => 'outline', 'color' => 'primary', 'size' => 'lg'],
                'settings' => []],
        ];
        $page = $this->published('Shop', $body);
        $review = $this->review(self::choosing($page));
        self::assertSame([], array_values(array_filter(
            $review['notes'],
            static fn (array $note): bool => !in_array($note['kind'], ['needs', 'block'], true),
        )));
        $made = $this->unzipped($this->zipOf($review['token']))['pages/home.json'];
        $dir = $this->now($this->theme)?->dir ?? '';
        @mkdir("{$dir}/pages");
        file_put_contents("{$dir}/pages/home.json", $made);
        $this->nextRequest();
        $inserted = $this->container()->get(StarterPageInserter::class)
            ->insert("theme:{$this->theme}:home", false, null);
        self::assertNotNull($inserted);
        self::assertSame([], $inserted['placeholders']);
        $blocks = json_decode((string) json_encode($inserted['blocks']), true);
        // As visitors see the page: as it was published, which a save makes whole as the insert does.
        $published = $this->connection()->table('entry_publications as p')
            ->join('entry_versions as v', 'v.uuid', '=', 'p.version_uuid')
            ->select(['v.fields'])->where('p.entry_uuid', '=', $page)->first();
        $stored = json_decode((string) ($published['fields'] ?? ''), true)['body'];
        foreach ($blocks as $i => $block) {
            $blocks[$i]['id'] = $stored[$i]['id']; // ids are new on every insert
        }
        self::assertSame($this->drawn($stored), $this->drawn($blocks));
    }

    public function testALinkToAnAddressOfThisSiteDoesNotGo(): void
    {
        $base = (string) config($this->appContext(), 'app.urls.base', '');
        $host = (string) parse_url($base, PHP_URL_HOST);
        self::assertNotSame('', $host);
        $button = static fn (string $url): array => [
            'id' => 'butt' . substr(md5($url), 0, 8),
            'type' => 'button',
            'data' => ['label' => 'Go', 'url' => $url, 'variant' => 'solid', 'color' => 'primary', 'size' => 'md'],
            'settings' => [],
        ];
        // The same name with www. or without it is the same site.
        $other = str_starts_with($host, 'www.') ? substr($host, 4) : "www.{$host}";
        $page = $this->published('Shop', [
            $button("https://{$host}/secret-sale"),
            $button("https://{$other}/secret-sale"),
            self::card(),
        ]);
        $made = json_decode($this->unzipped($this->zipOf($this->review(self::choosing($page))['token']))
            ['pages/home.json'], true);
        self::assertSame(['#', '#'], [$made['blocks'][0]['data']['url'], $made['blocks'][1]['data']['url']]);
        self::assertSame([[0, 'data', 'url'], [1, 'data', 'url']], array_column($made['placeholders'], 'at'));
        self::assertStringNotContainsString('secret-sale', (string) json_encode($made));
    }

    /** What is read for one export is the database at one moment: a change committed meanwhile is not in it. */
    public function testEverythingIsReadFromOneSnapshot(): void
    {
        $page = $this->published('Shop', [self::card(), $this->image()]);
        $c = $this->container();
        $other = self::secondConnection();
        // While the page's picture is read, somebody else renames the card and commits.
        $portability = new PagePortability(
            $this->connection(),
            $c->get(BlockStyleRegistry::class),
            $c->get(StyleClassProvider::class),
            $c->get(BlockRegistry::class),
            new WorkspaceIds($this->connection()),
            null,
            null,
            static function () use ($other): string {
                $other->table('block_types')->where('slug', '=', 'lostcard')->update(['label' => 'Renamed']);
                return self::PNG;
            },
        );
        $everything = new class implements PermissionRequirementAuthority {
            public function allows(SymfonyRequest $request, array $requirements): bool
            {
                return true;
            }
        };
        $export = new ExportableContent(
            $this->connection(),
            $everything,
            $c->get(BlockRegistry::class),
            $c->get(BlockContentTypes::class),
            $portability,
            new WorkspaceIds($this->connection()),
        );
        try {
            $read = $export->read(SymfonyRequest::create('/'), $this->theme, new ExportSelection(
                [['uuid' => $page, 'locale' => 'en', 'name' => 'home', 'label' => 'Home']],
                [],
            ));
        } finally {
            $other->table('block_types')->where('slug', '=', 'lostcard')->update(['label' => 'Card']);
        }
        self::assertSame('Card', $read->blocks['lostcard']['label']);
        self::assertSame('Card', json_decode($read->files['blocks/lostcard.json'], true)['label']);
    }

    private static function secondConnection(): Connection
    {
        return new Connection([
            'engine' => 'pgsql',
            'pgsql' => [
                'host' => getenv('DB_PGSQL_HOST') ?: '127.0.0.1',
                'port' => (int) (getenv('DB_PGSQL_PORT') ?: 5432),
                'db' => getenv('DB_PGSQL_DATABASE') ?: 'app_test',
                'user' => getenv('DB_PGSQL_USERNAME') ?: 'postgres',
                'pass' => getenv('DB_PGSQL_PASSWORD') ?: '',
                'schema' => getenv('DB_PGSQL_SCHEMA') ?: 'public',
            ],
            'pooling' => ['enabled' => false],
        ]);
    }

    public function testWithoutAnAppKeyNothingIsSignedAndNothingSent(): void
    {
        $page = $this->published('Shop');
        $token = $this->review(self::choosing($page))['token'];
        $key = config($this->appContext(), 'app.key', '');
        $this->setConfig('app.key', '');
        try {
            foreach ([$this->reviewing(self::choosing($page)), $this->zipOf($token)] as $answer) {
                self::assertSame(500, $answer->getStatusCode());
                self::assertStringContainsString('no APP_KEY', (string) $answer->getContent());
                self::assertStringNotContainsString('PK', (string) $answer->getContent());
            }
        } finally {
            $this->setConfig('app.key', $key);
        }
    }

    private function setConfig(string $key, mixed $value): void
    {
        $cache = new \ReflectionProperty($this->appContext(), 'configCache');
        /** @var array<string, mixed> $values */
        $values = $cache->getValue($this->appContext());
        $values[$key] = $value;
        $cache->setValue($this->appContext(), $values);
    }

    /** @param list<array<string,mixed>> $blocks */
    private function drawn(array $blocks): string
    {
        $this->nextRequest();
        $env = $this->container()->get(TwigFactory::class)->environment();
        $render = $this->container()->get(RenderContextExtension::class);
        $render->resetPerRenderState();
        $render->setAnnotationScope('none');
        $render->setLocale('en');
        return $render->blocks($env, ['entry' => null, 'site' => ['name' => 'T']], $blocks);
    }

    /** @return array<string,mixed> */
    private function image(): array
    {
        if ($this->connection()->table('blobs')->where('uuid', '=', self::PICTURE)->first() === null) {
            $this->connection()->table('blobs')->insert([
                'uuid' => self::PICTURE, 'name' => 'export-shop.png', 'mime_type' => 'image/png',
                'size' => strlen(self::PNG), 'url' => '/uploads/export-shop.png', 'storage_type' => 'uploads',
                'visibility' => 'public', 'status' => 'active', 'created_by' => self::USER,
                'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
            $this->container()->get(StorageManager::class)->disk('uploads')
                ->write('/uploads/export-shop.png', self::PNG);
        }
        return ['id' => 'imag00000001', 'type' => 'image', 'data' => ['image' => self::PICTURE], 'settings' => []];
    }

    /** @return list<string> */
    private function publishAgain(string $page): array
    {
        $this->saveBody($page, [self::card('Again'), ...array_slice($this->body, 1)], 'Shop');
        $this->publisher()->publish($page, 'en', self::USER);
        return ["page {$page} en"];
    }

    /** @return list<string> */
    private function saveDraftAgain(string $page): array
    {
        $this->saveBody($page, [self::card('Again'), ...array_slice($this->body, 1)], 'Shop');
        return ["draft {$page} en"];
    }

    /**
     * @param array<string,mixed> $change
     * @return list<string>
     */
    private function changeBlock(array $change): array
    {
        $this->connection()->table('block_types')->where('slug', '=', 'lostcard')->update($change);
        return ['block lostcard'];
    }

    /** @return list<string> */
    private function editTemplate(string $block, string $source): array
    {
        (new TemplateRepository($this->connection()))->save($this->theme, "blocks/{$block}.twig", $source, null);
        $this->nextRequest();
        return ["template blocks/{$block}.twig", 'theme'];
    }

    /** @return list<string> */
    private function replacePicture(): array
    {
        $storage = $this->container()->get(StorageManager::class)->disk('uploads');
        $storage->write('/uploads/export-shop.png', self::PNG . "\0");
        return ['picture ' . self::PICTURE];
    }

    /** @return list<string> */
    private function changeTheTheme(): array
    {
        file_put_contents(($this->now($this->theme)?->dir ?? '') . '/templates/index.twig', 'home again');
        return ['theme'];
    }

    private function styleClass(string $token): string
    {
        $id = (string) $this->container()->get(StyleClassRepository::class)->create(['name' => 'Dark', 'style' => [
            'colors' => ['text' => ['type' => 'token', 'value' => $token]],
        ]])['id'];
        $this->container()->get(StyleClassProvider::class)->refresh();
        return $id;
    }

    /** @return list<string> */
    private function editStyleClass(string $id, string $token): array
    {
        $this->container()->get(StyleClassRepository::class)->update($id, 1, ['style' => [
            'colors' => ['text' => ['type' => 'token', 'value' => $token]],
        ]]);
        $this->container()->get(StyleClassProvider::class)->refresh();
        $this->nextRequest();
        // Nothing the page was read from changed; what was made of it did.
        return ['pages/home.json'];
    }

    /** @param list<array<string,mixed>>|null $body */
    private function published(string $title, ?array $body = null): string
    {
        $page = $this->drafted($title, $body);
        try {
            $this->publisher()->publish($page, 'en', self::USER);
        } catch (\Thallo\Core\Content\Validation\ValidationException $e) {
            self::fail((string) json_encode($e->errors()));
        }
        return $page;
    }

    /** @param list<array<string,mixed>>|null $body */
    private function drafted(string $title, ?array $body = null): string
    {
        [$page] = $this->entry();
        $this->body = $body ?? [self::card()];
        $this->saveBody($page, $this->body, $title);
        return $page;
    }

    /**
     * @param list<string> $blocks
     * @return array{pages: list<array<string,string>>, blocks: list<string>}
     */
    private static function choosing(string $page, array $blocks = []): array
    {
        return ['pages' => [['uuid' => $page, 'locale' => 'en', 'name' => 'home', 'label' => 'Home']],
            'blocks' => $blocks];
    }

    /**
     * @param array<string,mixed> $review
     * @return list<array{string, bool, list<string>}>
     */
    private static function blocksOf(array $review): array
    {
        $blocks = array_map(
            static fn (array $block): array => [$block['slug'], $block['chosen'], $block['used_by']],
            $review['blocks'],
        );
        sort($blocks);
        return $blocks;
    }

    /** @param array<string,mixed> $chosen */
    private function reviewing(array $chosen): Response
    {
        return $this->send($this->who, 'POST', "/themes/{$this->theme}/export/review", $chosen);
    }

    /**
     * @param array<string,mixed> $chosen
     * @return array<string,mixed>
     */
    private function review(array $chosen): array
    {
        return self::read(200, $this->reviewing($chosen))['review'];
    }

    private function zipOf(string $token): Response
    {
        return $this->send($this->who, 'POST', "/themes/{$this->theme}/export", ['review' => $token]);
    }

    private static function bytes(Response $answer): string
    {
        ob_start();
        $answer->sendContent();
        return (string) ob_get_clean();
    }

    private function asUpload(Response $zip): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'theme');
        $this->zips[] = $path;
        file_put_contents($path, self::bytes($zip));
        return new UploadedFile($path, 'theme.zip', 'application/zip', test: true);
    }

    /** @return array<string,string> path => contents */
    private function unzipped(Response $answer): array
    {
        self::assertSame(200, $answer->getStatusCode(), (string) $answer->getContent());
        $path = (string) tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($path, self::bytes($answer));
        $zip = new \ZipArchive();
        $zip->open($path);
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[(string) $zip->getNameIndex($i)] = (string) $zip->getFromIndex($i);
        }
        $zip->close();
        unlink($path);
        return $files;
    }

    /** @return array<string,string> path => sha256 */
    private static function filesIn(string $dir): array
    {
        $files = [];
        $all = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($all as $file) {
            $files[substr((string) $file, strlen($dir) + 1)] = (string) hash_file('sha256', (string) $file);
        }
        ksort($files);
        return $files;
    }
}
