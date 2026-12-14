<?php

declare(strict_types=1);

namespace Thallo\Render\Templates;

use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Loader\ArrayLoader;
use Twig\Source;
use Twig\Token;
use Twig\TokenStream;

/**
 * How large and how deep a template may be, to be read by a check at all. Twig turns a template into
 * a tree and goes down it call by call, so one that is deep enough ends the PHP process, and one with
 * enough in it takes all its memory, and nothing can catch either. So this only goes through Twig's
 * tokens, one after another, before anything else reads the template.
 *
 * It is asked about a template that is being checked, uploaded or saved, and never about one that the
 * site is drawing: a theme that is there already, or an edit saved before, goes on as it was.
 */
final class TemplateLimits
{
    public const MAX_BYTES = 512 * 1024;

    /** The most bytes of all of a theme's templates together. */
    public const MAX_THEME_BYTES = 5 * 1024 * 1024;

    /** The most tags inside each other, and the most steps of one expression, `a ~ b` being one. */
    public const MAX_DEPTH = 500;

    /**
     * The most names, values and signs in all tags. Twig needs up to 2.5 KB of memory for each, so this
     * stays within the 256 MB many servers give PHP. What Twig copies counts as often as it has it. The
     * default theme's templates, the densest there are, come to 64,000 in 400 KB.
     */
    public const MAX_PARTS = 80_000;

    /** The longest name. PHP has that of a block again in the name of each value set in it. */
    private const MAX_NAME = 500;

    /** The most `{{`, or any other opening sign, for Twig to make a list of. */
    private const MAX_SIGNS = 100_000;

    /** The tags that have an end tag; `set` and `block` have a form with none. */
    private const WITH_BODY = [
        'apply', 'autoescape', 'block', 'embed', 'for', 'guard', 'if', 'macro', 'sandbox', 'set', 'with',
    ];

    /** @return list<array{line:int,message:string}> the first limit it is over; empty when none */
    public static function problems(string $source): array
    {
        $problems = self::ofText($source);
        if ($problems !== []) {
            return $problems;
        }
        try {
            return self::ofTokens((new Environment(new ArrayLoader([])))->tokenize(new Source($source, '')));
        } catch (SyntaxError) {
            return []; // and Twig goes no further with it either
        }
    }

    /**
     * What is asked before Twig makes tokens of it.
     *
     * @return list<array{line:int,message:string}>
     */
    public static function ofText(string $source): array
    {
        if (strlen($source) > self::MAX_BYTES) {
            return [self::problem(1, sprintf(
                'The template has %s KB, and may have at most %d KB.',
                number_format((int) ceil(strlen($source) / 1024)),
                self::MAX_BYTES / 1024,
            ))];
        }
        foreach (['{{', '{%', '{#', '(', '['] as $sign) {
            if (substr_count($source, $sign) > self::MAX_SIGNS) {
                return [self::problem(1, sprintf(
                    'The template has "%s" more than %s times.',
                    $sign,
                    number_format(self::MAX_SIGNS),
                ))];
            }
        }
        return [];
    }

    /**
     * What is asked before Twig parses the tokens, which are left as they were.
     *
     * @return list<array{line:int,message:string}>
     */
    public static function ofTokens(TokenStream $tokens): array
    {
        // Each open tag's end. Any other end tag closes nothing here, and Twig refuses it.
        $ends = [];
        $parts = 0;
        $tag = '';
        $inTag = 0;
        $assigns = false;
        $expression = new ExpressionSize();
        for ($i = 0; !($token = $tokens->look($i))->test(Token::EOF_TYPE); $i++) {
            $isTag = $token->test(Token::BLOCK_START_TYPE);
            if ($isTag || $token->test(Token::VAR_START_TYPE)) {
                $expression = new ExpressionSize();
                $tag = $isTag ? null : '';
                $inTag = 0;
                $assigns = false;
            } elseif ($token->test(Token::BLOCK_END_TYPE) || $token->test(Token::VAR_END_TYPE)) {
                $parts += 2 + $expression->parts();
                if ($parts > self::MAX_PARTS) {
                    return [self::problem($token->getLine(), sprintf(
                        'The template has more than %s names, values and signs in its tags. '
                            . 'Split it into several templates.',
                        number_format(self::MAX_PARTS),
                    ))];
                }
                if ($expression->depth() > self::MAX_DEPTH) {
                    return [self::problem($token->getLine(), sprintf(
                        'The template has an expression of more than %d steps. Split it with {%% set %%}.',
                        self::MAX_DEPTH,
                    ))];
                }
                if ($ends !== [] && $tag === end($ends)) {
                    array_pop($ends);
                } elseif (
                    in_array($tag, self::WITH_BODY, true)
                    && !($tag === 'set' && $assigns) && !($tag === 'block' && $inTag > 2)
                    && array_push($ends, 'end' . $tag) > self::MAX_DEPTH
                ) {
                    return [self::problem($token->getLine(), sprintf(
                        'The template has more than %d tags inside each other.',
                        self::MAX_DEPTH,
                    ))];
                }
            } elseif (!$token->test(Token::TEXT_TYPE)) {
                if ($token->test(Token::NAME_TYPE) && strlen((string) $token->getValue()) > self::MAX_NAME) {
                    return [self::problem($token->getLine(), sprintf(
                        'The template has a name of more than %d characters.',
                        self::MAX_NAME,
                    ))];
                }
                $inTag++;
                $tag ??= $token->test(Token::NAME_TYPE) ? (string) $token->getValue() : '';
                $assigns = $assigns || $token->test(Token::OPERATOR_TYPE, '=');
                $expression->add($token);
            }
        }
        return [];
    }

    /**
     * Asked before any of them is read.
     *
     * @param int $bytes of all the templates of a theme
     * @return ?string what is wrong; null when nothing is
     */
    public static function ofTheme(int $bytes): ?string
    {
        return $bytes <= self::MAX_THEME_BYTES ? null : sprintf(
            'The theme has %.1f MB of templates, and may have at most %d MB.',
            ceil($bytes / (1024 * 1024) * 10) / 10,
            self::MAX_THEME_BYTES / (1024 * 1024),
        );
    }

    /** @return array{line:int,message:string} */
    private static function problem(int $line, string $message): array
    {
        return ['line' => max(1, $line), 'message' => $message];
    }
}
