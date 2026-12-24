// Runs every web check the way CI does, faster: type-check, lint and unit tests side by side,
// then the visual tests once they all pass. Usage: `npm run check` (add `-- --no-visual` to skip
// the visual tests while iterating). Exits non-zero if any step fails.
import { spawn } from 'node:child_process'

const run = (script) =>
  new Promise((resolve) => {
    const started = Date.now()
    const child = spawn('npm', ['run', '--silent', script], { stdio: ['ignore', 'pipe', 'pipe'] })
    let out = ''
    child.stdout.on('data', (d) => (out += d))
    child.stderr.on('data', (d) => (out += d))
    child.on('close', (code) => resolve({ script, code, out, secs: ((Date.now() - started) / 1000).toFixed(1) }))
  })

const report = ({ script, code, out, secs }) => {
  console.log(`\n── ${script}: ${code === 0 ? 'passed' : 'FAILED'} (${secs}s)`)
  if (code !== 0) console.log(out.trimEnd())
  return code === 0
}

const fast = await Promise.all(['typecheck', 'lint', 'test:unit'].map(run))
const fastOk = fast.map(report).every(Boolean)

if (!fastOk) process.exit(1)
if (process.argv.includes('--no-visual')) process.exit(0)

const visual = await run('test:visual')
process.exit(report(visual) ? 0 : 1)
