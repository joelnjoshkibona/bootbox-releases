// Starts the phone's own Laravel (phone/) for the on-the-phone and sync end-to-end runs: a fresh SQLite database,
// migrated, then PHP's built-in server on E2E_LOCAL_PORT. The interface's dev server sends /api/local to it, as the
// app's web view does on a phone. Playwright runs this as a webServer and stops it afterwards.
import { spawn, spawnSync } from 'node:child_process'
import { mkdirSync, rmSync, writeFileSync } from 'node:fs'
import path from 'node:path'

const { E2E_PHONE_DIR: app, E2E_LOCAL_PORT: port, DB_DATABASE } = process.env
if (!app || !port || !DB_DATABASE) throw new Error('start-phone.mjs is started by playwright.config.ts')

rmSync(path.dirname(DB_DATABASE), { recursive: true, force: true })
mkdirSync(path.dirname(DB_DATABASE), { recursive: true })
writeFileSync(DB_DATABASE, '')
rmSync(path.join(app, 'storage/app/backups'), { recursive: true, force: true })

const migrate = spawnSync('php', ['artisan', 'migrate', '--force'], { cwd: app, env: process.env, stdio: 'inherit' })
if (migrate.status !== 0) process.exit(migrate.status ?? 1)

const router = path.join(app, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')
const server = spawn('php', ['-S', `127.0.0.1:${port}`, router], { cwd: path.join(app, 'public'), env: process.env, stdio: ['ignore', 'inherit', 'pipe'] })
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
