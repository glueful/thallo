<?php

declare(strict_types=1);

namespace Thallo\Render\Templates;

use Twig\Token;

/**
 * How much Twig makes of one expression, from its tokens in order: how many parts, and how many of
 * them deep. Never less than it is, and close to it for an ordinary one.
 *
 * Twig copies what stands before `??`, `?:` and `|default`, and what is in the brackets of `|default`,
 * with every copy in it, so a few of those inside each other are more than a server holds. Each copy
 * is counted.
 */
final class ExpressionSize
{
    /** How often Twig has what stands before one of these, or takes the memory for as many. */
    private const COPIES = ['??' => 4, '?:' => 3];

    /** The same, for what is in the brackets of `|default(…)`. */
    private const DEFAULT_COPIES = 3;

    /**
     * What `a[b]` counts on top of its parts: PHP has two variables for each in the compiled template, and
     * takes longer over each the more there are.
     */
    private const KEY = 4;

    /** Beyond any limit, and far from where an integer ends. */
    private const MOST = 1 << 40;

    /**
     * For each open bracket, and the expression itself:
     *   - `done`: parts up to the last comma or `?:`, and `deepest`, the deepest of them.
     *   - `left`: parts since then, up to the last operator; `steps`, the operators; `below`, how deep
     *     what they join is.
     *   - `last`: parts of what is being read, and `lastDepth`.
     *   - `copies`: how often Twig has what is in the bracket.
     *
     * @var non-empty-list<array{
     *   done:int, deepest:int, left:int, steps:int, below:int, last:int, lastDepth:int, copies:int
     * }>
     */
    private array $open = [self::NOTHING];

    private const NOTHING = [
        'done' => 0, 'deepest' => 0, 'left' => 0, 'steps' => 0, 'below' => 0, 'last' => 0, 'lastDepth' => 0,
        'copies' => 1,
    ];

    private string $before = '';

    public function add(Token $token): void
    {
        $sign = match (true) {
            $token->test(Token::OPERATOR_TYPE), $token->test(Token::PUNCTUATION_TYPE) => (string) $token->getValue(),
            $token->test(Token::INTERPOLATION_START_TYPE) => '#{',
            $token->test(Token::INTERPOLATION_END_TYPE) => '}',
            default => '',
        };
        $at = &$this->open[count($this->open) - 1];
        if (in_array($sign, ['(', '[', '{', '#{'], true)) {
            $at['steps'] += $sign === '#{' ? 1 : 0; // a string joins what is in it
            $at['last'] += $sign === '[' && $at['last'] > 0 ? self::KEY : 0;
            $copies = $sign === '(' && $this->before === '|default' ? self::DEFAULT_COPIES : 1;
            $this->open[] = ['copies' => $copies] + self::NOTHING;
        } elseif (in_array($sign, [')', ']', '}'], true)) {
            $parts = $at['copies'] * $this->parts();
            $depth = $this->depth();
            if (count($this->open) > 1) {
                array_pop($this->open);
            }
            $at = &$this->open[count($this->open) - 1];
            $at['last'] = min(self::MOST, $at['last'] + $parts + 1);
            $at['lastDepth'] = max($at['lastDepth'], $depth) + 1;
        } elseif (in_array($sign, ['.', '|', '?.'], true)) {
            $at['last']++;
            $at['lastDepth']++;
        } elseif ($sign === ',') {
            $at = ['done' => $this->parts(), 'deepest' => $this->depth(), 'copies' => $at['copies']] + self::NOTHING;
        } elseif ($sign !== '') {
            $copies = self::COPIES[$sign] ?? 1;
            if ($sign === '?:') {
                $at['done'] = min(self::MOST, $at['done'] + $copies * ($at['left'] + $at['last']));
                $at['left'] = 0;
            } else {
                $at['left'] = min(self::MOST, $at['left'] + $copies * $at['last']);
            }
            $at['left'] += $sign === '??' ? 2 : 1;
            $at['steps']++;
            $at['below'] = max($at['below'], $at['lastDepth']);
            $at['last'] = $at['lastDepth'] = 0;
        } elseif ($this->before === '|' && $token->getValue() === 'default') {
            $at['last'] = min(self::MOST, 2 * $at['last'] + 2);
            $sign = '|default';
        } else {
            $at['last']++;
        }
        $this->before = $sign;
    }

    /** Of what is read since the last bracket that is still open. */
    public function parts(): int
    {
        $at = $this->open[count($this->open) - 1];
        return min(self::MOST, $at['done'] + $at['left'] + $at['last']);
    }

    /** As {@see parts()}. */
    public function depth(): int
    {
        $at = $this->open[count($this->open) - 1];
        return max($at['deepest'], $at['steps'] + max($at['below'], $at['lastDepth']));
    }
}
