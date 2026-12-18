<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

/**
 * Brings a theme's blocks to a workspace that has it live without a save: RENDER_THEME, a folder a deploy changed,
 * a workspace that is new or back. By the rules of a save, all or nothing for a workspace, under the shared lock on
 * theme changes. It never throws: a failure is in the result, so it never fails a list, a deploy or a page. Public
 * requests never call it.
 */
interface ThemeBlockRepairs
{
    /** The workspace in context, whatever was done before. */
    public function run(bool $restoreDeleted = false, bool $dryRun = false): RepairResult;

    /** One workspace by its uuid, just created or active again; '' on a single site. Outside any transaction. */
    public function forWorkspace(string $workspace): RepairResult;

    /**
     * Every active workspace; '' on a single site.
     *
     * @param ?string $theme only those that have this theme in effect; null = all
     * @return array<string,RepairResult> by workspace uuid
     */
    public function everywhere(?string $theme = null, bool $restoreDeleted = false, bool $dryRun = false): array;

    /**
     * The workspace in context, only if its theme or the theme's files changed since the last repair, or it left a
     * conflict and $againAfterConflict: otherwise one cached read and no query.
     */
    public function ifChanged(bool $againAfterConflict = true): RepairResult;

    /** @return list<array{block:string,with:string,why:string,solve:string}> what the last repair here met */
    public function conflicts(): array;

    /** @return array<string,list<array{block:string,with:string,why:string,solve:string}>> by workspace name */
    public function conflictsEverywhere(): array;
}
