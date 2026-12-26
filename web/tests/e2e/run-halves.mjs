// The end-to-end tests in two halves at once (npm run test:e2e:halves; the local CI's e2e job). Each half is a Playwright
// run of its own with E2E_HALF=1 or 2 (env.ts, halves.ts): its own API and web ports, databases, sign-ins, storage,
// results and Vite cache. The run fails when either half does, and ends by naming the half and the tests that failed.
//
// Both at once need about 3.5 GB. With less than 5 GB available they run one after the other, and so they do with
// E2E_ONE_BY_ONE=1. Arguments go to both runs.
import { spawn } from 'node:child_process'
import { readFileSync } from 'node:fs'
import path from 'node:path'
import { createInterface } from 'node:readline'
import { fileURLToPath } from 'node:url'

const WEB = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')
const ENOUGH_GB = 5

/** The memory programs can still take, in GB; null where the system does not say (then it is taken to be enough). */
function availableGb() {
  try {
    const kb = /^MemAvailable:\s+(\d+)/m.exec(readFileSync('/proc/meminfo', 'utf8'))?.[1]
    return kb ? Number(kb) / 1024 / 1024 : null
  } catch {
    return null
  }
}

const running = new Set()
function run(half) {
  const env = { ...process.env, E2E_HALF: String(half) }
  if (half === 2) {
    // the ports given (the local CI's) are the first half's: the second reserves a free pair of its own (tests/ports.ts)
    delete env.E2E_API_PORT
    delete env.E2E_WEB_PORT
  }
  const started = Date.now()
  const child = spawn(path.join(WEB, 'node_modules/.bin/playwright'), ['test', '-c', 'tests/e2e/playwright.config.ts', ...process.argv.slice(2)], { cwd: WEB, env, stdio: ['ignore', 'pipe', 'pipe'] })
  running.add(child)
  const failed = []
  let summing = false
  const say = (line) => {
    console.log(`[half ${half}] ${line}`)
    // Playwright's closing summary: "  2 failed", then a line per test
    if (/^\s+\d+ (failed|interrupted)$/.test(line)) summing = true
    else if (summing && line.includes('›')) failed.push(line.trim().replace(/[\s─]+$/, ''))
    else summing = false
  }
  for (const out of [child.stdout, child.stderr]) createInterface({ input: out }).on('line', say)
  return new Promise((done) => {
    let ended = false
    const end = (code) => {
      if (ended) return
      ended = true
      running.delete(child)
      done({ half, ok: code === 0, failed, seconds: Math.round((Date.now() - started) / 1000) })
    }
    child.on('error', (e) => {
      console.error(`[half ${half}] ${e.message}`)
      end(1)
    })
    child.on('close', end)
  })
}

for (const signal of ['SIGINT', 'SIGTERM']) {
  process.on(signal, () => {
    for (const child of running) child.kill(signal)
    process.exitCode = 1
  })
}

const free = availableGb()
const short = free !== null && free < ENOUGH_GB
const oneByOne = process.env.E2E_ONE_BY_ONE === '1' || short
if (oneByOne) console.log(`The two halves run one after the other: ${process.env.E2E_ONE_BY_ONE === '1' ? 'E2E_ONE_BY_ONE=1' : `${free.toFixed(1)} GB of memory is available, less than ${ENOUGH_GB}`}.`)
else console.log(`The two halves run at once${free === null ? '' : ` (${free.toFixed(1)} GB of memory is available)`}.`)

const results = oneByOne ? [await run(1), await run(2)] : await Promise.all([run(1), run(2)])
console.log('')
for (const r of results) {
  console.log(`Half ${r.half}: ${r.ok ? 'passed' : 'FAILED'} (${r.seconds}s)`)
  for (const test of r.failed) console.log(`  ${test}`)
}
if (results.some((r) => !r.ok)) process.exitCode = 1
