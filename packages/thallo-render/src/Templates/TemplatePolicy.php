<?php

declare(strict_types=1);

namespace Thallo\Render\Templates;

/**
 * The v1 allowlists for DB-authored templates (spec §4) — DATA ONLY. TemplateLinter's
 * AST walk is the enforcement engine; nothing here (and nothing in Twig's sandbox)
 * runs at render time. NOT app-configurable in v1.
 *
 * Node classes: default-deny — EXACT classes only, each reviewed one-by-one (pure
 * data/control flow, no code execution, no I/O, no object reach). There is no
 * namespace-level allow: a new/unreviewed Twig node class is denied even when it
 * lives in a familiar-looking namespace (SpreadUnary, MatchesBinary — preg_match on
 * template-supplied patterns — and HasEvery/HasSomeBinary — arrow-function carriers —
 * are all deliberately absent). Class-string entries that don't exist in the
 * installed Twig are harmless (they never match); completeness is driven by the
 * representative-template test.
 */
final class TemplatePolicy
{
    /**
     * Compiled-cache invalidator: part of every DB template's compile-cache key
     * (db:{theme}:{path}:{version_uuid}:policy:{CACHE_VERSION}). The compile-time lint
     * runs only when a template compiles — without this, a template compiled under an
     * older, looser policy would keep executing after a tightening. BUMP THIS ON EVERY
     * allowlist or enforcement change (tags/filters/functions/tests/node classes/
     * linter rules), one that only allows more as well: that an edit was refused is
     * remembered under this number, and the theme's file is compiled in its place. The next
     * render then recompiles — and re-lints — everything.
     */
    // bumped: form_render joined the function allowlist (form-block spec §4)
    // bumped: runtime_script joined the function allowlist (theme-runtime spec §2.3)
    // bumped: seo_head joined the function allowlist (seo-head spec §3)
    // bumped: font_faces_style joined the function allowlist (default-theme-font spec §3)
    // bumped: shop_wishlist_scope + shop_wishlist_url joined the allowlist (storefront-v1 spec §5)
    // bumped: shop_styles_url joined the function allowlist (head stylesheet link)
    // bumped: admin-contributed-templates spec §3 — shop URL trio + json_script + the eight
    //         render functions the shipped default theme uses (individually reviewed;
    //         media_image gated behind normalizeWidths()), while range()/RangeBinary are denied
    //         to prevent pre-call unbounded allocation. Every shipped template round-trips through the
    //         editor (exception-free lint gate).
    // not bumped at the time, and would be now — vocabulary alignment (admin-contributed-templates task 7, gate-audit
    //         amendment): the exception-free lint gate's dry run (33 failures) found sanctioned
    //         template vocabulary the v17 policy never listed — editable_text/style_hook (already
    //         wired as filters, just missing from FILTERS), and macro/import (constrained below to
    //         the self-import shape by TemplateLinter; every shipped macro user already conforms).
    //         hex_color/numeric_clamp are NEW bounded PHP helpers that replace the two |matches
    //         regex checks blocks/style.twig used directly — MatchesBinary/`matches` stays DENIED
    //         (ReDoS posture); the patterns now live in PHP, bound to one call site each, never in
    //         template source. This widens v17's own vocabulary to match what already shipped.
    //         What was compiled stayed valid, but a refusal was not remembered then; it is now.
    // bumped: block_script joined the allowlist (modern-blocks spec §1 — closed-catalog per-block asset emission)
    // not bumped at the time, and would be now — vocabulary widening (animated-text follow-up, 2026-08-02): br_tokens
    //         joined FILTERS — a bounded PHP helper (same family as hex_color/numeric_clamp)
    //         that turns the literal author-typed tokens <br>/<br/>/<br /> into real breaks
    //         AFTER escaping; no regex, no |raw. The same holds: widening bumps as well.
    // bumped: plan_checkout_url joined the function allowlist (pricing-bridge spec §5.4 —
    //         the pricing_plan block's soft-bound admin-billing deep-link resolver; the
    //         regex re-validation lives in PHP, bound to this one call site, never in
    //         template source, matching the hex_color/numeric_clamp precedent).
    // bumped: layers_stylesheet_url and theme_stylesheet_url joined the function allowlist and
    //         shop_styles_url left it (visual builder spec §2.3 — layered delivery; package
    //         stylesheets ride inside the theme artifact through the contribution registry).
    // bumped: settings_stylesheet_url joined the function allowlist (visual builder spec §2.4 —
    //         the compiled style artifact is linked after the theme artifact).
    // bumped: style_classes, style_attrs and token_class joined the function allowlist (visual
    //         builder spec §2.5 — style targets).
    // bumped: hex_color and style_hook left the filter allowlist (visual builder spec §7.2 —
    //         no template emits an inline colour or a class hook any more).
    // bumped: slot_attrs + is_canvas joined the function allowlist (visual builder spec §5.4)
    // bumped: markdown, markdown_toc and entry_tree joined the function allowlist (website plan,
    //         phase 2c — a docs page renders its Markdown body, contents and section sidebar).
    // bumped: search_enabled joined the function allowlist (a theme offers a search box only
    //         where the search capability is on).
    // bumped: media_text joined the function allowlist (an Image block falls back on the file's
    //         alt text and caption from the media library).
    // bumped: map_embed joined the function allowlist (the map block: a Google map built from a
    //         place, or Google's own embed link once it proves to be one).
    // bumped: layout_blocks, entry_slot and neighbours joined the function allowlist (type
    //         layouts spec §2 — the layout frame, the entry_content slot, the previous/next pair).
    // bumped: search_scope_state joined the function allowlist (the Search block asks whether its
    //         scope can be searched now — search block spec §3.1).
    // bumped: fonts_stylesheet_url joined the function allowlist (block typeface spec §3.4 — the
    //         workspace's fonts stylesheet is linked after the compiled style artifact).
    // bumped: parent_style_classes joined the function allowlist (a Social link draws its parent
    //         Social links block's Icon section — a part declared `children: true`).
    // bumped: style_element joined the function allowlist (custom style values spec §3.4 — an
    //         element's classes and custom-length variables written together).
    // bumped: the sort filter takes no argument any more (FILTERS_WITHOUT_ARGUMENT below).
    public const CACHE_VERSION = 34;

