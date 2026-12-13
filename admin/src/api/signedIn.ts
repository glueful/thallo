import { ApiError } from './errors'
import { useSessionStore } from '@/stores/session'

/**
 * Asks again once with a new access token, which authFetch does not do by itself. A dialog stays open
 * longer than a token lives, and so does a tab that is loaded again.
 */
export async function signedIn<T>(ask: () => Promise<T>): Promise<T> {
  try {
    return await ask()
  } catch (error) {
    if (!(error instanceof ApiError) || error.status !== 401) throw error
    if (!(await useSessionStore().refresh())) throw error
    return ask()
  }
}
