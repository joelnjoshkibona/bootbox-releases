import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join, relative } from 'node:path'
import { describe, expect, it } from 'vitest'
import { loadModules, defineModule } from '@/app/modules'

/*
 * A module a product replaces does not load: the platform (src/app, src/components) never imports a module's code, only
 * its types, so nothing of the replaced module runs through the platform; and a module.ts only declares, so loading it
 * (every module.ts is read to learn what it replaces) runs nothing. Its one-off wiring sits in `setup`, which runs for
 * the modules that are kept.
 */
const SRC = join(__dirname, '..', '..', 'src')
const walk = (dir: string): string[] =>
  readdirSync(dir).flatMap((f) => {
    const p = join(dir, f)
    return statSync(p).isDirectory() ? walk(p) : /\.(ts|vue)$/.test(p) ? [p] : []
  })
const files = (dir: string) => walk(join(SRC, dir)).map((p) => ({ path: relative(SRC, p), text: readFileSync(p, 'utf8') }))

describe('a replaced module does not load', () => {
  it('the platform imports only the types of a module', () => {
    const found = [...files('app'), ...files('components')].flatMap((f) =>
      [...f.text.matchAll(/^\s*(import|export)\s+(?!type\s)[^;\n]*from\s+'@\/modules\/[^']+'/gm)].map((m) => `${f.path}: ${m[0].trim()}`),
    )
    expect(found).toEqual([])
  })

  it('a module.ts imports nothing for its side effects', () => {
    const found = walk(join(SRC, 'modules'))
      .filter((p) => p.endsWith('/module.ts'))
      .flatMap((p) => [...readFileSync(p, 'utf8').matchAll(/^import\s+'[^']+'/gm)].map((m) => `${relative(SRC, p)}: ${m[0]}`))
    expect(found).toEqual([])
  })

  it('leaves out a replaced module, whatever order the folders are in', () => {
    const found = {
      'a/module.ts': { default: defineModule({ key: 'Badges', replaces: ['Users'] }) },
      'b/module.ts': { default: defineModule({ key: 'Users', setup: () => { throw new Error('a replaced module ran') } }) },
    }
    const mods = loadModules(found)
    expect(mods.map((m) => m.key)).toEqual(['Badges'])
    for (const m of mods) m.setup?.()
  })
})
