import { existsSync, readdirSync, readFileSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'

/**
 * One runner, so a part taken alone still says how to run it: every task of the web app runs through `npm run`, the files behind them sit in scripts/, and the
 * README opens with a Commands table that names each task, no more and no fewer.
 */
const ROOT = join(__dirname, '../..')
const readme = readFileSync(join(ROOT, 'README.md'), 'utf8')
const scripts: Record<string, string> = JSON.parse(readFileSync(join(ROOT, 'package.json'), 'utf8')).scripts
const rows = [...readme.matchAll(/^\|\s*`npm run ([^\s`]+)[^`]*`\s*\|/gm)].map((m) => m[1])

describe('the web app has one runner', () => {
  it('names the same tasks in the table and in package.json', () => {
    expect(Object.keys(scripts).filter((t) => !rows.includes(t)), 'tasks the table does not name').toEqual([])
    expect(rows.filter((t) => !(t in scripts)), 'rows package.json does not have').toEqual([])
  })

  it('runs every file in scripts/ from a task or from another script', () => {
    const dir = join(ROOT, 'scripts')
    const files = existsSync(dir) ? readdirSync(dir).filter((f) => !/\.d\.m?ts$/.test(f)) : []
    const callers = [...Object.values(scripts), ...files.map((f) => readFileSync(join(dir, f), 'utf8'))].join('\n')
    expect(files.filter((f) => !callers.includes(f.replace(/\.[^.]+$/, ''))), 'a script nothing runs').toEqual([])
  })
})
