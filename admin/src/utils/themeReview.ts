// What a review of a theme says, in words: shared by the upload dialog and the Theme editor's Duplicate.
import type { NotShown, ThemeRefusal, ThemeReview, ThemeWorkspace } from '@/queries/themes'

/** "templates/layout.twig line 44". The check says "theme" of the theme as a whole. */
export function place(row: { file: string; line: number }): string {
  return row.file === 'theme' ? 'The theme' : `${row.file} line ${row.line}`
}

export function notShown(more: NotShown | undefined, list: string): number {
  return (more as Record<string, number> | undefined)?.[list] ?? 0
}

export function workspaceName(workspace: ThemeWorkspace): string {
  const name = workspace.name ?? 'this site'
  return workspace.active ? name : `${name} (not active now)`
}

/**
 * Who would have the theme at once, or has chosen its name and would have it later. The server asks for
 * the owner's yes to each of them.
 */
export function liveOn(review: ThemeReview): string[] {
  const names = new Map<string, string>()
  for (const workspace of [
    ...review.goes_live_on.map((effect) => effect.workspace),
    ...(review.reserved?.workspaces ?? []),
  ]) {
    names.set(workspace.uuid ?? '', workspaceName(workspace))
  }
  return [
    ...names.values(),
    ...(review.reserved?.render_theme ? ['wherever RENDER_THEME is used on the server'] : []),
  ]
}

/** What stops it whatever it is called: the theme's own problems. */
export function hasProblems(review: ThemeReview): boolean {
  if (review.installable) return false
  if (review.action === 'install') return !review.check.passes
  // A copy is made of a theme with problems too; only some of them stop it.
  return review.taken === null && !review.conflicts.some((conflict) => conflict.refuses)
}

/** It cannot be confirmed as it is, and not only because the name is taken. */
export function isRefused(review: ThemeReview): boolean {
  return hasProblems(review) || review.conflicts.some((conflict) => conflict.refuses)
}

/** In MB as the server counts them. A file just over the limit must not read as the limit itself. */
export function megabytes(bytes: number, round: (n: number) => number = Math.round): string {
  return `${round((bytes / 1048576) * 10) / 10} MB`
}

/** Whether the change may have been made, though nobody can tell from here. */
export function isLost(refusal: ThemeRefusal): boolean {
  return refusal.reason === null && (refusal.status === 0 || refusal.status >= 500)
}
