<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Contracts;

use PHPUnit\Framework\TestCase;
use Thallo\Contracts\Style\PropertyDefinition;
use Thallo\Contracts\Style\StyleCapabilities;
use Thallo\Contracts\Style\StyleSchema;
use Thallo\Contracts\Style\ValueKind;
use Thallo\Contracts\Style\Vocabulary;

/**
 * Visual builder spec §1.1–1.4 and §2.1: the style contract every pack compiles against.
 */
final class StyleSchemaTest extends TestCase
{
    public function testAllCapabilitiesIsEveryPropertyInTableOrder(): void
    {
        self::assertSame(array_keys(StyleSchema::properties()), StyleCapabilities::all()->paths());
        self::assertTrue(StyleCapabilities::all()->allows('radius'));
    }

    public function testTheStyleTableIsTheSpecTable(): void
    {
        $paths = array_keys(StyleSchema::properties());

        self::assertSame([
            'spacing.padding.top', 'spacing.padding.right', 'spacing.padding.bottom', 'spacing.padding.left',
            'spacing.margin.top', 'spacing.margin.bottom',
            'width',
            'alignment.text', 'alignment.content', 'alignment.self',
            'typography.size', 'typography.weight',
            'visibility',
            'shadow',
            'radius',
            'colors.surface', 'colors.text', 'colors.border',
            'border.width', 'border.style',
            // Layout (container-layout spec §3.2), in table order after the original rows.
            'layout.display', 'layout.direction', 'layout.wrap', 'layout.align_items', 'layout.columns',
            'layout.gap.column', 'layout.gap.row', 'layout.content_width', 'layout.gutter',
            'layout.min_height', 'layout.overflow',
            'layout.span', 'layout.basis', 'layout.grow', 'layout.shrink', 'layout.align_self',
            // A block's marker — a feature's icon chip or number badge — has corners and a shadow
            // of its own. They are their own paths because `radius` and `shadow` are the card's:
            // one path holds one value.
            'marker.radius', 'marker.shadow',
            // A tabs block's strip: the bar's corners and the tab's — the pill behind the active
            // label. Their own paths because `radius` is the panels area's.
            'tabs.bar_radius', 'tabs.tab_radius',
            // Which sides a border is drawn on; and the backdrop pair — how much of the background
            // colour shows, and how much of what lies behind it is blurred.
            // Which corners Corners rounds (settings version 18), after the radius it modifies.
            'border.sides', 'corners', 'colors.surface_opacity', 'backdrop.blur',
            // A gradient from Background to a second colour (settings version 26), after the
            // Background and opacity utilities its drawing rule must follow.
            'gradient.to', 'gradient.from_opacity', 'gradient.to_opacity', 'gradient.direction',
            'gradient.from_stop', 'gradient.to_stop',
            // The third typography property: how far apart a text's lines sit.
            'typography.line_height',
            // The fourth: the typeface, a font ID (block typeface spec §1); one value for every width.
            'typography.family',
            // How far apart a text's letters sit, its casing, and the line drawn through or under it;
            // each one value for every width (settings version 12).
            'typography.letter_spacing', 'typography.transform', 'typography.decoration',
            // Motion: how a block enters as it scrolls into view — and, on a block that arranges
            // children, how far apart their entrances start.
            'motion.entrance', 'motion.duration', 'motion.delay', 'motion.repeat', 'motion.stagger',
            // Ken Burns: a picture drifting slowly inside its frame, for a block that has one.
            'motion.ken_burns',
            // A hero's aside — the blocks in its media column — padded and filled as a panel of
            // its own. Their own paths, because `spacing` and `colors.surface` are the band's; the
            // padding a side each, as the block's own is.
            'aside.padding.top', 'aside.padding.right', 'aside.padding.bottom', 'aside.padding.left',
            'aside.surface',
            // How tall a Logos block's logos are drawn, and how wide one may get (settings version 13).
            'logos.height', 'logos.max_width',
            // A text's style, upright or italic (settings version 14), and the Footer block's divider:
            // the line under its top section, its colour, width and style.
            'typography.style',
            'footer.divider_color', 'footer.divider_width', 'footer.divider_style',
            // The element's opacity, and the hover state: the hover version of each colour and of
            // opacity (settings version 15).
            'opacity',
            'hover.colors.text', 'hover.colors.surface', 'hover.colors.border', 'hover.opacity',
            // A link's weight and line on hover (settings version 19).
            'hover.typography.weight', 'hover.typography.decoration',
            // A Feature's marker — its colour, background and size — and the space between the
            // marker and the text (settings version 16).
            'marker.color', 'marker.background', 'marker.size', 'feature.gap',
            // Where a Feature's marker sits against its text (settings version 17).
            'feature.align',
            // The room inside a Feature's marker (settings version 20).
            'marker.padding',
            // Where an item sits in its row and which side of it takes the row's free space, and the
            // size of a Navigation block's menu button (settings version 21).
            'layout.order', 'layout.push', 'menu_button.size',
            // A Container's overlay over its background, per width (settings version 22), and a colour
            // from the palette for it (settings version 23).
            'overlay.tone', 'overlay.opacity', 'overlay.color', 'overlay.fade', 'overlay.direction', 'overlay.fade_end',
            // Fade to, its opacity, and where the fade starts (settings version 29).
            'overlay.to', 'overlay.to_opacity', 'overlay.fade_start',
        ], $paths);
        self::assertSame(29, StyleSchema::VERSION);
        self::assertSame(['base', 'md', 'lg'], StyleSchema::BREAKPOINTS);
    }