    public const TAGS = ['if', 'for', 'set', 'block', 'extends', 'include', 'verbatim', 'macro', 'import'];

    public const FILTERS = [
        'abs', 'batch', 'br_tokens', 'capitalize', 'column', 'date', 'date_modify', 'default',
        'editable_text', 'escape', 'e', 'first', 'format', 'join', 'json_encode',
        'keys', 'last', 'length', 'lower', 'merge', 'nl2br', 'number_format', 'numeric_clamp',
        'replace', 'reverse', 'round', 'safe_html', 'safe_url', 'slice', 'sort', 'split',
        'striptags', 'title', 'trim', 'upper', 'url_encode',
    ];

    /**
     * Allowed only as they stand: the argument they can take is a function to call, and what a
     * template may call is this policy's to say. Arrow functions stay out for the same reason.
     *
     * @var list<string>
     */
    public const FILTERS_WITHOUT_ARGUMENT = ['sort'];

    public const FUNCTIONS = [
        'menu', 'path', 'asset', 'facets', 'blocks', 'media', 'site_logo', 'site_logo_image', 'video_embed', 'icon',
        'region_blocks', 'region_settings', 'region_style_classes', 'site_favicon', 'custom_css', 'form_render',
        'runtime_script', 'seo_head', 'font_faces_style',
        'shop_wishlist_scope', 'shop_wishlist_url', 'search_scope_state', 'layers_stylesheet_url', 'product_grid',
        'theme_stylesheet_url',
        'settings_stylesheet_url', 'fonts_stylesheet_url', 'style_classes', 'style_attrs', 'style_element',
        'token_class', 'slot_attrs',
        'parent_style_classes',
        'is_canvas',
        'canvas_scope', 'region_stage', 'region_slot_attrs',
        'shop_product_url', 'shop_block_product_label', 'shop_category_url', 'shop_index_url',
        'json_script', 'block_script', 'map_embed',
        'entries', 'entry_tree', 'layout_blocks', 'entry_slot', 'loop_cards', 'neighbours',
        'markdown', 'markdown_toc', 'search_enabled',
        'is_preview', 'media_image', 'media_text', 'claim_priority_image',
        'color_mode_enabled', 'color_mode_script', 'theme_colors_style', 'theme_style_scope',
        'include', 'parent', 'block', 'cycle', 'date', 'min', 'max', 'plan_checkout_url',
    ];

