<?php

declare(strict_types=1);

namespace Thallo\Render\Contribution;

/**
 * One registry, two contribution kinds (storefront-rendering spec §5.1/§5.2). Packs register
 * {@see ReservedPathContributor}/{@see TemplatePathContributor} instances throughout provider
 * boot(); the FIRST `frozen*()` read — naturally the first time a request resolves
 * {@see \Thallo\Render\ReservedPaths}, {@see \Thallo\Render\ThemeLocator}, or
 * {@see \Thallo\Render\TwigFactory} from the container, which is always after every provider's
 * register()+boot() has run — takes ONE deterministic snapshot of BOTH kinds together, ordered
 * `(priority, contributorId)`. A registration attempt after that point is a boot-ordering bug,
 * not a runtime condition: it fails loudly rather than silently dropping the late contributor.
 * Duplicate contributor ids and duplicate reserved paths / template dirs are likewise rejected —
 * never first-wins, so a colliding contribution can never silently shadow another pack's.
 */
final class RenderContributionRegistry
{
    /** @var array<string, ReservedPathContributor> */
    private array $reserved = [];

    /** @var array<string, TemplatePathContributor> */
    private array $templates = [];

    /** @var array<string, StylesheetContributor> */
    private array $stylesheets = [];

    /** @var list<string>|null */
    private ?array $frozenStylesheetSnapshot = null;

    /** @var array<string, BlockScriptContributor> */
    private array $blockScripts = [];

    /** @var array<string, string>|null */
    private ?array $frozenBlockScriptSnapshot = null;

    /** @var array<string, string> templates folder => the pack's name */
    private array $switchedOffTemplates = [];

    private bool $frozen = false;

    /** @var array{prefixes: list<string>, exacts: list<string>}|null */
    private ?array $frozenReservedSnapshot = null;

    /** @var list<array{contributor_id: string, dir: string}>|null */
    private ?array $frozenTemplateSnapshot = null;

    public function registerReservedPaths(ReservedPathContributor $contributor): void
    {
        $id = $contributor->contributorId();
        $this->guardNotFrozen($id);
        if (isset($this->reserved[$id])) {
            throw new \LogicException("Duplicate reserved-path contributor id '{$id}'.");
        }
        $this->reserved[$id] = $contributor;
    }

    public function registerTemplatePaths(TemplatePathContributor $contributor): void
    {
        $id = $contributor->contributorId();
        $this->guardNotFrozen($id);
        if (isset($this->templates[$id])) {
            throw new \LogicException("Duplicate template-path contributor id '{$id}'.");
        }
        $this->templates[$id] = $contributor;
    }

    /**
     * The templates of a pack that is installed and switched off, in place of
     * {@see registerTemplatePaths()}. The site never loads from them. They are for telling a template
     * that belongs to such a pack from one that is missing, when a theme is checked. They are in no
     * snapshot, so when they are registered does not matter.
     *
     * @param string $pack its name as the owner knows it
     */
    public function registerSwitchedOffTemplatePaths(TemplatePathContributor $contributor, string $pack): void
    {
        foreach ($contributor->templatePaths() as $dir) {
            $this->switchedOffTemplates[$dir] = $pack;
        }
    }

    /** @return array<string, string> templates folder => the name of the pack that is switched off */
    public function switchedOffTemplatePaths(): array
    {
        return $this->switchedOffTemplates;
    }

    /** @return array{prefixes: list<string>, exacts: list<string>} */
    public function registerStylesheets(StylesheetContributor $contributor): void
    {
        $id = $contributor->contributorId();
        $this->guardNotFrozen($id);
        if (isset($this->stylesheets[$id])) {
            throw new \LogicException("Duplicate stylesheet contributor id '{$id}'.");
        }
        $this->stylesheets[$id] = $contributor;
    }

    public function registerBlockScripts(BlockScriptContributor $contributor): void
    {
        $id = $contributor->contributorId();
        $this->guardNotFrozen($id);
        if (isset($this->blockScripts[$id])) {
            throw new \LogicException("Duplicate block-script contributor id '{$id}'.");
        }
        $this->blockScripts[$id] = $contributor;
    }

    /**
     * Every contributed block script, name => URL.
     *
     * @return array<string, string>
     */
    public function frozenBlockScripts(): array
    {
        $this->freeze();
        return $this->frozenBlockScriptSnapshot ?? [];
    }

    /**
     * Every contributed stylesheet, absolute paths in priority then id order (spec §2.2).
     *
     * @return list<string>
     */
    public function frozenStylesheets(): array
    {
        $this->freeze();
        return $this->frozenStylesheetSnapshot ?? [];
    }