    public function testTheTypefaceIsAFontOrAResetForEveryWidth(): void
    {
        $def = StyleSchema::property('typography.family');
        self::assertNotNull($def);
        self::assertSame([ValueKind::Font, ValueKind::Reset], $def->kinds);
        self::assertFalse($def->responsive);
        self::assertSame('typography', $def->group);
        self::assertContains('typography.family', StyleSchema::pathsInGroup('typography'));
        self::assertSame('font', ValueKind::Font->value);
    }

    public function testEveryStylePropertyDeclaresItsKindsAndAcceptsReset(): void
    {
        foreach (StyleSchema::properties() as $path => $def) {
            self::assertInstanceOf(PropertyDefinition::class, $def);
            self::assertSame($path, $def->path);
            self::assertNotEmpty($def->kinds, $path);
            self::assertContains(ValueKind::Reset, $def->kinds, "$path accepts reset");
            // Custom style values (settings version 24): a typed length on these paths only.
            self::assertSame(
                in_array($path, StyleSchema::LITERAL_PATHS, true),
                in_array(ValueKind::Literal, $def->kinds, true),
                "$path accepts literal only when it is a custom-length path",
            );
        }
    }

    public function testKindsResponsivenessAndDomainsFollowTheTable(): void
    {
        $p = StyleSchema::properties();

        self::assertTrue($p['spacing.padding.top']->responsive);
        self::assertSame('spacing', $p['spacing.padding.top']->tokenDomain);
        self::assertSame([ValueKind::Token, ValueKind::Reset, ValueKind::Literal], $p['spacing.padding.top']->kinds);

        self::assertFalse($p['radius']->responsive, 'radius is non-responsive in v1');
        self::assertFalse($p['colors.text']->responsive);
        self::assertSame('color', $p['colors.text']->tokenDomain);

        self::assertSame([ValueKind::Choice, ValueKind::Reset], $p['visibility']->kinds);
        self::assertSame(['visible', 'hidden'], $p['visibility']->choices);
        self::assertTrue($p['visibility']->responsive);

        self::assertSame(['start', 'center', 'end'], $p['alignment.text']->choices);
        self::assertSame(['regular', 'medium', 'semibold', 'bold'], $p['typography.weight']->choices);
        self::assertSame('typography.size', $p['typography.size']->tokenDomain);
        self::assertSame(['none', 'thin', 'thick'], $p['border.width']->choices);
        self::assertSame(['solid', 'dashed'], $p['border.style']->choices);
        self::assertSame('width', $p['width']->tokenDomain);
    }

