import { client } from '@/api/client'
import { apiErrorDetails, toApiError } from '@/api/errors'

// The places where a change of theme would hide content (core ContentLossController, /v1/admin/content-loss).
// A search is started by whatever refuses the change, with a 409 that carries it, or by the review of a change to
// a theme's files; here it goes on.

export interface ContentLossRow {
  /** The name of the workspace it is in; null where that is the one its reader is in, or there are none. */
  workspace: string | null
  source: 'entry_published' | 'entry_draft' | 'layout' | 'region' | 'saved_section'
  id: string
  /** null where the place is the same for every language. */
  locale: string | null
  /** The names of the blocks that it would lose. */
  blocks: string[]
  /** Whether visitors see it, or will when a schedule publishes it. */
  seen: boolean
  scheduled_for: string | null
  /** null for a saved section that is gone by now. */
  title: string | null
  /** Its path in the admin, where it has one and is in this workspace. */
  link: string | null
}

export interface ContentLoss {
  /** What confirms the list. It can be another one in each answer, and only the last one counts. */
  search: string
  complete: boolean
  /** 0 to 100. */
  progress: number
  /** Whether visitors would lose anything, so that somebody has to agree. */
  asks: boolean
  /** slug => name */
  blocks: Record<string, string>
  totals: { seen: number; drafts: number; saved_sections: number }
  /** The first of them, what visitors see before the rest. */
  rows: ContentLossRow[]
  /** How many of all the places are not in the rows, because this user may not view content there. */
  rows_hidden: number
}

/** How many rows an answer has that was not asked for a number of them. */
export const FIRST_ROWS = 50
/** The most that one answer has. */
export const MOST_ROWS = 200

export const placesIn = ({ totals }: ContentLoss): number =>
  totals.seen + totals.drafts + totals.saved_sections

/** The generated types have no maps and make everything optional, so the answer is typed here by hand. */
function lossIn(data: unknown): ContentLoss {
  const loss = (data as { loss?: ContentLoss } | null | undefined)?.loss
  if (!loss) throw new TypeError('The answer is not whole.')
  return loss
}

/** What a refused change would hide; null where it was refused for another reason. */
export function contentLossOf(error: unknown): ContentLoss | null {
  const details = apiErrorDetails(error)
  if (details?.code !== 'CONTENT_WOULD_DISAPPEAR') return null
  return (details.loss as ContentLoss | undefined) ?? null
}

/** Takes up to about five seconds. To be repeated until it is complete. */
export async function continueContentLoss(
  search: string,
  signal?: AbortSignal,
): Promise<ContentLoss> {
  const { data, error, response } = await client.POST('/content-loss/{search}/continue', {
    params: { path: { search } },
    signal,
  })
  if (error) throw toApiError(error, response)
  return lossIn(data?.data)
}

/** @param offset counts all places, those that are not listed too: there can be fewer rows than `limit` */
export async function fetchContentLoss(
  search: string,
  offset: number,
  limit: number,
  signal?: AbortSignal,
): Promise<ContentLoss> {
  const { data, error, response } = await client.GET('/content-loss/{search}', {
    params: { path: { search }, query: { offset, limit } },
    signal,
  })
  if (error) throw toApiError(error, response)
  return lossIn(data?.data)
}
