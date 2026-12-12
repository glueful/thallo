<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Check;

/**
 * The rules and declarations of a stylesheet as a browser reads them, in order and one at a time, so
 * a large one needs no more memory than itself. Every rule that opens has an `end`, except those
 * still open when the stylesheet is over, which a browser closes for it.
 *
 * It is read as the site delivers it, inside `@layer theme { }`: the first closing brace too many
 * ends that layer, and any after it spoil the rule they stand before.
 *
 * A semicolon ends what stands before it only in a rule or `@scope`, where there may be a
 * declaration. Elsewhere it is part of the next rule's selector and spoils it, and `--x:` starts a
 * rule too, which a browser drops with its block.
 *
 * Only the shape is read. Whether a browser knows the property, the value or the selector is for the
 * caller, and what has the shape of neither a rule nor a declaration is passed over.
 *
 * Each part:
 *   - `line`: where it starts.
 *   - `name`: a declaration's property or an at-rule's keyword, escapes read, in lower case. A custom
 *     property (`--x`) keeps its case.
 *   - `from`, `length`: in the stylesheet, a rule's selector, an at-rule's condition, or a
 *     declaration's value without its `!important`.
 *   - `opens`: whether rules and declarations follow, up to the part's `end`.
 *   - `valid`: false when its brackets, strings or braces make a browser drop it.
 *
 * @phpstan-type CssPart array{
 *   kind:'rule'|'at-rule'|'declaration'|'end', line:int, name:string, from:int, length:int,
 *   opens:bool, important:bool, valid:bool
 * }
 */
final class CssReader
{
    /** At-rules that hold rules like any other; a declaration straight in one is its rule's. */
    public const GROUPS = ['media', 'supports', 'layer', 'container', 'scope', 'starting-style'];

    private const CLOSES = ['(' => ')', 'function' => ')', '[' => ']', '{' => '}'];

    private readonly CssTokens $token;
    private int $line = 1;
    private int $counted = 0;
    private int $depth = 0;
    private bool $layerEnded = false;

    /** For each open block, `1` where there may be declarations, and `0` where only rules. */
    private string $holds = '0';

    /**
     * The closing brackets still to come, innermost last, and how many. Written in place, because a
     * file of nothing but brackets is as deep as it is long.
     */
    private string $closers = '';
    private int $level = 0;

    /** What is being read: a rule or a declaration, up to the brace or semicolon that tells. */
    private string $shape;
    private string $name;
    private int $start;
    private int $text;
    private int $last;
    private int $bang;
    private bool $important;
    private bool $valid;

    private function __construct(private readonly string $css)
    {
        $this->token = new CssTokens($css);
        $this->startOver();
    }

    /** @return \Generator<int, CssPart> */
    public static function read(string $css): \Generator
    {
        return (new self($css))->parts();
    }

    /** @return \Generator<int, CssPart> */
    private function parts(): \Generator
    {
        while ($this->token->next()) {
            $type = $this->token->type;
            if ($type === 'space') {
                continue;
            }
            $inRule = $this->inRule();
            if ($this->level === 0 && $type === '{' && !($inRule && $this->isCustomProperty())) {
                $part = $this->opening();
                yield $part;
                $onlyRules = !$inRule && $part['kind'] === 'at-rule' && $part['name'] !== 'scope'
                    && in_array($part['name'], self::GROUPS, true);
                $this->holds[++$this->depth] = $onlyRules ? '0' : '1';
                $this->startOver();
            } elseif ($type === 'mark' && $this->start < 0 && $this->isBare()) {
                continue;
            } elseif (
                $this->level === 0
                && (($type === ';' && ($inRule || $this->shape === 'at-rule')) || ($type === '}' && !$this->isBare()))
            ) {
                yield from $this->statement();
                $this->startOver();
                if ($type === '}' && $this->depth > 0) {
                    $this->depth--;
                    yield $this->part('end', $this->token->from, $this->token->from, $this->token->from);
                } elseif ($type === '}') {
                    $this->layerEnded = true;
                }
            } else {
                $this->add($type);
            }
        }
        yield from $this->statement();
    }