    public function testAdvancedPropertiesAreIdentifiersAndLists(): void
    {
        $a = StyleSchema::advanced();

        self::assertSame(['anchor', 'css_classes', 'attributes', 'accessibility.label'], array_keys($a));
        self::assertSame([ValueKind::Identifier], $a['anchor']->kinds);
        self::assertFalse($a['anchor']->responsive);
        self::assertSame('advanced', $a['css_classes']->group);
    }

    public function testCapabilitiesExpandGroupsAndDefaultToNone(): void
    {
        $none = StyleCapabilities::fromDeclaration(null);
        self::assertSame([], $none->paths());
        self::assertFalse($none->allows('spacing.padding.top'));
        self::assertTrue(StyleCapabilities::none()->paths() === []);

        $caps = StyleCapabilities::fromDeclaration(['spacing', 'colors.text', 'alignment.text']);
        self::assertTrue($caps->allows('spacing.padding.left'));
        self::assertTrue($caps->allows('spacing.margin.bottom'));
        self::assertTrue($caps->allows('colors.text'));
        self::assertFalse($caps->allows('colors.surface'));
        self::assertFalse($caps->allows('radius'));
        self::assertSame(
            ['spacing.padding.top', 'spacing.padding.right', 'spacing.padding.bottom', 'spacing.padding.left',
                'spacing.margin.top', 'spacing.margin.bottom', 'colors.text', 'alignment.text'],
            $caps->paths(),
        );
    }

    public function testTheLayoutPropertiesAreDeclared(): void
    {
        // Container-layout spec §3.2: the layout table, its groups and its responsiveness.
        $expected = [
            // Flex and Grid only (spec §11.1): a flex column is the stack block flow was.
            'layout.display' => ['layout', true, null, ['flex', 'grid']],
            'layout.direction' => ['layout', true, null, ['row', 'column', 'row-reverse', 'column-reverse']],
            'layout.wrap' => ['layout', true, null, ['nowrap', 'wrap']],
            'layout.align_items' => ['layout', true, null, ['start', 'center', 'end', 'stretch', 'baseline']],
            'layout.columns' => ['layout', true, null, [
                '1', '2', '3', '4', '6', '12', '1-2', '2-1', '1-3', '3-1', '1-2-1', '1-1-2', '2-1-1',
            ]],
            'layout.gap.column' => ['layout', true, 'spacing', null],
            'layout.gap.row' => ['layout', true, 'spacing', null],
            'layout.content_width' => ['layout', true, 'width', null],
            'layout.gutter' => ['layout', true, 'spacing', null],
            'layout.min_height' => ['layout', true, null, ['auto', 'half', 'screen']],
            'layout.overflow' => ['layout', false, null, ['visible', 'hidden', 'auto']],
            'layout.span' => ['layout.item', true, null, [
                '1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12', 'full',
            ]],
            'layout.basis' => ['layout.item', true, null, ['auto', '1/4', '1/3', '1/2', '2/3', '3/4', 'full']],
            'layout.grow' => ['layout.item', true, null, ['0', '1']],
            'layout.shrink' => ['layout.item', true, null, ['0', '1']],
            'layout.align_self' => ['layout.item', true, null, ['start', 'center', 'end', 'stretch']],
        ];
        foreach ($expected as $path => [$group, $responsive, $domain, $choices]) {
            $def = StyleSchema::property($path);
            self::assertNotNull($def, $path);
            self::assertSame($group, $def->group, $path);
            self::assertSame($responsive, $def->responsive, $path);
            self::assertSame($domain, $def->tokenDomain, $path);
            self::assertSame($choices, $def->choices, $path);
            self::assertTrue($def->accepts(ValueKind::Reset), $path);
            self::assertTrue(
                $def->accepts($domain === null ? ValueKind::Choice : ValueKind::Token),
                $path,
            );
        }
        // alignment.content gains the distribution keywords; it stays one property.
        self::assertSame(
            ['start', 'center', 'end', 'between', 'around', 'evenly'],
            StyleSchema::property('alignment.content')?->choices,
        );
        // The item group is a capability entry: declaring it grants exactly its paths — settings
        // version 21 adds the item's order and push.
        self::assertSame(
            [
                'layout.span', 'layout.basis', 'layout.grow', 'layout.shrink', 'layout.align_self',
                'layout.order', 'layout.push',
            ],
            StyleSchema::pathsInGroup('layout.item'),
        );
        self::assertSame(
            StyleSchema::pathsInGroup('layout.item'),
            StyleCapabilities::fromDeclaration(['layout.item'])->paths(),
        );
        self::assertSame(29, StyleSchema::VERSION);
    }

