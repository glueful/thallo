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
  const script: ChildProcess = spawn(
    'php',
    ['-d', 'error_log=/dev/stderr', 'scripts/theme-upload-proof', PORT, ...world],
    {
      cwd: ROOT,
      env: {
        ...process.env,
        APP_ENV: 'testing',
        DB_PGSQL_DATABASE: 'app_test',
        CACHE_DRIVER: 'array',
      },
      stdio: ['pipe', 'pipe', 'pipe'],
    },
  )
  let complaints = ''
  script.stderr!.on('data', (text: Buffer) => (complaints = (complaints + text).slice(-4000)))
  const site = await new Promise<Site<T>>((ready, failed) => {
    createInterface({ input: script.stdout! }).on('line', (line) => {
      if (line.startsWith('{"url"')) ready(JSON.parse(line) as Site<T>)
    })
    script.on('error', failed)
    script.on('exit', (code) =>
      failed(new Error(`The site did not start (exit ${code}).\n${complaints}`)),
    )
  })
  return {
    site,
    async stop() {
      if (script.exitCode !== null) return
      const gone = new Promise((done) => script.on('exit', done))
      script.stdin!.end()
      await gone
    },
  }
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
