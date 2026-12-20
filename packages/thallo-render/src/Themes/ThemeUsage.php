<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Glueful\Database\Connection;
use Glueful\Extensions\Contracts\Tenancy\TenantContextRunner;
use Thallo\Contracts\Delivery\PreviewThemeValidator;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Tenancy\System\SystemFlags;

/**
 * Which workspaces use a theme, and which would if it changed: suspended ones and those in the trash
 * too, because they can come back. A site without workspaces is one with no uuid and no name.
 *
 * The theme in effect is the one {@see \Thallo\Render\ActiveThemeSource} and
 * {@see \Thallo\Render\ThemeLocator} serve: the stored choice if it is valid, else RENDER_THEME if it
 * is there, broken or not, else `default`. A workspace whose theme is a link into another's folder is
 * live on that one too: it stays as it is when the other is replaced, and loses its theme with it.
 *
 * The database is read at every call and nothing is kept, so under the lock on theme changes the
 * answer is the one that holds. The files are as {@see ThemeResolver} has them in this unit of work.
 */
final class ThemeUsage
{
    public function __construct(
        private readonly Connection $db,
        private readonly SystemFlags $flags,
        private readonly PreviewThemeValidator $validator,
        private readonly ThemeResolver $themes,
        public readonly string $renderTheme,
        private readonly ?TenantContextRunner $runner = null,
    ) {
    }

    /** @return list<WorkspaceUse> those that chose the theme or are live on it */
    public function of(string $name): array
    {
        $uses = [];
        foreach ($this->workspaces() as $workspace) {
            $use = $this->useOf($name, $workspace, $this->inEffect($workspace['choice']));
            if ($use->chose || $use->live) {
                $uses[] = $use;
            }
        }
        return $uses;
    }

    /**
     * The theme in effect everywhere, now and once the named one can be loaded or is gone. A workspace
     * goes live on it where `after` is the name.
     *
     * @param bool $valid true = it can be loaded; false = it is gone, and its folder with it
     * @return list<WorkspaceEffect> those where either is the name, less those that a change of its
     *         files does not reach, because a link has them on its old folder
     */
    public function effects(string $name, bool $valid): array
    {
        $effects = [];
        foreach ($this->workspaces() as $workspace) {
            $before = $this->inEffect($workspace['choice']);
            $after = $this->inEffect($workspace['choice'], $name, $valid);
            $isLive = $this->isServedBy($before, $name);
            if ($valid ? $this->themes->means($after, $name) : $isLive) {
                $effects[] = new WorkspaceEffect(
                    $this->useOf($name, $workspace, $before),
                    $isLive ? $name : $before,
                    $this->themes->means($after, $name) ? $name : $after,
                );
            }
        }
        return $effects;
    }

    /** Whether RENDER_THEME names it, there or not, or is a link into its folder. */
    public function isRenderTheme(string $name): bool
    {
        return $this->isServedBy($this->renderTheme, $name);
    }

    /**
     * The template edits switched on for a theme, whichever spelling of its name they were saved
     * under. Where two spellings have the same file, the one the workspace renders with once the
     * theme works counts: the choice's, else that of RENDER_THEME.
     *
     * @return array<string,array<string,string>> workspace uuid ('' on a single site) => path => version uuid
     */
    public function overrides(string $name): array
    {
        return $this->overridden($name, 'v.uuid');
    }

    /**
     * @param string $workspace its uuid; '' on a single site
     * @param ?string $spelling only those saved under this spelling of the name, to the letter, as the
     *        site finds them; null = as {@see overrides()} has it
     * @return array<string,string> path => source
     */
    public function overrideSources(string $name, string $workspace, ?string $spelling = null): array
    {
        return $this->overridden($name, 'v.source', $workspace, $spelling)[$workspace] ?? [];
    }