    public function testMotionIsABlocksOwnGroupAndStaggerIsTheArrangersAlone(): void
    {
        // `motion` is what ANY block may declare: an entrance, how long it takes, how long it
        // waits, whether it replays. Stagger is a group of its own, because it is set on the
        // block that arranges the children — a container — and staggers THEIR entrances.
        self::assertSame(
            ['motion.entrance', 'motion.duration', 'motion.delay', 'motion.repeat'],
            StyleSchema::pathsInGroup('motion'),
        );
        self::assertSame(['motion.stagger'], StyleSchema::pathsInGroup('motion.children'));
        // And Ken Burns is the group of a block with a picture in a frame: it is continuous, not
        // an entrance, and lands on the FRAME.
        self::assertSame(['motion.ken_burns'], StyleSchema::pathsInGroup('motion.media'));
        $expected = [
            'motion.entrance' => ['none', 'fade', 'fade-up', 'fade-down', 'slide-left', 'slide-right', 'zoom-in'],
            'motion.duration' => ['fast', 'normal', 'slow'],
            'motion.delay' => ['none', 'short', 'medium', 'long'],
            'motion.repeat' => ['once', 'always'],
            'motion.stagger' => ['none', 'short', 'medium', 'long'],
            'motion.ken_burns' => ['none', 'zoom-in', 'zoom-out', 'pan-left', 'pan-right'],
        ];
        foreach ($expected as $path => $choices) {
            $def = StyleSchema::property($path);
            self::assertNotNull($def, $path);
            self::assertSame($choices, $def->choices, $path);
            // An entrance is one event, not a layout: it does not vary by screen size.
            self::assertFalse($def->responsive, $path);
        }
    }

    public function testLineHeightJoinsTheTypographyGroupAndVariesByScreenAsSizeDoes(): void
    {
        // In the group, so every block that declares typography gains it on the target it already
        // names; responsive, because a heading set large on a desktop wants tighter lines there.
        $def = StyleSchema::property('typography.line_height');
        self::assertNotNull($def);
        self::assertSame('typography', $def->group);
        self::assertSame(['tight', 'snug', 'normal', 'relaxed', 'loose'], $def->choices);
        self::assertTrue($def->responsive);
        self::assertSame(StyleSchema::property('typography.size')?->responsive, $def->responsive);
        // The typeface joined the group after it (settings version 11).
        self::assertSame(
            [
                'typography.size', 'typography.weight', 'typography.line_height', 'typography.family',
                'typography.letter_spacing', 'typography.transform', 'typography.decoration', 'typography.style',
            ],
            StyleSchema::pathsInGroup('typography'),
        );
    }

    public function testLetterSpacingTransformAndDecorationAreChoicesSetOnceForEveryWidth(): void
    {
        $expected = [
            'typography.letter_spacing' => ['tight', 'normal', 'wide', 'wider'],
            'typography.transform' => ['none', 'uppercase', 'lowercase', 'capitalize'],
            'typography.decoration' => ['none', 'underline', 'line-through'],
        ];
        foreach ($expected as $path => $choices) {
            $def = StyleSchema::property($path);
            self::assertNotNull($def, $path);
            self::assertSame('typography', $def->group, $path);
            self::assertSame($choices, $def->choices, $path);
            // Letter spacing also takes a custom value (settings version 25).
            $kinds = $path === 'typography.letter_spacing'
                ? [ValueKind::Choice, ValueKind::Reset, ValueKind::Literal]
                : [ValueKind::Choice, ValueKind::Reset];
            self::assertSame($kinds, $def->kinds, $path);
            self::assertFalse($def->responsive, $path . ' applies at all sizes');
        }
    }

