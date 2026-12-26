import { defineConfig } from '@playwright/test'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { API_DIR, API_ORIGIN, API_PORT, HALF, OF_HALF, RUN_DIR, WEB_ORIGIN, WEB_PORT, apiEnv } from './env'
import { specsOf } from './halves'

const WEB = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')

/**
 * End to end: the real web app (Vite dev server) against the real API (PHP built-in server, fresh seeded SQLite).
 * Nothing is mocked except what cannot run offline by choice (set E2E_STUB_TURNSTILE=1 to answer Cloudflare's script with a
 * stub; the API still verifies the token with Cloudflare unless you also run it with a secret it accepts offline, so the
 * default is the real widget and needs internet).
 *
 *   cd web && npm run test:e2e              every spec, one after the other; name a spec for one
 *   cd web && npm run test:e2e:halves       every spec, in two halves at once (run-halves.mjs)
 *   E2E_HALF=1 npm run test:e2e             one half
 *
 * (needs: php 8.3 + pdo_sqlite, `composer install` in api/, `npm ci`, chromium)
 */
export default defineConfig({
  testDir: '.',
  outputDir: `../../test-results/e2e${OF_HALF}`,
  fullyParallel: false,
  workers: 1,
  retries: 0,
  timeout: 120_000,
  // With CI set (the local runner) the HTML report is kept too: npx playwright show-report playwright-report/e2e (or e2e-1, e2e-2).
  reporter: process.env.CI ? [['list'], ['html', { open: 'never', outputFolder: `../../playwright-report/e2e${OF_HALF}` }]] : [['list']],
  use: {
    baseURL: WEB_ORIGIN,
    viewport: { width: 1280, height: 900 },
    colorScheme: 'light',
    timezoneId: 'Africa/Dar_es_Salaam',
    locale: 'en-US',
    // A failed run under the local CI runner keeps its trace (network, console, DOM per step): npx playwright show-trace.
    trace: process.env.CI ? 'retain-on-failure' : 'off',
  },
  // setup signs the owner, the admin and the viewer in once (auth.setup.ts); the journeys reuse their sessions. One worker:
  // the journeys share one database, and each puts back what it changed, so they pass in any order and in either half.
  projects: [
    { name: 'setup', testMatch: 'auth.setup.ts' },
    { name: 'e2e', testMatch: HALF ? specsOf(HALF) : '*.spec.ts', dependencies: ['setup'] },
  ],
  webServer: [
    {
      command: 'node tests/e2e/start-api.mjs',
      cwd: WEB,
      env: { ...apiEnv, E2E_API_DIR: API_DIR, E2E_RUN_DIR: RUN_DIR, E2E_API_PORT: String(API_PORT) },
      url: `${API_ORIGIN}/up`,
      reuseExistingServer: false,
      timeout: 240_000,
      gracefulShutdown: { signal: 'SIGTERM', timeout: 5000 },
    },
    {
      command: `npx vite --host 127.0.0.1 --port ${WEB_PORT} --strictPort`,
      cwd: WEB,
      env: { VITE_API_URL: `${API_ORIGIN}/api`, ...(HALF ? { E2E_VITE_CACHE_DIR: `node_modules/.vite${OF_HALF}` } : {}) },
      url: `${WEB_ORIGIN}/`,
      reuseExistingServer: false,
      timeout: 120_000,
      gracefulShutdown: { signal: 'SIGTERM', timeout: 5000 },
    },
  ],
})