    private function startOver(): void
    {
        $this->shape = $this->name = '';
        $this->start = $this->text = $this->last = $this->bang = -1;
        $this->important = false;
        $this->valid = true;
    }

    private function add(string $type): void
    {
        $from = $this->token->from;
        $to = $this->token->to;
        if ($this->level > 0) {
            if ($type === $this->closers[$this->level - 1]) {
                $this->level--;
            } elseif (isset(self::CLOSES[$type])) {
                $this->closers[$this->level++] = self::CLOSES[$type];
            }
            $this->valid = $this->valid && $type !== 'bad';
            $this->last = $to;
            return;
        }
        if ($this->start < 0) {
            $this->start = $from;
            $this->shape = match ($type) {
                'at' => 'at-rule',
                'ident' => 'name',
                default => 'other',
            };
            if ($this->shape !== 'other') {
                $name = $this->token->name();
                $this->name = str_starts_with($name, '--') ? $name : strtolower($name);
            }
        } elseif ($this->shape === 'name') {
            $this->shape = $type === ':' ? 'declaration' : 'other';
        } else {
            $this->text = $this->text < 0 ? $from : $this->text;
            if ($this->bang >= 0) {
                $important = !$this->important && $type === 'ident'
                    && strtolower($this->token->name()) === 'important';
                $this->valid = $this->valid && $important;
                $this->important = $important;
            } elseif ($type === 'delim' && $this->css[$from] === '!') {
                $this->bang = $this->last;
            }
        }
        if (isset(self::CLOSES[$type])) {
            $this->closers[$this->level++] = self::CLOSES[$type];
        }
        $this->valid = $this->valid && !in_array($type, ['bad', ')', ']', '}', ';'], true);
        $this->last = $to;
    }

    /** @return CssPart */
    private function opening(): array
    {
        if ($this->shape === 'at-rule') {
            return $this->part('at-rule', $this->start, $this->text, $this->last, true);
        }
        $this->valid = $this->valid && !$this->isCustomProperty();
        $this->name = '';
        $this->important = false;
        $start = $this->start < 0 ? $this->token->from : $this->start;
        return $this->part('rule', $start, $start, $this->last, true);
    }

    /** @return iterable<int, CssPart> none, when it is neither an at-rule nor a declaration */
    private function statement(): iterable
    {
        if ($this->shape === 'at-rule') {
            yield $this->part('at-rule', $this->start, $this->text, $this->last);
        } elseif (
            $this->shape === 'declaration' && $this->inRule()
            && $this->valid && ($this->bang < 0 || $this->important)
        ) {
            $part = $this->part('declaration', $this->start, $this->text, $this->bang < 0 ? $this->last : $this->bang);
            if ($part['length'] > 0 || $this->isCustomProperty()) {
                yield $part;
            }
        }
    }

    private function inRule(): bool
    {
        return $this->holds[$this->depth] === '1';
    }

    private function isCustomProperty(): bool
    {
        return $this->shape === 'declaration' && str_starts_with($this->name, '--');
    }

    /** Outside every block once the layer has ended, where nothing closes. */
    private function isBare(): bool
    {
        return $this->layerEnded && $this->depth === 0;
    }

    /** @return CssPart */
    private function part(string $kind, int $at, int $from, int $to, bool $opens = false): array
    {
        $this->line += substr_count($this->css, "\n", $this->counted, $at - $this->counted);
        $this->counted = $at;
        return [
            'kind' => $kind,
            'line' => $this->line,
            'name' => $this->name,
            'from' => max(0, $from),
            'length' => $from < 0 ? 0 : max(0, $to - $from),
            'opens' => $opens,
            'important' => $this->important,
            'valid' => $this->valid,
        ];
    }
}
