import { execFileSync } from 'node:child_process'
import { existsSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { defineConfig } from '@playwright/test'
import { holdDevice } from '../ports'
import { API_DIR, API_ORIGIN, API_PORT, RUN_DIR, apiEnv } from '../../../../web/tests/e2e/env'

/**
 * The phone app end to end ON AN EMULATOR: the same specs as playwright.config.ts, in the real app (a debug APK of
 * this branch, built and installed fresh for the data mode by scripts/emulator-build.sh), driven through its WebView.
 * The app's own Laravel runs inside it (its lock, its database, its sync queue); the API runs here, reached through
 * `adb reverse`. Needs a running emulator (`adb devices`); ANDROID_SERIAL picks one.
 *
 *   cd phone/ui && npm run test:emulator          E2E_DATA_MODE=sync npm run test:emulator
 *
 * E2E_SKIP_BUILD=1 reuses the app already installed (built for the same mode and API port).
 */
type Mode = 'connected' | 'sync' | 'phone'
const MODE = (process.env.E2E_DATA_MODE ?? 'connected') as Mode
const HERE = path.dirname(fileURLToPath(import.meta.url))
const PHONE = path.resolve(HERE, '../../..')
const WEB = path.resolve(PHONE, '../web')
const PHONE_API_PORT = API_PORT + 10
const PHONE_API = API_ORIGIN.replace(String(API_PORT), String(PHONE_API_PORT))
const RUN = path.join(RUN_DIR, `emulator-${MODE}`)

process.env.E2E_EMULATOR = '1' // tests/e2e/phone-test.ts: `page` is the app
// The phone app's packages (its own) must be installed before Playwright starts: installed later (by the build
// below) they give the tests a second copy of @playwright/test ("did not expect test.describe() to be called here").
if (!existsSync(path.join(path.dirname(fileURLToPath(import.meta.url)), '../../node_modules/@playwright/test'))) {
  throw new Error('The phone app has no packages yet: run `npm ci` in phone/ui first.')
}
// The device: ANDROID_SERIAL, else the first emulator adb lists, never a phone plugged in over USB (the owner's own phone
// was driven once, taken as the first device). Set here once, so the build, adb reverse and Playwright use the same one.
if (!process.env.ANDROID_SERIAL) {
  const serial = execFileSync('adb', ['devices'], { encoding: 'utf8' }).split('\n').map((l) => l.split('\t')).find(([s, state]) => /^emulator-\d+$/.test(s) && state?.trim() === 'device')?.[0]
  if (!serial) throw new Error('No emulator is running (adb devices); ANDROID_SERIAL names another device.')
  process.env.ANDROID_SERIAL = serial
}
holdDevice(process.env.ANDROID_SERIAL)
if (process.env.E2E_SKIP_BUILD !== '1' && !process.env.E2E_EMULATOR_BUILT) {
  // once per run (the config is read again by each worker; the variable is inherited)
  execFileSync(path.join(PHONE, 'scripts/emulator-build.sh'), [MODE, `http://localhost:${PHONE_API_PORT}/api`], { stdio: 'inherit' })
  process.env.E2E_EMULATOR_BUILT = '1'
}
// the app reaches the API on its own localhost (an emulator restart forgets this)
if (MODE !== 'phone') execFileSync('adb', ['-s', process.env.ANDROID_SERIAL, 'reverse', `tcp:${PHONE_API_PORT}`, `tcp:${PHONE_API_PORT}`], { stdio: 'inherit' })

const api = {
  command: 'node tests/e2e/start-api.mjs',
  cwd: WEB,
  // the app's pages come from its own server, http://127.0.0.1 inside the phone
  env: { ...apiEnv, FRONTEND_URL: 'http://127.0.0.1', E2E_API_DIR: API_DIR, E2E_RUN_DIR: path.join(RUN, 'api'), E2E_API_PORT: String(PHONE_API_PORT), DB_DATABASE: path.join(RUN, 'api', 'main.sqlite'), LOGS_DB_DATABASE: path.join(RUN, 'api', 'logs.sqlite') },
  url: `${PHONE_API}/up`,
  reuseExistingServer: false,
  timeout: 240_000,
}

export default defineConfig({
  testDir: '.',
  testMatch: { connected: ['core.spec.ts', 'lock.spec.ts', 'start.spec.ts', 'help.spec.ts', 'account.spec.ts', 'two-step-required.spec.ts', 'users-approvals.spec.ts', 'organization.spec.ts', 'example-*.spec.ts'], sync: ['sync.spec.ts', 'sync-example-*.spec.ts'], phone: ['phone.spec.ts', 'help.spec.ts', 'phone-example-*.spec.ts'] }[MODE],
  outputDir: `../../test-results/emulator-${MODE}`,
  workers: 1, // one emulator, one app
  timeout: 300_000,
  expect: { timeout: 15_000 },
  reporter: [['list']],
  use: { screenshot: 'only-on-failure', trace: 'off' },
  webServer: MODE === 'phone' ? [] : [api],
})
