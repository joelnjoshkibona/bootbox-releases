import { execFileSync } from 'node:child_process'
import { closeSync, mkdirSync, openSync, readFileSync, rmSync, writeSync } from 'node:fs'
import { homedir } from 'node:os'
import path from 'node:path'

/*
 * Ports for the test servers. Other projects on this machine run their tests too, often on the same defaults, so each
 * port is first reserved, then checked free; one that is taken moves up by 100 with its offsets (the phone's own API at
 * +10, its Laravel at +20) until the whole set is free. A port given in its variable is used as it is.
 *
 * A reservation is a file named by the port in ~/.cache/test-ports holding the process that took it, shared with
 * tools/ci/run.py and tools/examples/check.sh. It goes when that process ends; one left by a process that is gone is
 * taken over. The chosen port goes into its variable, so Playwright's workers and the servers it starts read the same one.
 *
 * phone/ui/tests/ports.ts is the same file: a phone-only product has no web/.
 */
export type PortWish = { default: number; offsets?: number[] }

const DIR = path.join(process.env.XDG_CACHE_HOME || path.join(homedir(), '.cache'), 'test-ports')
const mine = new Set<string>()
let releasing = false

function alive(pid: number): boolean {
  try {
    process.kill(pid, 0)
    return true
  } catch (e) {
    return (e as NodeJS.ErrnoException).code === 'EPERM'
  }
}

function reserve(port: number | string): boolean {
  mkdirSync(DIR, { recursive: true })
  const file = path.join(DIR, String(port))
  for (let attempt = 0; attempt < 2; attempt++) {
    try {
      const fd = openSync(file, 'wx')
      writeSync(fd, String(process.pid))
      closeSync(fd)
      mine.add(file)
      return true
    } catch {
      let owner = 0
      try {
        owner = Number(readFileSync(file, 'utf8').trim())
      } catch {
        continue // released meanwhile
      }
      if (owner && alive(owner)) return false
      rmSync(file, { force: true }) // its process is gone
    }
  }
  return false
}

function release(ports: (number | string)[]) {
  for (const p of ports) {
    const file = path.join(DIR, String(p))
    if (mine.delete(file)) rmSync(file, { force: true })
  }
}

// Binding is asynchronous in Node and a Playwright config is read synchronously: a child process tries each port.
const BIND = `const net = require('net')
Promise.all(process.argv.slice(1).map((p) => new Promise((done) => {
  const s = net.createServer()
  s.once('error', () => done(p))
  s.listen(Number(p), '127.0.0.1', () => s.close(() => done(null)))
}))).then((busy) => console.log(busy.filter(Boolean).join(' ')))`

function busy(ports: number[]): boolean {
  return execFileSync(process.execPath, ['-e', BIND, ...ports.map(String)], { encoding: 'utf8' }).trim() !== ''
}

/** The ports for these variables: each one's own value when it is set, else the first free set from its default. */
export function testPorts<K extends string>(wishes: Record<K, PortWish>): Record<K, number> {
  const chosen = {} as Record<K, number>
  for (const name of Object.keys(wishes) as K[]) {
    const given = process.env[name]
    if (given) {
      chosen[name] = Number(given)
      continue
    }
    const { default: start, offsets = [0] } = wishes[name]
    let port = start
    for (;; port += 100) {
      if (port > start + 100 * 50) throw new Error(`No free ports for ${name} from ${start}: set ${name} to one.`)
      const want = offsets.map((o) => port + o)
      const got: number[] = []
      for (const p of want) {
        if (!reserve(p)) break
        got.push(p)
      }
      if (got.length === want.length && !busy(want)) break
      release(got)
    }
    if (port !== start) console.log(`${name}=${port} (${start} is in use here)`)
    process.env[name] = String(port)
    chosen[name] = port
  }
  return chosen
}

/**
 * One run at a time on an emulator or a phone: two would stop and replace each other's app. Reserved as a port is, by the
 * device's serial; a run that finds it taken waits its turn, up to a quarter of an hour.
 */
export function holdDevice(serial: string): void {
  if (process.env.E2E_DEVICE_HELD === serial) return // Playwright's workers read the config again
  for (let waited = 0; !reserve(serial); waited += 5) {
    if (waited === 0) console.log(`${serial} is in use by another test run: waiting for it to finish`)
    if (waited >= 900) throw new Error(`${serial} is still in use by another test run after 15 minutes: start a second emulator and name it in ANDROID_SERIAL.`)
    Atomics.wait(new Int32Array(new SharedArrayBuffer(4)), 0, 0, 5000)
  }
  process.env.E2E_DEVICE_HELD = serial
}

process.on('exit', () => {
  if (releasing) return
  releasing = true
  release([...mine].map((f) => path.basename(f)))
})
