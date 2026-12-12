<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Themes;

use Glueful\Bootstrap\ApplicationContext;
use Psr\Container\ContainerInterface;
use Thallo\Contracts\Delivery\PreviewThemeValidator;
use Thallo\Contracts\Themes\ThemeActivationCheck;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\CapabilityBaseline;
use Thallo\Render\Contribution\RenderContributionRegistry;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\Themes\Check\ThemeCheck;
use Thallo\Render\Themes\Check\ThemeProblem;
use Thallo\Render\Themes\OverrideCheck;
use Thallo\Render\Themes\OverrideConflict;
use Thallo\Render\Themes\ThemeUsage;

/**
 * A template that needs one of Commerce's or Accounts', while they are on and while they are off. The
 * templates are then not there for the site, and nothing draws the pages they belong to.
 */
final class SwitchedOffPackTest extends AppTestCase
{
    use ThemeFolders;

    private const SHOP = '{% include "shop/_product_buy.twig" %}';
    private const ACCOUNT = '{% extends "account/layout.twig" %}';
    private const GONE = '{% include "shop/_gone.twig" %}';

    private static ?ApplicationContext $off = null;

    public static function tearDownAfterClass(): void
    {
        self::$off = null;
        parent::tearDownAfterClass();
    }

    protected function tearDown(): void
    {
        $this->removeThemes();
        $this->container()->get(SettingsStore::class)->clearCache();
        parent::tearDown();
    }

    public function testAnEditOfASwitchedOffPacksTemplateDoesNotRefuseTheTheme(): void
    {
        $theme = $this->theme();
        $this->edit($theme, 'shop/product.twig', self::SHOP);
        $this->edit($theme, 'account/login.twig', self::ACCOUNT);

        self::assertSame([], $this->edits($this->on())->problems($theme));
        self::assertSame([], $this->conflicts($this->on(), $theme));
        self::assertSame([], $this->edits($this->off())->problems($theme));
        self::assertSame([
            ['account/login.twig', 'needs "account/layout.twig" from Accounts, which is switched off.', false],
            ['shop/product.twig', 'needs "shop/_product_buy.twig" from Commerce, which is switched off.', false],
        ], $this->conflicts($this->off(), $theme), 'a warning, also where the theme is in use');
    }

    /** The front page fails while Commerce is off, whoever wrote what needs it. */
    public function testAPageThatIsDrawnAllTheSameRefusesTheTheme(): void
    {
        $says = 'needs "shop/_product_buy.twig" from Commerce, which is switched off';
        $edited = $this->theme();
        $this->edit($edited, 'index.twig', self::SHOP);
        $own = $this->theme(['templates/index.twig' => self::SHOP]);
        $check = $this->off()->get(ThemeCheck::class);

        self::assertSame([], $this->edits($this->on())->problems($edited));
        self::assertSame(["\"index.twig\" (line 1) {$says}"], $this->edits($this->off())->problems($edited));
        self::assertSame([['index.twig', "{$says}.", true]], $this->conflicts($this->off(), $edited));
        self::assertSame(
            ["{$says}."],
            array_column($check->check($this->themeDir($own))->problems, 'message'),
        );
        self::assertTrue($this->off()->get(PreviewThemeValidator::class)->isValidTheme($own), 'it keeps its card');
        // The theme has that fault without the edit.
        $this->edit($own, 'index.twig', 'changed: ' . self::SHOP);
        self::assertSame([], $this->edits($this->off())->problems($own));
    }

    /** The theme's partial was harmless until the edit put it on the front page. */
    public function testAnEditThatPutsANoticeOnAPageRefusesTheTheme(): void
    {
        $theme = $this->theme(['templates/partials/buy.twig' => self::SHOP]);
        self::assertSame([], $this->conflicts($this->off(), $theme));
        $this->edit($theme, 'index.twig', '{% include "partials/buy.twig" %}');

        self::assertSame(
            ['"partials/buy.twig" (line 1) needs "shop/_product_buy.twig" from Commerce, which is switched off'],
            $this->edits($this->off())->problems($theme),
        );
    }