    /**
     * The edits of blocks that are switched on, of many workspaces in one query. For the names to the letter, as
     * the site finds them.
     *
     * @param list<string> $themes
     * @param list<string> $slugs
     * @param list<string> $workspaces their uuids; [''] on a single site
     * @return array<string,array<string,array<string,string>>> workspace uuid ('' on a single site) => theme =>
     *         path => source
     */
    public function blockEdits(array $themes, array $slugs, array $workspaces): array
    {
        if ($themes === [] || $slugs === [] || $workspaces === []) {
            return [];
        }
        $workspace = $this->hasWorkspaces() ? 't.tenant_uuid' : "''";
        $among = self::among(...);
        $rows = $this->rows(
            "SELECT {$workspace} AS workspace, t.theme, t.path, v.source FROM render_templates t"
                . ' JOIN render_template_versions v ON v.uuid = t.current_version_uuid'
                . " WHERE t.active AND t.theme IN {$among($themes)} AND t.path IN {$among($slugs)}"
                . " AND {$workspace} IN {$among($workspaces)}",
            [
                ...$themes,
                ...array_map(static fn (string $slug): string => "blocks/{$slug}.twig", $slugs),
                ...$workspaces,
            ],
        );
        $edits = [];
        foreach ($rows as $row) {
            $edits[$row['workspace']][$row['theme']][$row['path']] = $row['source'];
        }
        return $edits;
    }

    /**
     * Which blocks have an edit that is switched on, without its source.
     *
     * @param list<string> $themes to the letter
     * @param list<string> $workspaces their uuids; [''] on a single site
     * @return array<string,array<string,list<string>>> workspace uuid ('' on a single site) => theme => slugs
     */
    public function editedBlocks(array $themes, array $workspaces): array
    {
        if ($themes === [] || $workspaces === []) {
            return [];
        }
        $workspace = $this->hasWorkspaces() ? 'tenant_uuid' : "''";
        $rows = $this->rowsOf(
            'render_templates',
            "SELECT {$workspace} AS workspace, theme, substr(path, 8) AS file FROM render_templates WHERE active"
                . ' AND theme IN ' . self::among($themes) . " AND {$workspace} IN " . self::among($workspaces)
                . " AND path LIKE 'blocks/%'",
            [...$themes, ...$workspaces],
        );
        $files = [];
        foreach ($rows as $row) {
            $files[(string) $row['workspace']][(string) $row['theme']][] = (string) $row['file'];
        }
        return array_map(
            static fn (array $ofThemes): array => array_map(BlockTemplates::blocksOf(...), $ofThemes),
            $files,
        );
    }

    /** @param non-empty-list<string> $values */
    private static function among(array $values): string
    {
        return '(' . implode(', ', array_fill(0, count($values), '?')) . ')';
    }

    /** @return list<WorkspaceUse> those with such edits, whether or not they use the theme */
    public function overriding(string $name): array
    {
        $overrides = $this->overrides($name);
        $uses = [];
        foreach ($this->workspaces() as $workspace) {
            if (isset($overrides[(string) $workspace['uuid']])) {
                $uses[] = $this->useOf($name, $workspace, $this->inEffect($workspace['choice']));
            }
        }
        return $uses;
    }

    /**
     * The spellings of a theme's name that edits are switched on under, in any workspace.
     *
     * @return list<string>
     */
    public function editedAs(string $name): array
    {
        return array_values(array_filter(
            array_column($this->rowsOf(
                'render_templates',
                'SELECT DISTINCT theme FROM render_templates WHERE active',
            ), 'theme'),
            fn (string $theme): bool => $this->themes->means($theme, $name),
        ));
    }

    /**
     * The theme a workspace has chosen; '' = none.
     *
     * @param string $workspace its uuid; '' on a single site
     */
    public function choiceOf(string $workspace): string
    {
        foreach ($this->workspaces() as ['uuid' => $uuid, 'choice' => $choice]) {
            if ((string) $uuid === $workspace) {
                return $choice;
            }
        }
        return '';
    }