    public function testCornersNamesAnySetOfCornersAndTravelsWithCorners(): void
    {
        // Which corners the Corners size rounds: any one, two or three, clockwise from the top left.
        // In the `radius` group, a choice for every width, like the radius it modifies.
        $corners = StyleSchema::property('corners');
        self::assertNotNull($corners);
        self::assertSame('radius', $corners->group);
        self::assertFalse($corners->responsive);
        self::assertSame([ValueKind::Choice, ValueKind::Reset], $corners->kinds);
        self::assertSame([
            'all', 'tl', 'tr', 'br', 'bl',
            'tl-tr', 'tl-br', 'tl-bl', 'tr-br', 'tr-bl', 'br-bl',
            'tl-tr-br', 'tl-tr-bl', 'tl-br-bl', 'tr-br-bl',
        ], $corners->choices);

        // It exists exactly where Corners does: declaring Corners offers it, and alone it is nothing.
        self::assertTrue(StyleCapabilities::fromDeclaration(['radius'])->allows('corners'));
        self::assertTrue(StyleCapabilities::fromDeclaration(['spacing', 'radius'])->allows('corners'));
        self::assertFalse(StyleCapabilities::fromDeclaration(['corners'])->allows('corners'));
        self::assertFalse(StyleCapabilities::fromDeclaration(['marker'])->allows('corners'));
        self::assertSame('radius', StyleSchema::anchorOf('corners'));
        self::assertNull(StyleSchema::anchorOf('radius'));
    }

    public function testBorderSidesJoinsTheBorderGroupAndTheBackdropPairIsItsOwn(): void
    {
        // A block that declares `border` gains Sides with it. The backdrop pair is a group of its
        // own — a block opts in — though the opacity is a colour's and keeps the colour's prefix.
        $sides = StyleSchema::property('border.sides');
        $opacity = StyleSchema::property('colors.surface_opacity');
        $blur = StyleSchema::property('backdrop.blur');
        self::assertNotNull($sides);
        self::assertNotNull($opacity);
        self::assertNotNull($blur);

        self::assertSame('border', $sides->group);
        // Any set of sides (settings version 18): one, two or three, named clockwise from the top.
        self::assertSame([
            'all', 'top', 'right', 'bottom', 'left',
            'top-right', 'top-bottom', 'top-left', 'right-bottom', 'right-left', 'bottom-left',
            'top-right-bottom', 'top-right-left', 'top-bottom-left', 'right-bottom-left',
        ], $sides->choices);
        self::assertSame('backdrop', $opacity->group);
        self::assertSame(['100', '90', '80', '70', '60', '50'], $opacity->choices);
        self::assertSame('backdrop', $blur->group);
        self::assertSame(['none', 'sm', 'md', 'lg'], $blur->choices);
        foreach ([$sides, $opacity, $blur] as $def) {
            self::assertFalse($def->responsive, $def->path . ': as the border and the colours are not');
        }
        self::assertSame(['border.width', 'border.style', 'border.sides'], StyleSchema::pathsInGroup('border'));
        self::assertSame(['colors.surface_opacity', 'backdrop.blur'], StyleSchema::pathsInGroup('backdrop'));
        self::assertSame(
            ['colors.surface', 'colors.text', 'colors.border'],
            StyleSchema::pathsInGroup('colors'),
            'a block that declares colours has not thereby declared a backdrop',
        );
    }

    public function testTheTabStripsCornersMirrorTheBlocksOwn(): void
    {
        // Same kind, domain and responsiveness as `radius`, so the Style tab draws the same
        // control and a theme's radius tokens mean the same thing on the bar, the tab and the panel.
        $radius = StyleSchema::property('radius');
        foreach (['tabs.bar_radius', 'tabs.tab_radius'] as $path) {
            $def = StyleSchema::property($path);
            self::assertNotNull($def, $path);
            self::assertSame('tabs', $def->group);
            self::assertSame($radius?->tokenDomain, $def->tokenDomain);
            self::assertSame($radius?->responsive, $def->responsive);
        }
        self::assertSame(['tabs.bar_radius', 'tabs.tab_radius'], StyleSchema::pathsInGroup('tabs'));
    }