    public function testAFileThatNoPackHasStillRefusesTheTheme(): void
    {
        $theme = $this->theme();
        $this->edit($theme, 'shop/product.twig', self::SHOP . self::GONE);

        foreach ([$this->on(), $this->off()] as $container) {
            self::assertSame(
                ['"shop/product.twig" (line 1) needs "shop/_gone.twig", which the theme does not have'],
                $this->edits($container)->problems($theme),
            );
        }
    }

    public function testAThemesOwnTemplatesAreTreatedTheSame(): void
    {
        $theme = $this->theme(['templates/shop/product.twig' => self::SHOP]);
        $broken = $this->theme(['templates/shop/product.twig' => self::SHOP . self::GONE]);
        $notice = 'needs "shop/_product_buy.twig" from Commerce, which is switched off.';

        foreach ([[$this->on(), []], [$this->off(), [$notice]]] as [$container, $notices]) {
            $check = $container->get(ThemeCheck::class);
            $message = static fn (ThemeProblem $problem): string => $problem->message;

            $result = $check->check($this->themeDir($theme));
            self::assertTrue($result->passes());
            self::assertSame($notices, array_map($message, $result->notices));
            self::assertSame(
                ['include target "shop/_gone.twig" does not exist.'],
                array_map($message, $check->check($this->themeDir($broken))->problems),
            );
            // Whether it has a card does not depend on either.
            self::assertTrue($container->get(PreviewThemeValidator::class)->isValidTheme($theme));
            self::assertTrue($container->get(PreviewThemeValidator::class)->isValidTheme($broken));
        }
    }

    /** What the site itself loads from is what it was: nothing of a pack that is off. */
    public function testTheSiteDoesNotSeeASwitchedOffPacksTemplates(): void
    {
        $packages = $this->appContext()->getBasePath() . '/packages';
        $packs = [
            "{$packages}/thallo-account/templates" => 'Accounts',
            "{$packages}/thallo-commerce/templates" => 'Commerce',
        ];
        $on = $this->on()->get(RenderContributionRegistry::class);
        $off = $this->off()->get(RenderContributionRegistry::class);

        self::assertSame([], $on->switchedOffTemplatePaths());
        self::assertEqualsCanonicalizing($packs, $off->switchedOffTemplatePaths());
        self::assertSame([], array_diff(array_keys($packs), $on->frozenTemplatePaths()));
        self::assertSame(["{$packages}/thallo-search/templates"], $off->frozenTemplatePaths());
    }

    private function on(): ContainerInterface
    {
        if (in_array('thallo.commerce', CapabilityBaseline::off(), true)) {
            self::markTestSkipped('This run leaves Commerce off.');
        }
        return $this->container();
    }

    private function off(): ContainerInterface
    {
        self::$off ??= self::bootAppWithConfigOverride('thallo', [
            'capabilities' => ['thallo.commerce' => false, 'thallo.accounts' => false],
        ]);
        return self::$off->getContainer();
    }

    private function edit(string $theme, string $path, string $source): void
    {
        (new TemplateRepository($this->connection()))->save($theme, $path, $source, null);
    }

    private function edits(ContainerInterface $container): OverrideCheck
    {
        $check = $container->get(ThemeActivationCheck::class);
        self::assertInstanceOf(OverrideCheck::class, $check);
        return $check;
    }

    /** @return list<array{string,string,bool}> with the theme chosen */
    private function conflicts(ContainerInterface $container, string $theme): array
    {
        $container->get(SettingsStore::class)->putMany(['theme' => $theme]);
        $effects = $container->get(ThemeUsage::class)->effects($theme, true);
        self::assertCount(1, $effects);
        return array_map(
            static fn (OverrideConflict $c): array => [$c->problem->file, $c->problem->message, $c->refuses],
            $this->edits($container)->against($this->themeDir($theme), $theme, $effects),
        );
    }
}
