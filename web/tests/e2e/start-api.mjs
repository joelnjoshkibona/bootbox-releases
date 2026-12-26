// Starts the API the e2e spec talks to: a fresh SQLite database, migrated and seeded (the demo organizations
// and users) and a storage folder of the run's own (uploads, logs, compiled views), then PHP's built-in server on E2E_API_PORT. Playwright runs this as a webServer and stops it afterwards.
// The settings come from the environment (see env.ts); the built-in server is used directly because `artisan serve`
// strips the variables it does not know when a .env exists.
import { spawn, spawnSync } from 'node:child_process'
import { mkdirSync, rmSync, writeFileSync } from 'node:fs'
import path from 'node:path'

const { E2E_API_DIR: api, E2E_RUN_DIR: run, E2E_API_PORT: port, DB_DATABASE, LOGS_DB_DATABASE } = process.env
if (!api || !run || !port || !DB_DATABASE || !LOGS_DB_DATABASE) throw new Error('start-api.mjs is started by playwright.config.ts')

rmSync(run, { recursive: true, force: true })
mkdirSync(run, { recursive: true })
for (const file of [DB_DATABASE, LOGS_DB_DATABASE]) writeFileSync(file, '')
const storage = path.join(run, 'storage')
for (const dir of ['app/private', 'app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs']) mkdirSync(path.join(storage, dir), { recursive: true })
// Laravel reads LARAVEL_STORAGE_PATH from $_ENV, which PHP fills only when variables_order has an E
const env = { ...process.env, LARAVEL_STORAGE_PATH: storage }
const PHP = ['-d', 'variables_order=EGPCS']

const migrate = spawnSync('php', [...PHP, 'artisan', 'db:migrate', '--fresh', '--seed'], { cwd: api, env, stdio: 'inherit' })
if (migrate.status !== 0) process.exit(migrate.status ?? 1)

const router = path.join(api, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')
const server = spawn('php', [...PHP, '-S', `127.0.0.1:${port}`, router], { cwd: path.join(api, 'public'), env, stdio: ['ignore', 'inherit', 'pipe'] })
// The built-in server logs every connection and request on stderr; only what isn't routine (5xx, PHP errors) is passed on.
const routine = / (Accepted|Closing)$|\[[1-4]\d\d\]: /
server.stderr.setEncoding('utf8')
server.stderr.on('data', (chunk) => {
  for (const line of chunk.split('\n')) if (line.trim() && !routine.test(line)) process.stderr.write(line + '\n')
})
const stop = () => server.kill('SIGTERM')
process.on('SIGTERM', stop)
process.on('SIGINT', stop)
process.on('exit', stop)
server.on('exit', (code) => process.exit(code ?? 0))