    public function testALogosBlocksLogoHeightIsItsOwnGroupAndVariesByScreen(): void
    {
        $def = StyleSchema::property('logos.height');
        self::assertNotNull($def);
        self::assertSame('logos', $def->group);
        self::assertSame([ValueKind::Choice, ValueKind::Reset], $def->kinds);
        self::assertTrue($def->responsive, 'a strip of logos may be smaller on a phone');
        self::assertSame(['sm', 'md', 'lg', 'xl'], $def->choices);
        $width = StyleSchema::property('logos.max_width');
        self::assertNotNull($width);
        self::assertSame('logos', $width->group);
        self::assertSame([ValueKind::Choice, ValueKind::Reset], $width->kinds);
        self::assertTrue($width->responsive);
        self::assertSame(['sm', 'md', 'lg', 'xl'], $width->choices);
        self::assertSame(['logos.height', 'logos.max_width'], StyleSchema::pathsInGroup('logos'));
    }

    public function testFontStyleIsATypographyChoiceSetOnceForEveryWidth(): void
    {
        $def = StyleSchema::property('typography.style');
        self::assertNotNull($def);
        self::assertSame('typography', $def->group);
        self::assertSame([ValueKind::Choice, ValueKind::Reset], $def->kinds);
        self::assertFalse($def->responsive);
        self::assertSame(['normal', 'italic'], $def->choices);
        self::assertContains('typography.style', StyleSchema::pathsInGroup('typography'));
    }

    public function testTheFooterDividerIsItsOwnGroup(): void
    {
        self::assertSame(
            ['footer.divider_color', 'footer.divider_width', 'footer.divider_style'],
            StyleSchema::pathsInGroup('footer'),
        );
        $colour = StyleSchema::property('footer.divider_color');
        self::assertSame([ValueKind::Token, ValueKind::Reset], $colour?->kinds);
        self::assertSame('color', $colour?->tokenDomain);
        self::assertSame(['none', 'thin', 'medium', 'thick'], StyleSchema::property('footer.divider_width')?->choices);
        self::assertSame(['solid', 'dashed', 'dotted'], StyleSchema::property('footer.divider_style')?->choices);
        foreach (StyleSchema::pathsInGroup('footer') as $path) {
            self::assertFalse(StyleSchema::property($path)?->responsive, $path);
        }
    }

    public function testTheMarkerPropertiesMirrorTheCardsOwn(): void
    {
        // Same kinds, domains and responsiveness as the properties they sit beside, so the Style
        // tab draws the same controls and a theme's radius and shadow tokens mean the same thing.
        $radius = StyleSchema::property('marker.radius');
        $shadow = StyleSchema::property('marker.shadow');
        self::assertNotNull($radius);
        self::assertNotNull($shadow);

        self::assertSame('marker', $radius->group);
        self::assertSame('marker', $shadow->group);
        self::assertSame(StyleSchema::property('radius')?->tokenDomain, $radius->tokenDomain);
        self::assertSame(StyleSchema::property('shadow')?->tokenDomain, $shadow->tokenDomain);
        self::assertSame(StyleSchema::property('radius')?->responsive, $radius->responsive);
        self::assertSame(StyleSchema::property('shadow')?->responsive, $shadow->responsive);
        // Settings version 16 adds the marker's colour, background and size to the group, and 20 its
        // padding, on the spacing scale like the gap beside it.
        self::assertSame(
            ['marker.radius', 'marker.shadow', 'marker.color', 'marker.background', 'marker.size', 'marker.padding'],
            StyleSchema::pathsInGroup('marker'),
        );
        self::assertSame(
            StyleSchema::property('feature.gap')?->tokenDomain,
            StyleSchema::property('marker.padding')?->tokenDomain,
        );
        self::assertTrue(StyleSchema::property('marker.padding')?->responsive);
    }

