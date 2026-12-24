import { defineConfig } from '@playwright/test'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { testPorts } from '../ports'

/**
 * The web app end to end with no server of its own: what a product whose web app talks to another server runs.
 * Only the interface's dev server; the API URL points at a port nobody answers, so the app must start, and show its
 * Sign in screen, without its server. The full suite against Bootbox's API is tests/e2e (npm run test:e2e).
 *
 *   npm run test:shell
 */
const WEB = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')
// free ones on this machine (../ports.ts); NOBODY is the server that is not there
const { E2E_SHELL_PORT: PORT, E2E_NO_SERVER_PORT: NOBODY } = testPorts({ E2E_SHELL_PORT: { default: 4183 }, E2E_NO_SERVER_PORT: { default: 8149 } })

export default defineConfig({
  testDir: '.',
  testMatch: ['shell.spec.ts'],
  outputDir: '../../test-results/shell',
  workers: 1,
  timeout: 120_000,
  reporter: [['list']],
  use: { baseURL: `http://127.0.0.1:${PORT}`, viewport: { width: 1280, height: 900 }, timezoneId: 'Africa/Dar_es_Salaam', locale: 'en-US' },
  webServer: {
    command: `npx vite --port ${PORT} --strictPort --host 127.0.0.1`,
    cwd: WEB,
    env: { VITE_API_URL: `http://127.0.0.1:${NOBODY}/api` },
    url: `http://127.0.0.1:${PORT}`,
    reuseExistingServer: false,
    timeout: 120_000,
  },
})
