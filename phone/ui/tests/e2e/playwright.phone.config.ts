import { defineConfig, devices } from '@playwright/test'
import { tmpdir } from 'node:os'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { testPorts } from '../ports'

/**
 * The phone app end to end with no server of its own: what a phone-only product, whose server is another one,
 * runs. Only the phone's own Laravel (start-phone.mjs) and the interface's dev server; the API URL points at a port
 * nobody answers, so the app must start, and show its first screen, without its server.
 *
 *   cd ui && npx playwright test -c tests/e2e/playwright.phone.config.ts            (connected: Sign in)
 *   E2E_DATA_MODE=phone npx playwright test -c tests/e2e/playwright.phone.config.ts            (on the phone: Home)
 */
type Mode = 'connected' | 'phone'
const MODE = (process.env.E2E_DATA_MODE ?? 'connected') as Mode
const SPA = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')
const PHONE_APP = path.resolve(SPA, '..')
// free ones on this machine (../ports.ts); NOBODY is the server that is not there
const { E2E_PHONE_PORT: PHONE_PORT, E2E_LOCAL_PORT: LOCAL_PORT, E2E_NO_SERVER_PORT: NOBODY } = testPorts({ E2E_PHONE_PORT: { default: 4193 }, E2E_LOCAL_PORT: { default: 8143 }, E2E_NO_SERVER_PORT: { default: 8149 } })
const RUN = path.join(tmpdir(), `bootbox-phone-only-${MODE}`)

export default defineConfig({
  testDir: '.',
  testMatch: ['shell.spec.ts'],
  outputDir: `../../test-results/e2e-phone-only-${MODE}`,
  workers: 1,
  timeout: 120_000,
  reporter: [['list']],
  use: { ...devices['Pixel 7'], baseURL: `http://127.0.0.1:${PHONE_PORT}`, timezoneId: 'Africa/Dar_es_Salaam', locale: 'en-US' },
  webServer: [
    {
      command: 'node tests/e2e/start-phone.mjs',
      cwd: SPA,
      env: { E2E_PHONE_DIR: PHONE_APP, E2E_LOCAL_PORT: String(LOCAL_PORT), APP_ENV: 'local', APP_DEBUG: 'false', APP_NAME: 'Bootbox', APP_KEY: 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=', APP_DATA_MODE: MODE, DB_CONNECTION: 'sqlite', DB_DATABASE: path.join(RUN, 'phone.sqlite'), SESSION_DRIVER: 'array', CACHE_STORE: 'array', LOG_CHANNEL: 'stderr' },
      url: `http://127.0.0.1:${LOCAL_PORT}/up`,
      reuseExistingServer: false,
      timeout: 120_000,
    },
    {
      command: `npx vite --port ${PHONE_PORT} --strictPort --host 127.0.0.1`,
      cwd: SPA,
      env: { VITE_API_URL: `http://127.0.0.1:${NOBODY}/api`, VITE_DATA_MODE: MODE, E2E_LOCAL_URL: `http://127.0.0.1:${LOCAL_PORT}` },
      url: `http://127.0.0.1:${PHONE_PORT}`,
      reuseExistingServer: false,
      timeout: 120_000,
    },
  ],
})
