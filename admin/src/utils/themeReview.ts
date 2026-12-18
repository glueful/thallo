// What a review of a theme says, in words: shared by every dialog that changes a theme.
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

/** Whether the review is of a theme that is there already, under the name it has. */
export function isOfExisting(review: ThemeReview): boolean {
  return ['replace', 'restore', 'delete'].includes(review.action)
}

/**
 * Who would have the theme at once, or has chosen a new theme's name and would have it later. The server
 * asks for the owner's yes to each of them.
 */
export function liveOn(review: ThemeReview): string[] {
  if (isOfExisting(review)) {
    return review.goes_live_on.map(({ workspace, before }) =>
      before.toLowerCase() === review.destination
        ? workspaceName(workspace)
        : `${workspaceName(workspace)} (shows “${before}” now)`,
    )
  }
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
  if (review.installable || review.action === 'delete') return false
  if (review.action === 'install' || review.action === 'replace') return !review.check.passes
  // A theme with problems is copied, and goes back, all the same; only some of them stop it.
  return review.taken === null && !review.conflicts.some((conflict) => conflict.refuses)
}

/** It cannot be confirmed as it is, and not only because the name is taken. */
export function isRefused(review: ThemeReview): boolean {
  return (
    review.in_use.length > 0 ||
    hasProblems(review) ||
    review.conflicts.some((conflict) => conflict.refuses) ||
    (review.blocks?.conflicts.length ?? 0) > 0
  )
}

/** In MB as the server counts them. A file just over the limit must not read as the limit itself. */
export function megabytes(bytes: number, round: (n: number) => number = Math.round): string {
  return `${round((bytes / 1048576) * 10) / 10} MB`
}

/** Whether the change may have been made, though nobody can tell from here. */
export function isLost(refusal: ThemeRefusal): boolean {
  return refusal.reason === null && (refusal.status === 0 || refusal.status >= 500)
}

/** What the theme of a review is called where it is said what it does not show. */
export function subjectOf(review: ThemeReview): string {
  return isOfExisting(review) ? 'this version' : 'this theme'
}

/**
 * Which box is still to be ticked, where that is all. They may be out of sight on a small screen.
 *
 * @param ticked without those that are not asked for
 */
export function toTick(
  review: ThemeReview,
  ticked: { live: boolean; trust?: boolean; hide?: boolean },
  to: string,
): string {
  const missing = [
    ...(ticked.trust === false ? ['I trust where this theme came from'] : []),
    ...(liveOn(review).length > 0 && !ticked.live ? ['Make it live on'] : []),
    ...(ticked.hide === false ? ['Hide these blocks from visitors'] : []),
  ]
  if (!review.installable || missing.length === 0) return ''
  return missing.length > 1
    ? `Tick ${missing.length === 2 ? 'both' : 'the three'} boxes above to ${to}.`
    : `Tick “${missing[0]}” above to ${to}.`
}
