import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { testPorts } from '../ports'

/*
 * The real API and the real web app, side by side. Shared by playwright.config.ts, start-api.mjs and the specs.
 * Everything the API needs is passed as a real environment variable, so api/.env (the developer's own database) is never
 * read for these settings: real environment variables win over .env.
 */
const HERE = path.dirname(fileURLToPath(import.meta.url))

export const API_DIR = path.resolve(HERE, '../../../api')
export const RUN_DIR = path.join(HERE, '.run')
export const MAIN_DB = path.join(RUN_DIR, 'main.sqlite')
export const LOGS_DB = path.join(RUN_DIR, 'logs.sqlite')

// free ones on this machine (../ports.ts); the phone's own API and Laravel use the API port +10 and +20
const PORTS = testPorts({ E2E_API_PORT: { default: 8121, offsets: [0, 10, 20] }, E2E_WEB_PORT: { default: 4191 } })
export const API_PORT = PORTS.E2E_API_PORT
export const WEB_PORT = PORTS.E2E_WEB_PORT
export const API_ORIGIN = `http://127.0.0.1:${API_PORT}`
export const WEB_ORIGIN = `http://127.0.0.1:${WEB_PORT}`

/** The settings of the API under test. */
export const apiEnv: Record<string, string> = {
  APP_ENV: 'local',
  APP_DEBUG: 'false',
  APP_KEY: 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
  APP_URL: API_ORIGIN,
  FRONTEND_URL: WEB_ORIGIN,
  DB_DRIVER: 'sqlite',
  DB_CONNECTION: 'sqlite',
  DB_DATABASE: MAIN_DB,
  LOGS_DB_CONNECTION: 'sqlite',
  LOGS_DB_DATABASE: LOGS_DB,
  SESSION_DRIVER: 'array',
  CACHE_STORE: 'database',
  QUEUE_CONNECTION: 'sync',
  MAIL_MAILER: 'log',
  // every journey signs in from this one address: the sign-in limits (5 and 3 a minute) would turn later ones away
  AUTH_SIGN_INS_PER_MINUTE: '120',
  AUTH_CODES_PER_MINUTE: '120',
  // SMS: written to the log, never sent.
  SMS_DRIVER: 'log',
  // The demo organization (Kilima Retail) and its users are what the journeys work in.
  DEMO_SEED: 'true',
  MODULE_APPROVALS: 'true',
  LOG_CHANNEL: 'single',
  PHP_CLI_SERVER_WORKERS: '4',
}

/** An organization owner seeded by DemoSeeder, signed in with a password and the demo authenticator code. */
export const OWNER = { username: 'amina.j', password: 'password', org: 'kilima-retail', orgName: 'Kilima Retail' }

/** The demo's viewer at Arusha Branch (Rehema Mrema): no authenticator, so the second step is the emailed code, 123456 locally (FixedOtp). */
export const VIEWER = { username: 'rehema.m', password: 'password', code: '123456' }

/** The signed-in browser state of each user, written once per run by auth.setup.ts (the journeys share it). */
export const OWNER_STATE = path.join(RUN_DIR, 'owner.json')
export const VIEWER_STATE = path.join(RUN_DIR, 'viewer.json')