    public function testAnItemsOrderAndPushAreChoicesForEachScreenSize(): void
    {
        // An item moves to the front or the back of its row at one size and not another — a
        // header's menu button before the logo on phones only — and the row's free space goes before
        // it, after it, on both sides or neither.
        $order = StyleSchema::property('layout.order');
        $push = StyleSchema::property('layout.push');
        self::assertNotNull($order);
        self::assertNotNull($push);
        self::assertSame(['first', 'default', 'last'], $order->choices);
        self::assertSame(['none', 'before', 'after', 'both'], $push->choices);
        foreach ([$order, $push] as $def) {
            self::assertSame('layout.item', $def->group);
            self::assertTrue($def->responsive);
            self::assertTrue($def->accepts(ValueKind::Choice));
            self::assertTrue($def->accepts(ValueKind::Reset));
        }
    }

    public function testAMenuButtonsSizeIsOneChoiceForEveryWidth(): void
    {
        // The button only shows on phones, so one size serves every width.
        $size = StyleSchema::property('menu_button.size');
        self::assertNotNull($size);
        self::assertSame('menu_button', $size->group);
        self::assertSame(['sm', 'md', 'lg'], $size->choices);
        self::assertFalse($size->responsive);
        self::assertSame(['menu_button.size'], StyleSchema::pathsInGroup('menu_button'));
    }

    public function testAnOverlayIsAToneAndAnOpacityPerWidth(): void
    {
        // On a phone the text over a photo needs the overlay; on a wide screen it may not.
        $tone = StyleSchema::property('overlay.tone');
        $opacity = StyleSchema::property('overlay.opacity');
        self::assertNotNull($tone);
        self::assertNotNull($opacity);
        self::assertSame(['none', 'light', 'dark', 'color'], $tone->choices);
        self::assertSame(['25', '50', '75'], $opacity->choices);
        self::assertTrue($tone->responsive);
        self::assertTrue($opacity->responsive);
        self::assertSame(
            [
                'overlay.tone', 'overlay.opacity', 'overlay.color',
                'overlay.fade', 'overlay.direction', 'overlay.fade_end',
                'overlay.to', 'overlay.to_opacity', 'overlay.fade_start',
            ],
            StyleSchema::pathsInGroup('overlay'),
        );
    }

    public function testAnOverlaysColourIsOneColourFromThePalette(): void
    {
        // Overlay set to Colour takes it; any colour, Brand colours included, one for every width.
        $color = StyleSchema::property('overlay.color');
        self::assertNotNull($color);
        self::assertSame('color', $color->tokenDomain);
        self::assertFalse($color->responsive);
    }

    public function testCapabilitiesRejectUnknownPaths(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('unknown style capability "colors.glow"');
        StyleCapabilities::fromDeclaration(['colors.glow']);
    }

    public function testTheVocabularyIsTheBaseline(): void
    {
        self::assertSame(1, Vocabulary::VERSION);
        self::assertTrue(Vocabulary::isBaseline('spacing.lg'));
        self::assertTrue(Vocabulary::isBaseline('color.accent-contrast'));
        self::assertTrue(Vocabulary::isBaseline('typography.size.3xl'));
        self::assertFalse(Vocabulary::isBaseline('spacing.hero'));
        self::assertSame('spacing', Vocabulary::domain('spacing.lg'));
        self::assertSame('typography.size', Vocabulary::domain('typography.size.md'));
        self::assertSame(
            ['none', 'xs', 'sm', 'md', 'lg', 'xl', '2xl', '3xl'],
            Vocabulary::names('spacing'),
        );
        self::assertSame(['narrow', 'content', 'container', 'full'], Vocabulary::names('width'));
        self::assertSame(['none', 'sm', 'md', 'lg', 'full'], Vocabulary::names('radius'));
        self::assertSame(
            [
                'background', 'surface', 'surface-2', 'text', 'muted', 'line', 'accent', 'accent-contrast',
                'transparent', 'white', 'black',
            ],
            Vocabulary::names('color'),
        );
        self::assertSame(['none', 'xs', 'sm', 'md', 'lg', 'xl'], Vocabulary::names('shadow'));
        self::assertSame(['xs', 'sm', 'md', 'lg', 'xl', '2xl', '3xl'], Vocabulary::names('typography.size'));
        self::assertCount(8 + 4 + 5 + 11 + 6 + 7, Vocabulary::all());
    }