    /**
     * The slugs of the block types there are. One that is not active is among them: it is only hidden from
     * the picker, and content may have it.
     *
     * @param ?string $only a workspace's uuid; null = every one
     * @return array<string,list<string>> workspace uuid ('' on a single site) => slugs
     */
    public function blockTypes(?string $only = null): array
    {
        $workspace = $this->hasWorkspaces() ? 'tenant_uuid' : "''";
        $rows = $this->rowsOf(
            'block_types',
            "SELECT {$workspace} AS workspace, slug FROM block_types"
                . ($only === null ? '' : " WHERE {$workspace} = ?") . ' ORDER BY slug',
            $only === null ? [] : [$only],
        );
        $slugs = [];
        foreach ($rows as $row) {
            $slugs[(string) $row['workspace']][] = (string) $row['slug'];
        }
        return $slugs;
    }

    /**
     * What a workspace calls its block types.
     *
     * @param string $workspace its uuid; '' on a single site
     * @param list<string> $slugs
     * @return list<string> in the order of the slugs
     */
    public function blockLabels(string $workspace, array $slugs): array
    {
        $labels = array_column($this->rowsOf(
            'block_types',
            'SELECT slug, label FROM block_types' . ($this->hasWorkspaces() ? ' WHERE tenant_uuid = ?' : ''),
            $this->hasWorkspaces() ? [$workspace] : [],
        ), 'label', 'slug');
        return array_map(static fn (string $slug): string => (string) ($labels[$slug] ?? $slug), $slugs);
    }

    /** @param array{uuid:?string, name:?string, active:bool, choice:string} $workspace */
    private function useOf(string $name, array $workspace, string $inEffect): WorkspaceUse
    {
        return new WorkspaceUse(
            $workspace['uuid'],
            $workspace['name'],
            $workspace['active'],
            $this->isChoice($workspace['choice'], $name),
            $this->isServedBy($inEffect, $name),
            $workspace['choice'],
        );
    }

    /** Whether a name is the theme's, or leads into its folder. */
    private function isServedBy(string $given, string $name): bool
    {
        return $this->themes->means($given, $name) || $this->themes->isServedThrough($given, $name);
    }

    /** A theme is chosen by its plain name: the site takes no path for a choice. */
    private function isChoice(string $choice, string $name): bool
    {
        return !str_contains($choice, '/') && $this->themes->means($choice, $name);
    }

    /**
     * The theme the site serves with this choice, by the name it has there.
     *
     * @param string $choice '' = none
     * @param ?string $changed a theme taken to be loadable or gone, whatever it is now
     */
    public function inEffect(string $choice, ?string $changed = null, bool $valid = false): string
    {
        if ($changed === 'default') {
            $changed = null; // it is always there
        }
        if ($choice !== '') {
            $isValid = $changed !== null && $this->isChoice($choice, $changed)
                ? $valid
                : $this->validator->isValidTheme($choice);
            if ($isValid && !$this->goesWith($choice, $changed, $valid)) {
                return $choice;
            }
        }
        $isThere = $changed !== null && $this->themes->means($this->renderTheme, $changed)
            ? $valid
            : $this->isThere($this->renderTheme) && !$this->goesWith($this->renderTheme, $changed, $valid);
        return $isThere ? $this->renderTheme : 'default';
    }

    /** Whether a theme there now is a link into the folder that is gone. */
    private function goesWith(string $theme, ?string $changed, bool $valid): bool
    {
        return $changed !== null && !$valid && $this->themes->isServedThrough($theme, $changed);
    }

    private function isThere(string $theme): bool
    {
        try {
            return $this->themes->resolve($theme) !== null;
        } catch (ThemeConfigError) {
            return true; // its record is broken, and the site says so on every page
        }
    }

    /**
     * Every one, whatever it uses; `choice` is its stored setting, '' = none.
     *
     * @return list<array{uuid:?string, name:?string, active:bool, choice:string}>
     */
    public function workspaces(): array
    {
        if (!$this->hasWorkspaces()) {
            // The last one, as SettingsStore has it.
            $stored = $this->rowsOf('settings', "SELECT value FROM settings WHERE key = 'theme'");
            $choice = $stored === [] ? '' : (string) $stored[count($stored) - 1]['value'];
            return [['uuid' => null, 'name' => null, 'active' => true, 'choice' => $choice]];
        }
        // One that is being purged can neither be visited nor come back.
        $rows = $this->rows(
            "SELECT t.uuid, t.name, t.status = 'active' AND t.deleted_at IS NULL AS active, s.value AS choice"
                . " FROM tenants t LEFT JOIN settings s ON s.tenant_uuid = t.uuid AND s.key = 'theme'"
                . " WHERE t.status <> 'purging' ORDER BY t.created_at, t.name, t.uuid",
        );
        return array_map(static fn (array $row): array => [
            'uuid' => (string) $row['uuid'],
            'name' => (string) $row['name'],
            'active' => (bool) $row['active'],
            'choice' => (string) $row['choice'],
        ], $rows);
    }

