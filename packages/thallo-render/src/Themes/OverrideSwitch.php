<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Glueful\Database\Connection;
use Glueful\Extensions\Contracts\Tenancy\TenantContextRunner;
use Thallo\Contracts\Tenancy\WriteBarrier;

/**
 * Switches off what the Theme editor changed of a theme that is deleted, so that a later theme of its name does
 * not get it. Every version of every edit stays.
 *
 * In every workspace at once, suspended ones and those in the trash too: the files were theirs as well. So it
 * writes with SQL of its own, past whatever narrows a query to one workspace.
 */
final class OverrideSwitch
{
    public function __construct(
        private readonly Connection $db,
        private readonly ThemeUsage $usage,
        private readonly ?TenantContextRunner $runner = null,
        private readonly ?WriteBarrier $barrier = null,
    ) {
    }

    /** Under the lock on theme changes, which keeps every save of an edit out. It can be done again. */
    public function off(string $name): void
    {
        $spellings = $this->usage->editedAs($name);
        if ($spellings === []) {
            return;
        }
        $write = function () use ($spellings): void {
            $this->db->getPDO()->prepare(
                'UPDATE render_templates SET active = FALSE, updated_at = ? WHERE active AND theme IN ('
                    . implode(', ', array_fill(0, count($spellings), '?')) . ')',
            )->execute([gmdate('Y-m-d H:i:s'), ...$spellings]);
        };
        $allowed = fn () => $this->barrier === null ? $write() : $this->barrier->runWritable($write);
        $this->runner === null ? $allowed() : $this->runner->runAsSystem($allowed);
    }
}
