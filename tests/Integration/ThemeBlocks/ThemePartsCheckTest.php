<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocks;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Contracts\Style\StyleTargets;
use Thallo\Contracts\ThemeBlocks\BlockRegistry;
use Thallo\Contracts\ThemeBlocks\ThemePartsStatus;
use Thallo\Core\Setup\Doctor\Check;
use Thallo\Core\Setup\Doctor\Doctor;
use Thallo\Core\Tests\Support\ThemeFixture;
use Thallo\Render\Themes\Store\ThemeFiles;
use Thallo\Render\TwigFactory;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Tests\Integration\ThemeChanges\ReviewedThemes;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\CapabilityBaseline;
use Thallo\Render\Console\ThemeCheckCommand;
use Thallo\Render\Http\Controllers\TemplatesAdminController;
use Thallo\Contracts\Delivery\PreviewThemeValidator;
use Thallo\Render\Themes\Check\ThemeCheck;
use Thallo\Render\Themes\Check\ThemeCheckResult;
use Thallo\Render\Themes\ThemeReviews;

final class ThemePartsCheckTest extends AppTestCase
{
    use ReviewedThemes;

    private const DEF = 'blocks/shop_tile.json';
    private const VIEW = 'templates/blocks/shop_tile.twig';
    private const PAGE = 'pages/home.json';
    private const EMPTY_PARTS = ['blocks' => [], 'pages' => []];

    protected function tearDown(): void
    {
        $this->removeReviewedThemes();
        parent::tearDown();
    }

    private static function definition(array $fields = [], array $extra = []): string
    {
        return json_encode(['format' => 1, 'label' => 'Shop tile', 'fields' => $fields] + $extra, JSON_THROW_ON_ERROR);
    }

    private static function item(string $type, array $data = [], array $settings = []): array
    {
        return compact('type', 'data', 'settings');
    }

    private static function page(array $blocks, array $extra = []): string
    {
        return json_encode(['format' => 1, 'label' => 'Home', 'blocks' => $blocks] + $extra, JSON_THROW_ON_ERROR);
    }

    private function check(string $name): ThemeCheckResult
    {
        return $this->container()->get(ThemeCheck::class)->check($this->themeDir($name));
    }

    private function review(array $files): array
    {
        return $this->container()->get(ThemeReviews::class)
            ->install($this->upload($files), self::ADA, $this->free())->toArray();
    }

    public static function refusals(): iterable
    {
        yield 'bad JSON' => [[self::DEF => '{'], self::DEF, 'JSON'];
        foreach (['heading', 'html', 'product-grid'] as $slug) {
            $file = "blocks/{$slug}.json";
            yield $slug => [[$file => self::definition()], $file, 'reserved'];
        }
        yield 'template absent' => [[self::DEF => self::definition()], self::DEF, self::VIEW];
        yield 'target' => [[
            self::DEF => self::definition([], [
                'style_capabilities' => ['spacing'], 'style_targets' => StyleTargets::root('box', ['spacing']),
            ]),
            self::VIEW => 'No styles',
        ], self::VIEW, 'style target'];
        yield 'slot' => [[
            self::DEF => self::definition([['name' => 'items', 'type' => 'blocks']]),
            self::VIEW => 'No slots',
        ], self::VIEW, 'Slot "items"'];
        yield 'unknown' => [[self::PAGE => self::page([self::item('lost_block')])], self::PAGE, 'lost_block'];
        yield 'save rule' => [[self::PAGE => self::page([self::item('image', ['width' => 0])])], self::PAGE, 'width'];
        yield 'settings' => [[
            self::PAGE => self::page([self::item('heading', [], ['style' => ['bogus' => 'value']])]),
        ], self::PAGE, 'bogus'];
        yield 'custom schema' => [[
            self::DEF => self::definition([['name' => 'price', 'type' => 'number']]), self::VIEW => 'x',
            self::PAGE => self::page([self::item('shop_tile', ['price' => 'ten'])]),
        ], self::PAGE, 'price'];
        $image = self::item('image', ['image' => ['theme_asset' => 'img/tile.png']]);
        yield 'missing asset' => [[self::PAGE => self::page([$image])], self::PAGE, 'img/tile.png'];
        yield 'bad picture' => [[
            self::PAGE => self::page([$image]), 'assets/img/tile.png' => 'not an image',
        ], self::PAGE, 'picture'];
        yield 'bad preview' => [[self::PAGE => self::page([], ['preview' => 'lost.png'])], self::PAGE, 'lost.png'];
        yield 'block asset' => [[
            self::DEF => self::definition([['name' => 'art', 'type' => 'asset']], [
                'starter_content' => ['art' => ['theme_asset' => 'gone.jpg']],
            ]), self::VIEW => 'x',
        ], self::DEF, 'gone.jpg'];
    }

