// The proofs that have a site behind them: scripts/theme-upload-proof serves this checkout on the test
// database, and takes everything away again when its input closes. There is one at a time: a second one
// waits until the first is gone, so a proof may wait here for another one to end.
import { spawn, type ChildProcess } from 'node:child_process'
import { resolve } from 'node:path'
import { createInterface } from 'node:readline'
import type { Page } from '@playwright/test'
import { routeWorld } from './helpers'

const ROOT = resolve(__dirname, '../..')
const PORT = process.env.THEME_PROOF_PORT || '4794'
/** To wait for the other proof, and to start. */
export const START_TIMEOUT = 420_000

export type Site<T> = { url: string; key: string } & T

/** @param world what the site is like; see the script */
export async function startSite<T>(
  ...world: string[]
): Promise<{ site: Site<T>; stop: () => Promise<void> }> {
  const { first, stop } = await startProof<Site<T>>('scripts/theme-upload-proof', [PORT, ...world])
  return { site: first, stop }
}

/**
 * Runs a proof's script on the test database: its first line of JSON says what it serves, and each line
 * written to it after that is answered with one line of JSON, `{"answer": …}`.
 */
export async function startProof<T>(
  script: string,
  args: string[],
  env: Record<string, string> = {},
): Promise<{ first: T; ask: (line: string) => Promise<unknown>; stop: () => Promise<void> }> {
  const child: ChildProcess = spawn('php', ['-d', 'error_log=/dev/stderr', script, ...args], {
    cwd: ROOT,
    env: {
      ...process.env,
      APP_ENV: 'testing',
      DB_PGSQL_DATABASE: 'app_test',
      CACHE_DRIVER: 'array',
      ...env,
    },
    stdio: ['pipe', 'pipe', 'pipe'],
  })
  let complaints = ''
  child.stderr!.on('data', (text: Buffer) => (complaints = (complaints + text).slice(-4000)))
  const answers: ((line: string) => void)[] = []
  let stopping = false
  // A proof that ends by itself has stopped its sites under the test: say why, as it said it.
  child.on('exit', (code, signal) => {
    if (!stopping) console.error(`${script} ended (${code ?? signal}).\n${complaints}`)
  })
  const first = await new Promise<T>((ready, failed) => {
    let started = false
    createInterface({ input: child.stdout! }).on('line', (line) => {
      if (!line.startsWith('{')) return
      if (!started) {
        started = true
        ready(JSON.parse(line) as T)
      } else answers.shift()?.(line)
    })
    child.on('error', failed)
    child.on('exit', (code) =>
      failed(new Error(`The site did not start (exit ${code}).\n${complaints}`)),
    )
  })
  return {
    first,
    async ask(line: string): Promise<unknown> {
      const answered = new Promise<string>((done) => answers.push(done))
      child.stdin!.write(line + '\n')
      const { answer } = JSON.parse(await answered) as { answer: unknown }
      return answer
    },
    async stop() {
      stopping = true
      if (child.exitCode !== null) return
      const gone = new Promise((done) => child.on('exit', done))
      child.stdin!.end()
      await gone
    },
  }
}

/**
 * Every request the admin makes of a site goes to this real one: its API, the preview and its files. Only
 * signing in stays the proofs' own.
 */
export async function routeAllTo(page: Page, site: Site<unknown>): Promise<void> {
  await routeWorld(page)
  // By where the path starts: the admin's own modules (e.g. /admin/src/pages/media/…) stay with Vite.
  const real = (url: URL) =>
    /^\/(v1|_preview|_thallo|theme-assets|uploads|media)\//.test(url.pathname)
  await page.route(real, (route) => {
    const asked = new URL(route.request().url())
    if (asked.origin === site.url) return route.continue()
    return route.continue({
      url: site.url + asked.pathname + asked.search,
      headers: { ...route.request().headers(), 'x-api-key': site.key },
    })
  })
}

/** The admin's own requests about themes, settings and the preview go to the real site. */
export async function routeSite(page: Page, site: Site<unknown>): Promise<void> {
  await routeWorld(page)
  const real = new RegExp(
    '/v1/admin/(render/(themes|style-schema|templates)|settings/general|content-loss/|palette' +
      '|entries/[^/]+/preview)|/_preview/|/_thallo/|/theme-assets/',
  )
  await page.route(real, (route) => {
    const asked = new URL(route.request().url())
    if (asked.origin === site.url) return route.continue()
    return route.continue({
      url: site.url + asked.pathname + asked.search,
      headers: { ...route.request().headers(), 'x-api-key': site.key },
    })
  })
}