    /**
     * @param 'v.uuid'|'v.source' $column
     * @param ?string $only a workspace's uuid; null = every one
     * @param ?string $spelling the only one that counts; null = every spelling of the name
     * @return array<string,array<string,string>> workspace uuid => path => the column
     */
    private function overridden(
        string $name,
        string $column,
        ?string $only = null,
        ?string $spelling = null,
    ): array {
        $spellings = $spelling !== null ? [$spelling] : $this->editedAs($name);
        if ($spellings === []) {
            return [];
        }
        $workspace = $this->hasWorkspaces() ? 't.tenant_uuid' : "''";
        $rows = $this->rows(
            "SELECT {$workspace} AS workspace, t.theme, t.path, {$column} AS wanted FROM render_templates t"
                . ' JOIN render_template_versions v ON v.uuid = t.current_version_uuid'
                . ' WHERE t.active AND t.theme IN (' . implode(', ', array_fill(0, count($spellings), '?')) . ')'
                . ($only === null ? '' : " AND {$workspace} = ?") . ' ORDER BY t.path, t.theme',
            $only === null ? $spellings : [...$spellings, $only],
        );
        $overridden = [];
        foreach ($this->workspaces() as ['uuid' => $uuid, 'choice' => $choice]) {
            $inUse = match (true) {
                $this->isChoice($choice, $name) => $choice,
                $this->themes->means($this->renderTheme, $name) => $this->renderTheme,
                default => $name,
            };
            foreach ($rows as $row) {
                if ($row['workspace'] !== (string) $uuid) {
                    continue;
                }
                if ($row['theme'] === $inUse || !isset($overridden[(string) $uuid][$row['path']])) {
                    $overridden[(string) $uuid][$row['path']] = $row['wanted'];
                }
            }
        }
        return $overridden;
    }

    private function hasWorkspaces(): bool
    {
        $this->flags->clearCache(); // another process may have turned them on
        return $this->flags->tenancyEnabled();
    }

    /**
     * Whether the database was never set up, so that a query of something else failed for that reason. Not
     * for asking first: it is a query more.
     */
    public function isBeforeSetup(): bool
    {
        return $this->isMissing('settings');
    }

    /**
     * The rows of a table that may not be there yet: a theme can be made before the database is set up,
     * and until then nobody has chosen one or edited a template. The database is asked for the table only
     * once the query has failed, so a site that is set up never asks.
     *
     * @param list<string> $values
     * @return list<array<string,mixed>>
     */
    private function rowsOf(string $table, string $sql, array $values = []): array
    {
        try {
            return $this->rows($sql, $values);
        } catch (\PDOException $e) {
            return $this->isMissing($table) ? [] : throw $e;
        }
    }

    private function isMissing(string $table): bool
    {
        try {
            return $this->rows('SELECT to_regclass(?) IS NULL AS missing', [$table])[0]['missing'] === true;
        } catch (\PDOException) {
            return false;
        }
    }

    /**
     * Straight from the database, past whatever narrows a query to one workspace or leaves out the
     * ones in the trash.
     *
     * @param list<string> $values
     * @return list<array<string,mixed>>
     */
    private function rows(string $sql, array $values = []): array
    {
        $read = function () use ($sql, $values): array {
            $statement = $this->db->getPDO()->prepare($sql);
            $statement->execute($values);
            return $statement->fetchAll(\PDO::FETCH_ASSOC);
        };
        return $this->runner === null ? $read() : $this->runner->runAsSystem($read);
    }
}
