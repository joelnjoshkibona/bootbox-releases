import { existsSync, readdirSync, readFileSync, statSync } from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'
import { modules } from '../../src/app/modules'

/** On the phone: its own app, sharing no code with the web app; its modules declare themselves. */
const SRC = path.resolve(__dirname, '../../src')
const files = (dir: string): string[] => readdirSync(dir).flatMap((f) => {
  const p = path.join(dir, f)
  return statSync(p).isDirectory() ? files(p) : /\.(vue|ts)$/.test(f) ? [p] : []
})

describe('the phone app is its own app', () => {
  it('imports only its own code and its libraries', () => {
    const outside: string[] = []
    for (const f of files(SRC)) {
      for (const m of readFileSync(f, 'utf8').matchAll(/(?:from\s+|import\s*\(\s*)['"]([^'"]+)['"]/g)) {
        const spec = m[1]
        if (spec.startsWith('.')) {
          if (!path.resolve(path.dirname(f), spec).startsWith(SRC)) outside.push(`${path.relative(SRC, f)}: ${spec}`)
        } else if (spec.startsWith('~') || spec.startsWith('@bootbox/') || /(^|\/)web\//.test(spec)) outside.push(`${path.relative(SRC, f)}: ${spec}`)
      }
    }
    expect(outside).toEqual([])
  })

  it('every module folder declares itself with a unique key, and the router lists none by hand', () => {
    const dirs = readdirSync(path.join(SRC, 'modules'))
    for (const d of dirs) expect(existsSync(path.join(SRC, 'modules', d, 'module.ts')), d).toBe(true)
    const keys = modules.map((m) => m.key)
    expect(new Set(keys).size).toBe(keys.length)
    expect(readFileSync(path.join(SRC, 'app', 'router', 'index.ts'), 'utf8')).not.toMatch(/@\/modules\//)
  })
})