    public function frozenReserved(): array
    {
        $this->freeze();
        /** @var array{prefixes: list<string>, exacts: list<string>} $snapshot */
        $snapshot = $this->frozenReservedSnapshot;
        return $snapshot;
    }

    /** @return list<string> */
    public function frozenTemplatePaths(): array
    {
        return array_column($this->frozenTemplateContributions(), 'dir');
    }

    /**
     * The same frozen snapshot as {@see frozenTemplatePaths()}, with contributor ids
     * (admin-contributed-templates spec §1) — ids are for deterministic resolution and
     * diagnostics only, never for public API responses.
     *
     * @return list<array{contributor_id: string, dir: string}>
     */
    public function frozenTemplateContributions(): array
    {
        $this->freeze();
        /** @var list<array{contributor_id: string, dir: string}> $snapshot */
        $snapshot = $this->frozenTemplateSnapshot;
        return $snapshot;
    }

    private function guardNotFrozen(string $contributorId): void
    {
        if ($this->frozen) {
            throw new \RuntimeException(
                "RenderContributionRegistry is frozen: contributor '{$contributorId}' registered "
                . 'after the frozen snapshot was already read. Every reserved-path/template-path '
                . 'contributor must register during provider boot(), before the first request '
                . 'resolves ReservedPaths, ThemeLocator, or TwigFactory from the container.',
            );
        }
    }

    /** Builds BOTH snapshots atomically; only flips `frozen` once both succeed. */
    private function freeze(): void
    {
        if ($this->frozen) {
            return;
        }

        $reservedSnapshot = $this->buildReservedSnapshot();
        $templateSnapshot = $this->buildTemplateSnapshot();

        $blockScriptSnapshot = [];
        foreach ($this->ordered($this->blockScripts) as $contributor) {
            foreach ($contributor->blockScripts() as $name => $url) {
                if (isset($blockScriptSnapshot[$name])) {
                    throw new \LogicException("Duplicate block script '{$name}'.");
                }
                $blockScriptSnapshot[$name] = $url;
            }
        }

        $stylesheetSnapshot = [];
        foreach ($this->ordered($this->stylesheets) as $contributor) {
            foreach ($contributor->stylesheets() as $file) {
                $stylesheetSnapshot[] = $file;
            }
        }

        $this->frozenReservedSnapshot = $reservedSnapshot;
        $this->frozenTemplateSnapshot = $templateSnapshot;
        $this->frozenStylesheetSnapshot = $stylesheetSnapshot;
        $this->frozenBlockScriptSnapshot = $blockScriptSnapshot;
        $this->frozen = true;
    }

    /** @return array{prefixes: list<string>, exacts: list<string>} */
    private function buildReservedSnapshot(): array
    {
        $prefixes = [];
        $exacts = [];
        $seenPrefixes = [];
        $seenExacts = [];
        foreach ($this->ordered($this->reserved) as $contributor) {
            foreach ($contributor->reservedPrefixes() as $prefix) {
                if (isset($seenPrefixes[$prefix])) {
                    throw new \LogicException("Duplicate reserved path prefix '{$prefix}'.");
                }
                $seenPrefixes[$prefix] = true;
                $prefixes[] = $prefix;
            }
            foreach ($contributor->reservedExacts() as $exact) {
                if (isset($seenExacts[$exact])) {
                    throw new \LogicException("Duplicate reserved exact path '{$exact}'.");
                }
                $seenExacts[$exact] = true;
                $exacts[] = $exact;
            }
        }
        return ['prefixes' => $prefixes, 'exacts' => $exacts];
    }

    /** @return list<array{contributor_id: string, dir: string}> */
    private function buildTemplateSnapshot(): array
    {
        $rows = [];
        $seen = [];
        foreach ($this->ordered($this->templates) as $contributor) {
            foreach ($contributor->templatePaths() as $dir) {
                if (isset($seen[$dir])) {
                    throw new \LogicException("Duplicate contributed template path '{$dir}'.");
                }
                $seen[$dir] = true;
                $rows[] = ['contributor_id' => $contributor->contributorId(), 'dir' => $dir];
            }
        }
        return $rows;
    }

    /**
     * @param array<string, ReservedPathContributor>|array<string, TemplatePathContributor> $contributors
     * @return list<ReservedPathContributor>|list<TemplatePathContributor>
     */
    private function ordered(array $contributors): array
    {
        $rows = array_values($contributors);
        usort($rows, static function ($a, $b): int {
            $priorityComparison = $a->priority() <=> $b->priority();
            return $priorityComparison !== 0
                ? $priorityComparison
                : $a->contributorId() <=> $b->contributorId();
        });
        return $rows;
    }
}
