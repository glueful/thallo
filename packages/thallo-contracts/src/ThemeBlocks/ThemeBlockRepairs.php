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
     * Every active workspace, as {@see ifChanged()} would, but looking again at least once an hour. For the schedule:
     * a theme check for every workspace every few minutes would keep the theme lock busy for nothing.
     *
     * @return array<string,RepairResult> by workspace uuid
     */
    public function everywhereIfChanged(): array;

    /**
     * The workspace in context, only if its theme or the theme's files changed since the last repair, or it left a
     * conflict, or a minute has passed since it could not finish (busy, failed, waiting for a migration): otherwise
     * one cached read and no query.
     */
    public function ifChanged(): RepairResult;

    /**
     * What the last repair here met; it repairs nothing. One cached read.
     *
     * @return list<array{block:string,with:string,why:string,solve:string}>
     */
    public function conflicts(): array;

    /** The last repair remembered for the workspace in context, with the theme it was for; null = none. */
    public function last(): ?RepairResult;

    /**
     * Each active workspace's last repair, or where none is remembered, what one would do now (a dry run).
     *
     * @return array<string,RepairResult> by workspace name; 'This site' on a single site
     */
    public function statusEverywhere(): array;
}