    public function testHoverPathsMirrorTheirRestingPaths(): void
    {
        foreach (StyleSchema::HOVER as $hover => $resting) {
            $def = StyleSchema::property($hover);
            $base = StyleSchema::property($resting);
            self::assertNotNull($def, $hover);
            self::assertNotNull($base, $resting);
            self::assertSame('hover', $def->group);
            self::assertFalse($def->responsive, "{$hover}: one value for every width");
            self::assertSame($base->kinds, $def->kinds, $hover);
            self::assertSame($base->tokenDomain, $def->tokenDomain, $hover);
            self::assertSame($base->choices, $def->choices, $hover);
            self::assertSame($resting, StyleSchema::restingPathOf($hover));
        }
        self::assertNull(StyleSchema::restingPathOf('colors.text'));
        // The `hover` group is exactly HOVER, each path its resting path under `hover.` — the admin
        // derives its copy from the schema by this rule.
        $derived = [];
        foreach (StyleSchema::pathsInGroup('hover') as $path) {
            $derived[$path] = substr($path, strlen('hover.'));
        }
        self::assertSame(StyleSchema::HOVER, $derived);
    }

    public function testHoverAloneExpandsToNothing(): void
    {
        self::assertSame([], StyleCapabilities::fromDeclaration(['hover'])->paths());
        // Declaration order is kept here; the published form is schema-ordered (StyleTargets::stylePaths).
        self::assertSame(
            ['hover.colors.text', 'colors.text'],
            StyleCapabilities::fromDeclaration(['hover', 'colors.text'])->paths(),
        );
        self::assertSame(
            ['colors.text'],
            StyleCapabilities::fromDeclaration(['hover.colors.surface', 'colors.text'])->paths(),
        );
    }

    public function testOrderedIsTableOrder(): void
    {
        self::assertSame(
            ['colors.text', 'opacity', 'hover.colors.text'],
            StyleSchema::ordered(['hover.colors.text', 'opacity', 'colors.text']),
        );
    }

    public function testAFeaturesMarkerAndGapAreTheirOwnPaths(): void
    {
        $shape = static function (string $path): array {
            $def = StyleSchema::property($path);
            return [$def?->group, $def?->tokenDomain, $def?->responsive];
        };
        self::assertSame(['marker', 'color', false], $shape('marker.color'));
        self::assertSame(['marker', 'color', false], $shape('marker.background'));
        self::assertSame(['marker', 'typography.size', true], $shape('marker.size'));
        self::assertSame(['feature', 'spacing', true], $shape('feature.gap'));
    }

    public function testAFeaturesAlignmentIsAResponsiveChoiceOfThree(): void
    {
        $def = StyleSchema::property('feature.align');
        self::assertSame('feature', $def?->group);
        self::assertTrue($def->responsive);
        self::assertSame(['start', 'center', 'end'], $def->choices);
        self::assertSame(['feature.gap', 'feature.align'], StyleSchema::pathsInGroup('feature'));
    }

    public function testBrandColoursAreAFamilyNotAList(): void
    {
        self::assertNotContains('brand-1', Vocabulary::names('color'));
        self::assertTrue(Vocabulary::isBaseline('color.brand-12'));
        self::assertTrue(Vocabulary::isBaseline('color.brand-12-contrast'));
        self::assertFalse(Vocabulary::isBaseline('color.brand-0'));
        self::assertFalse(Vocabulary::isBaseline('spacing.brand-1'));
        self::assertSame('var(--brand-12)', Vocabulary::siteControlled('color.brand-12'));
        self::assertSame('var(--brand-12-ink)', Vocabulary::siteControlled('color.brand-12-contrast'));
        self::assertNull(Vocabulary::siteControlled('color.accent'));
    }
}
