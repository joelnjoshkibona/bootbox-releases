import { defineConfig, devices } from '@playwright/test'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { API_DIR, API_ORIGIN, API_PORT, RUN_DIR, apiEnv } from '../../../../web/tests/e2e/env'
import { testPorts } from '../ports'

/**
 * The phone app end to end: its interface (Vite dev server, a phone-sized Chromium) in one data mode, chosen by
 * E2E_DATA_MODE:
 *
 *   connected (default)  against the real API on a fresh, seeded SQLite database (the web's start-api.mjs)   core.spec.ts, lock.spec.ts
 *   sync                 the API, plus the phone's own Laravel on a fresh database (start-phone.mjs)        sync.spec.ts
 *   phone                the phone's own Laravel only: no server                                             phone.spec.ts
 *
 *   cd phone/ui && npm run test:e2e          E2E_DATA_MODE=sync npm run test:e2e
 */
type Mode = 'connected' | 'sync' | 'phone'
const MODE = (process.env.E2E_DATA_MODE ?? 'connected') as Mode
const SPA = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')
const WEB = path.resolve(SPA, '../../web')
const PHONE_APP = path.resolve(SPA, '..')
const PHONE_PORT = testPorts({ E2E_PHONE_PORT: { default: 4192 } }).E2E_PHONE_PORT // a free one (../ports.ts)
const LOCAL_PORT = Number(process.env.E2E_LOCAL_PORT ?? API_PORT + 20) // 8141 by default; follows a moved API port, never meeting the phone API (+10)
const PHONE_API_PORT = API_PORT + 10
const PHONE_API = API_ORIGIN.replace(String(API_PORT), String(PHONE_API_PORT))
const RUN = path.join(RUN_DIR, `phone-${MODE}`)

const api = {
  command: 'node tests/e2e/start-api.mjs',
  cwd: WEB,
  env: { ...apiEnv, FRONTEND_URL: `http://127.0.0.1:${PHONE_PORT}`, E2E_API_DIR: API_DIR, E2E_RUN_DIR: path.join(RUN, 'api'), E2E_API_PORT: String(PHONE_API_PORT), DB_DATABASE: path.join(RUN, 'api', 'main.sqlite'), LOGS_DB_DATABASE: path.join(RUN, 'api', 'logs.sqlite') },
  url: `${PHONE_API}/up`,
  reuseExistingServer: false,
  timeout: 240_000,
}
const phoneServer = {
  command: 'node tests/e2e/start-phone.mjs',
  cwd: SPA,
  env: { E2E_PHONE_DIR: PHONE_APP, E2E_LOCAL_PORT: String(LOCAL_PORT), APP_ENV: 'local', APP_DEBUG: 'false', APP_NAME: 'Bootbox', APP_KEY: 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=', APP_DATA_MODE: MODE, DB_CONNECTION: 'sqlite', DB_DATABASE: path.join(RUN, 'phone', 'phone.sqlite'), SESSION_DRIVER: 'array', CACHE_STORE: 'array', LOG_CHANNEL: 'stderr', PHP_CLI_SERVER_WORKERS: '4' },
  url: `http://127.0.0.1:${LOCAL_PORT}/up`,
  reuseExistingServer: false,
  timeout: 120_000,
}
const vite = {
  command: `npx vite --port ${PHONE_PORT} --strictPort --host 127.0.0.1`,
  cwd: SPA,
  // the phone's own server runs in every mode (the app lock keeps its PIN there); VITE_LOCK switches the lock on in a browser
  env: { VITE_API_URL: `${PHONE_API}/api`, VITE_DATA_MODE: MODE, VITE_LOCK: '1', E2E_LOCAL_URL: `http://127.0.0.1:${LOCAL_PORT}` },
  url: `http://127.0.0.1:${PHONE_PORT}`,
  reuseExistingServer: false,
  timeout: 120_000,
}

export default defineConfig({
  testDir: '.',
  testMatch: { connected: ['core.spec.ts', 'lock.spec.ts', 'start.spec.ts', 'help.spec.ts', 'lists.spec.ts', 'account.spec.ts', 'two-step-required.spec.ts', 'users-approvals.spec.ts', 'organization.spec.ts', 'example-*.spec.ts'], sync: ['sync.spec.ts', 'sync-example-*.spec.ts'], phone: ['phone.spec.ts', 'help.spec.ts', 'phone-example-*.spec.ts'] }[MODE],
  outputDir: `../../test-results/e2e-${MODE}`,
  workers: 1,
  timeout: 180_000,
  reporter: [['list']],
  use: { ...devices['Pixel 7'], baseURL: `http://127.0.0.1:${PHONE_PORT}`, timezoneId: 'Africa/Dar_es_Salaam', locale: 'en-US', acceptDownloads: true },
  webServer: { connected: [api, phoneServer, vite], sync: [api, phoneServer, vite], phone: [phoneServer, vite] }[MODE],
})