    #[DataProvider('refusals')]
    public function testEachProblemIsFoundAndNamesItsFile(array $theme, string $file, string $says): void
    {
        $review = $this->review($theme);
        self::assertFalse($review['installable']);
        self::assertSame([], $review['check']['stops']);
        $messages = array_column(array_filter(
            $review['check']['problems'],
            static fn (array $p): bool => $p['file'] === $file,
        ), 'message');
        self::assertStringContainsStringIgnoringCase($says, implode(' ', $messages));
    }

    public function testATemplateIsHeldToTheThemesOwnDefinition(): void
    {
        $this->container()->get(BlockTypeRepository::class)->create([
            'slug' => 'shop_tile', 'label' => 'Old tile', 'schema' => [['name' => 'old', 'type' => 'blocks']],
            'style_capabilities' => ['spacing'], 'style_targets' => StyleTargets::root('box', ['spacing']),
        ]);
        $name = $this->theme([self::DEF => self::definition(), self::VIEW => 'New tile']);
        self::assertSame([], $this->check($name)->problems);
        $api = $this->container()->get(TemplatesAdminController::class);
        $save = static function (string $source) use ($api, $name) {
            $request = Request::create('/x?theme=' . $name, 'PUT', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
            ], json_encode(['source' => $source]));
            $request->attributes->set('user', ['uuid' => 'user00000001']);
            return $api->save($request, 'blocks/shop_tile.twig');
        };
        $response = $save('New tile');
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $warnings = implode(' ', json_decode($response->getContent(), true)['data']['warnings']);
        self::assertStringContainsString('old', $warnings);
        self::assertStringContainsString('root', $warnings);
        self::assertSame(422, $save('{{ text|raw }}')->getStatusCode());
    }

    public function testALiveFolderWithABadBlockFileStaysLive(): void
    {
        $name = $this->theme([
            'templates/index.twig' => 'Still here', self::DEF => '{', self::PAGE => self::page([]),
        ]);
        $this->choose($name);
        $this->nextRequest();
        $result = $this->check($name);
        self::assertFalse($result->passes());
        self::assertSame([], $result->stops);
        self::assertSame(self::EMPTY_PARTS, $result->parts);
        self::assertTrue($this->container()->get(PreviewThemeValidator::class)->isValidTheme($name));
        $response = $this->container()->get(TemplatesAdminController::class)->themes();
        $data = json_decode($response->getContent(), true)['data'];
        self::assertSame($name, $data['active']);
        $twig = $this->container()->get(TwigFactory::class)->environment();
        self::assertSame('Still here', $twig->render('index.twig'));
        $card = array_column($data['cards'], null, 'name')[$name];
        self::assertStringContainsString('left out', $card['parts_warning']);
        $command = new CommandTester($this->container()->get(ThemeCheckCommand::class));
        self::assertSame(1, $command->execute(['name' => $name]));
        self::assertStringContainsString('left out', $command->getDisplay());
        self::assertStringContainsString('A live theme stays live', $command->getDisplay());
    }

    public function testDoctorWarnsAboutOmittedPartsWithoutFailingTheTheme(): void
    {
        $dir = sys_get_temp_dir() . '/parts-doctor-' . bin2hex(random_bytes(6));
        try {
            $folder = $dir . '/themes/shop';
            ThemeFixture::write($folder, 'shop');
            mkdir($folder . '/blocks');
            file_put_contents($folder . '/' . self::DEF, '{');
            $doctor = new Doctor(
                $dir,
                PHP_VERSION,
                get_loaded_extensions(),
                storedTheme: 'shop',
                parts: $this->container()->get(ThemePartsStatus::class),
            );
            $check = array_column($doctor->preflight(), null, 'name')['theme-vocabulary'];
            self::assertSame(Check::WARN, $check->status);
            self::assertStringContainsString('left out', $check->message);
            self::assertStringContainsString('render:theme:check shop', $check->message);
        } finally {
            ThemeFiles::remove($dir);
        }
    }

    public function testTodaysZipsReviewAsBefore(): void
    {
        foreach ([[], ['templates/blocks/my_tile.twig' => 'Tile']] as $files) {
            $review = $this->review($files);
            self::assertTrue($review['installable']);
            $check = $review['check'];
            self::assertSame(self::EMPTY_PARTS, $check['parts']);
            self::assertCount(count($files), $check['notices']);
            if ($files !== []) {
                $notice = $check['notices'][0]['message'];
                self::assertStringContainsString('Another site has to make it by hand.', $notice);
            }
            unset($check['parts'], $check['notices']);
            self::assertSame([
                'passes' => true, 'problems' => [], 'scripts' => [], 'disk_only' => [],
                'counts' => ['templates' => 1 + count($files), 'stylesheets' => 1, 'fonts' => 0],
                'stops' => [], 'stops_with_page_cache' => [], 'warnings' => [], 'unread' => [], 'more' => [],
            ], $check);
        }
    }

    public function testAPageThatNeedsAMissingPackIsANotice(): void
    {
        $missing = ['needs' => ['thallo.uninstalled']];
        $review = $this->review([self::PAGE => self::page([self::item('unavailable')], $missing)]);
        self::assertTrue($review['installable']);
        self::assertStringContainsString('thallo.uninstalled', json_encode($review['check']['notices']));
        $bad = self::item('image', ['width' => -1]);
        $review = $this->review([self::PAGE => self::page([self::item('unavailable'), $bad], $missing)]);
        self::assertFalse($review['installable']);
    }

    public function testSwitchedOffPacksReserveNamesAndAChangeRequiresAnotherReview(): void
    {
        $off = self::bootAppWithConfigOverride('thallo', ['capabilities' => ['thallo.commerce' => false]]);
        $container = $off->getContainer();
        self::assertContains('product-grid', $container->get(BlockRegistry::class)->reservedSlugs());
        $reviews = $container->get(ThemeReviews::class);
        $wrong = $this->upload([self::PAGE => self::page([
            self::item('product-grid'),
        ], ['needs' => ['thallo.uninstalled']])]);
        self::assertFalse($reviews->install($wrong, self::ADA, $this->free())->installable());
        $upload = $this->upload([self::PAGE => self::page([
            self::item('product-grid', ['columns' => 'wrong']),
        ], ['needs' => ['thallo.commerce']])]);
        $review = $reviews->install($upload, self::ADA, $this->free());
        self::assertTrue($review->installable());
        self::assertStringContainsString('thallo.commerce', json_encode($review->toArray()['check']['notices']));
        self::assertNull($reviews->changedSince($review));
        if (!in_array('thallo.commerce', CapabilityBaseline::off(), true)) {
            $on = $this->container()->get(ThemeReviews::class);
            self::assertFalse($on->install($upload, self::ADA, $review->destination)->installable());
            self::assertStringContainsString('thallo.commerce', (string) $on->changedSince($review));
        }
    }

    public function testTheReviewAndCommandListPartsAndNestedBrowserContent(): void
    {
        $files = [
            self::DEF => self::definition([['name' => 'items', 'type' => 'blocks']]),
            self::VIEW => "<div{{ slot_attrs('items') }}>{{ blocks(data.items) }}</div>",
            self::PAGE => self::page([self::item('shop_tile', ['items' => [
                self::item('html', ['code' => '<p>hi</p>']), self::item('shortcode', ['name' => 'notice']),
                self::item('image', ['image' => ['theme_asset' => 'tile.png', 'alt' => 'Picture']]),
            ]])]),
            'assets/tile.png' => base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aL2QAAAAASUVORK5CYII='
            ),
        ];
        $review = $this->review($files);
        self::assertTrue($review['installable'], json_encode($review['check']['problems']));
        self::assertSame([
            'blocks' => [['slug' => 'shop_tile', 'label' => 'Shop tile']],
            'pages' => [['name' => 'home', 'label' => 'Home']],
        ], $review['check']['parts']);
        self::assertSame([self::PAGE, self::PAGE], array_column($review['check']['scripts'], 'file'));
        $command = new CommandTester($this->container()->get(ThemeCheckCommand::class));
        self::assertSame(0, $command->execute(['name' => $this->theme($files)]));
        self::assertStringContainsString('Shop tile', $command->getDisplay());
        self::assertStringContainsString('Home', $command->getDisplay());
    }

    public function testAnUnprefixedSlugGetsAdvice(): void
    {
        $review = $this->review(['blocks/till.json' => self::definition(), 'templates/blocks/till.twig' => 'x']);
        self::assertTrue($review['installable']);
        self::assertStringContainsString('prefix', json_encode($review['check']['notices']));
        self::assertContains('product-grid', $this->container()->get(BlockRegistry::class)->reservedSlugs());
    }
}
