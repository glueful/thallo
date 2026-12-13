/**
 * Every request of the admin goes out here. The page in the browser belongs to one workspace from the
 * moment it is loaded: another one is selected by loading it again (stores/tenant.ts), after the writes
 * that are under way were answered, and from then on nothing is sent any more. So what was loaded or typed
 * for one workspace cannot reach another, however late it is sent: by a timer, by the next step of a save,
 * by a component that is long gone.
 */

/** Requests that wait for their answer, and whether each changes something. */
const open = new Map<Promise<unknown>, boolean>()
let isClosed = false

/** The promise of a page that is being left: nobody learns how it ended. */
export const never = <T>(): Promise<T> => new Promise<T>(() => {})

/** For what is not sent with fetch(); `start` is not called once the page is closed. */
export function track<T>(isWrite: boolean, start: () => Promise<T>): Promise<T> {
  if (isClosed) return never<T>()
  const answer = start()
  open.set(answer, isWrite)
  const done = () => open.delete(answer)
  answer.then(done, done)
  return answer
}

/** fetch(), for everything in the admin. */
export function send(input: RequestInfo | URL, init?: RequestInit): Promise<Response> {
  const method = init?.method ?? (input instanceof Request ? input.method : 'GET')
  return track(!/^(GET|HEAD)$/i.test(method), () => fetch(input, init))
}

const PATIENCE = 5_000

/**
 * Until a write that is under way is answered, and those that follow from it: a save can take several
 * requests, with reads between them. At once where nothing is being written, and never for long.
 */
export async function writesAnswered(): Promise<void> {
  if (![...open.values()].includes(true)) return
  const until = Date.now() + PATIENCE
  while (open.size > 0 && Date.now() < until) {
    await Promise.race([
      Promise.allSettled(open.keys()),
      new Promise((late) => setTimeout(late, until - Date.now())),
    ])
    await new Promise((next) => setTimeout(next))
  }
}

/** From here on nothing is sent: the page is about to be loaded again. */
export function closePage(): void {
  isClosed = true
}

export const isPageClosed = (): boolean => isClosed