    public const TESTS = [
        'defined', 'empty', 'even', 'iterable', 'null', 'odd', 'true',
        'same as', 'divisible by', 'sequence', 'mapping',
    ];

    /**
     * EXACT node classes known safe — enumerated from the installed Twig 3.27, extended for 3.28 and 3.29–3.31 below
     * (vendor/twig/twig/src/Node), reviewed individually. NO namespace-level allow.
     *
     * Deliberately absent (each is a decision, not an oversight):
     *   - Expression\Unary\SpreadUnary            — `...` spread; not needed in v1
     *   - Expression\Binary\MatchesBinary         — preg_match on template patterns (ReDoS)
     *   - Expression\Binary\HasEveryBinary/HasSomeBinary — arrow-function carriers
     *   - Expression\Binary\SetBinary + *DestructuringSetBinary — set internals beyond plain assignment
     *   - Expression\ArrowFunctionExpression      — how map/filter/reduce stay out
     *   - MethodCallExpression, InlinePrint, VariadicExpression, ListExpression,
     *     Test\ConstantTest, Filter\RawFilter
     *   - Test\SameAsTrueTest/SameAsFalseTest     — Twig 3.32's `is true` / `is false`: a theme
     *     using them would not compile on a site still on Twig 3.31; `is same as(true)` says it
     *
     * Every node class of the installed Twig is either here or named as refused in
     * TemplatePolicyTest, so a Twig release that adds one fails that test instead of a
     * fresh install refusing templates: Twig 3.32 wrapped every `??` in a new class.
     *
     * Gate-audit amendment (admin-contributed-templates task 7): ForElseNode (`{% for %}
     * … {% else %}`), ImportNode, MacroNode and Expression\MacroReferenceExpression joined
     * the allowlist — all pure control-flow/declaration, no code execution, no I/O, no
     * object reach. ImportNode is further constrained by TemplateLinter to the self-import
     * shape (`{% import _self as x %}`) only; every shipped macro user (navigation.twig,
     * blog_posts.twig, pricing_table.twig, container.twig) already conforms.
     *
     * @var list<class-string|string>
     */
    public const NODE_CLASSES = [
        \Twig\Node\ModuleNode::class,
        \Twig\Node\BodyNode::class,
        \Twig\Node\Node::class,
        // Twig 3.28: a childless, attributeless structural marker ("has global
        // side effects but does not generate template code") — reviewed. The
        // constructs it carries are policed individually by their own nodes/tags
        // (most remain denied; macro/import are now sanctioned — see above).
        \Twig\Node\ConfigNode::class,
        \Twig\Node\Nodes::class,
        \Twig\Node\TextNode::class,
        \Twig\Node\PrintNode::class,
        \Twig\Node\SetNode::class,
        \Twig\Node\IfNode::class,
        \Twig\Node\ForNode::class,
        \Twig\Node\ForLoopNode::class,
        \Twig\Node\ForElseNode::class,
        \Twig\Node\BlockNode::class,
        \Twig\Node\BlockReferenceNode::class,
        \Twig\Node\IncludeNode::class,
        \Twig\Node\EmptyNode::class,
        \Twig\Node\CaptureNode::class,
        \Twig\Node\ImportNode::class,
        \Twig\Node\MacroNode::class,
        // Twig 3.29 moved macros into a per-template registry: MacrosNode holds the template's
        // MacroNodes (it accepts nothing else), and MacroDeclarationNode is the childless
        // ConfigNode marking where a macro was declared in the body. Both reviewed; no new
        // construct, only a new home for the macros already sanctioned above.
        \Twig\Node\MacrosNode::class,
        \Twig\Node\MacroDeclarationNode::class,
        // Expressions (top level)
        \Twig\Node\Expression\ConstantExpression::class,
        \Twig\Node\Expression\ArrayExpression::class,
        \Twig\Node\Expression\GetAttrExpression::class,
        \Twig\Node\Expression\FilterExpression::class,
        \Twig\Node\Expression\FunctionExpression::class,
        \Twig\Node\Expression\TestExpression::class,
        \Twig\Node\Expression\ConditionalExpression::class,
        \Twig\Node\Expression\NullCoalesceExpression::class,
        // Twig 3.32+: what `a ?? b` holds its left side in, so that it is read once. Twig makes it
        // itself; the expression it holds is still a child node, and is checked like any other.
        // Named as a string: Twig below 3.32 has no such class.
        'Twig\Node\Expression\CoalescedValueExpression',
        \Twig\Node\Expression\ParentExpression::class,
        \Twig\Node\Expression\BlockReferenceExpression::class,
        \Twig\Node\Expression\EmptyExpression::class,
        // Macro call (m.foo(...) after {% import _self as m %}) — TemplateLinter pins
        // the ONLY sanctioned import shape, so 'template' is always a self-reference.
        \Twig\Node\Expression\MacroReferenceExpression::class,
        // Variables
        \Twig\Node\Expression\Variable\ContextVariable::class,
        \Twig\Node\Expression\Variable\AssignContextVariable::class,
        \Twig\Node\Expression\Variable\LocalVariable::class,
        \Twig\Node\Expression\Variable\TemplateVariable::class,
        \Twig\Node\Expression\Variable\AssignTemplateVariable::class,
        // Twig 3.29's replacements for the two above, for the `{% import _self as m %}` alias.
        \Twig\Node\Expression\Variable\MacroVariable::class,
        \Twig\Node\Expression\Variable\AssignMacroVariable::class,
        // Unary (NO SpreadUnary)
        \Twig\Node\Expression\Unary\NegUnary::class,
        \Twig\Node\Expression\Unary\NotUnary::class,
        \Twig\Node\Expression\Unary\PosUnary::class,
        \Twig\Node\Expression\Unary\StringCastUnary::class,
        // Binary (NO Matches/HasEvery/HasSome/Set*/destructuring)
        \Twig\Node\Expression\Binary\AddBinary::class,
        \Twig\Node\Expression\Binary\AndBinary::class,
        \Twig\Node\Expression\Binary\BitwiseAndBinary::class,
        \Twig\Node\Expression\Binary\BitwiseOrBinary::class,
        \Twig\Node\Expression\Binary\BitwiseXorBinary::class,
        \Twig\Node\Expression\Binary\ConcatBinary::class,
        \Twig\Node\Expression\Binary\DivBinary::class,
        \Twig\Node\Expression\Binary\ElvisBinary::class,
        \Twig\Node\Expression\Binary\EndsWithBinary::class,
        \Twig\Node\Expression\Binary\EqualBinary::class,
        \Twig\Node\Expression\Binary\FloorDivBinary::class,
        \Twig\Node\Expression\Binary\GreaterBinary::class,
        \Twig\Node\Expression\Binary\GreaterEqualBinary::class,
        \Twig\Node\Expression\Binary\InBinary::class,
        \Twig\Node\Expression\Binary\LessBinary::class,
        \Twig\Node\Expression\Binary\LessEqualBinary::class,
        \Twig\Node\Expression\Binary\ModBinary::class,
        \Twig\Node\Expression\Binary\MulBinary::class,
        \Twig\Node\Expression\Binary\NotEqualBinary::class,
        \Twig\Node\Expression\Binary\NotInBinary::class,
        \Twig\Node\Expression\Binary\NotSameAsBinary::class,
        \Twig\Node\Expression\Binary\NullCoalesceBinary::class,
        \Twig\Node\Expression\Binary\OrBinary::class,
        \Twig\Node\Expression\Binary\PowerBinary::class,
        \Twig\Node\Expression\Binary\SameAsBinary::class,
        \Twig\Node\Expression\Binary\SpaceshipBinary::class,
        \Twig\Node\Expression\Binary\StartsWithBinary::class,
        \Twig\Node\Expression\Binary\SubBinary::class,
        \Twig\Node\Expression\Binary\XorBinary::class,
        // Tests (NO ConstantTest)
        \Twig\Node\Expression\Test\DefinedTest::class,
        \Twig\Node\Expression\Test\DivisiblebyTest::class,
        \Twig\Node\Expression\Test\EvenTest::class,
        \Twig\Node\Expression\Test\NullTest::class,
        \Twig\Node\Expression\Test\OddTest::class,
        \Twig\Node\Expression\Test\SameasTest::class,
        // Twig core implicitly wraps any `{% if expr %}` / `expr ? a : b` condition that
        // isn't already statically known boolean (e.g. a bare function call) in this node
        // (admin-contributed-templates spec §3 — is_preview()/color_mode_enabled()/
        // claim_priority_image() used as bare conditions by the shipped default theme).
        // Pure boolean coercion (with a Markup->string cast) — no code execution, no I/O.
        \Twig\Node\Expression\Test\TrueTest::class,
        // Twig 3.29–3.31: the node class of the `iterable`, `sequence` and `mapping` tests (all in
        // TESTS). A TestExpression subclass, so TemplateLinter still checks the test's name.
        \Twig\Node\Expression\Test\NonStringCoercingInputTest::class,
        // Filters (NO RawFilter)
        \Twig\Node\Expression\Filter\DefaultFilter::class,
        // Twig 3.29–3.31: the node class of `escape`/`e`, including the autoescape Twig adds to every
        // print. A FilterExpression subclass, so TemplateLinter still checks the filter's name.
        \Twig\Node\Expression\Filter\EscapeFilter::class,
        // Ternary
        \Twig\Node\Expression\Ternary\ConditionalTernary::class,
    ];

    public static function isAllowedNodeClass(string $class): bool
    {
        return in_array($class, self::NODE_CLASSES, true);
    }

    /**
     * CLOSED two-template policy (gate-audit ruling, admin-contributed-templates task
     * 7c) — NOT a general exception mechanism. Both paths use vocabulary that will
     * never pass the compile-time lint above by design (raw output, non-constant
     * include), so instead of advertising Save in the admin editor and 422ing on
     * every attempt, TemplatesAdminController marks exactly these two rows read-only
     * with the reason below. Adding another entry here requires a spec amendment —
     * this is a pin, not a pattern to extend ad hoc. The pin is by PATH: whichever
     * origin (pack default, app theme, package contribution) resolves at that exact
     * path, the row stays read-only.
     *
     * @var array<string,string> path => human-readable reason shown in the admin
     */
    public const DISK_ONLY_TEMPLATES = [
        'blocks/html.twig' => 'Raw-HTML escape hatch — |raw by design; disk-only.',
        'blocks/shortcode.twig' => 'Dynamic shortcode dispatch — non-constant include by design; disk-only.',
    ];
}
