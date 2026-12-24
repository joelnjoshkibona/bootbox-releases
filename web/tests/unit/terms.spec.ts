import { existsSync, readdirSync, readFileSync } from 'node:fs'
import { join, resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { platformMessages } from '@/app/i18n'
import { LINKED_TERM, leaves } from '@/app/i18n/words'

/* A platform message that means an organization or a location links the term (@:{'terms.location'}) so a product's
   rename reaches it; one that means something else (the device's position) keeps the plain word and is listed here. */
const MEANS_SOMETHING_ELSE = new Set<string>([
  'locations.details.positionBlocked', // the browser's permission to read the device's position
])

/* A product's own modules say what they like (the same rules as the API's BootboxFiles): with the product's list of
   Bootbox's files (bootbox-files.txt), each namespace whose English file is not on it; without one, the namespaces of
   each web module whose key is one of the API's Custom modules. A web app alone, with no list, reads all its modules. */
function productNamespaces(): Set<string> {
  const web = resolve(__dirname, '../..')
  const custom = resolve(web, '../api/app/Modules/Custom')
  const keys = new Set<string>()
  const walk = (dir: string): void => {
    for (const e of readdirSync(dir, { withFileTypes: true })) {
      const p = join(dir, e.name)
      if (e.isDirectory()) walk(p)
      else if (e.name === 'module.json') keys.add(JSON.parse(readFileSync(p, 'utf8')).key ?? e.parentPath.split(/[\\/]/).pop())
    }
  }
  if (existsSync(custom)) walk(custom)
  const out = new Set<string>()
  const modules = join(web, 'src/modules')
  // the list sits at the product's root: above the web app, or in it when the web app is the product's only part
  const found = ([[join(web, '..'), 'web/'], [web, '']] as const).find(([dir]) => existsSync(join(dir, 'bootbox-files.txt')))
  if (found) {
    const [dir, prefix] = found
    const listed = new Set(readFileSync(join(dir, 'bootbox-files.txt'), 'utf8').split('\n').filter(Boolean))
    for (const m of readdirSync(modules)) {
      const en = join(modules, m, 'locales/en')
      if (existsSync(en)) for (const f of readdirSync(en)) if (!listed.has(`${prefix}src/modules/${m}/locales/en/${f}`)) out.add(f.replace(/\.json$/, ''))
    }
  }
  for (const m of readdirSync(modules)) {
    const def = join(modules, m, 'module.ts')
    const key = existsSync(def) ? /defineModule\(\{[\s\S]*?\bkey:\s*['"]([^'"]+)['"]/.exec(readFileSync(def, 'utf8'))?.[1] : undefined
    const en = join(modules, m, 'locales/en')
    if (key && keys.has(key) && existsSync(en)) readdirSync(en).forEach((f) => out.add(f.replace(/\.json$/, '')))
  }
  return out
}

describe('the platform names its terms', () => {
  it('no English message says location or organization as a plain word', () => {
    const own = productNamespaces()
    const plain = leaves(platformMessages.en)
      .filter(([key]) => !key.startsWith('terms.') && !MEANS_SOMETHING_ELSE.has(key) && !own.has(key.split('.')[0]))
      .filter(([, text]) => /\b(locations?|organi[sz]ations?)\b/i.test(text.replace(LINKED_TERM, '').replace(/\{[^}]*\}/g, '')))
      .map(([key, text]) => `${key}: ${text}`)
    expect(plain, 'link the term, e.g. "@.lower:{\'terms.location\'}", or list the key as meaning something else').toEqual([])
  })

  it('every term has its three forms in every language', () => {
    for (const language of Object.keys(platformMessages)) {
      expect(Object.keys(platformMessages[language].terms).sort(), language).toEqual(['aLocation', 'anOrganization', 'location', 'locations', 'organization', 'organizations'])
    }
  })
})
