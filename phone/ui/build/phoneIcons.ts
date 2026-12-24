import fs from 'node:fs'
import { createRequire } from 'node:module'
import path from 'node:path'
import type { Plugin } from 'vite'
import { iconNamesIn, iconsModule, lazyIconsModule, parseLucideExports, plainNames } from './iconNames.ts'

/**
 * `virtual:bootbox-icons` for the phone app: its Icon component asks for it. Same rule as the web's build: the
 * icons named as strings in the code stay in app.js, any other loads on first use; on the phone all of those are one
 * file (`virtual:bootbox-icons-lazy`), not one file each, because the build ships inside the app. The code scanned is the phone's src
 * and the API's (menus and seed data name icons).
 */
const ID = 'virtual:bootbox-icons'
const RESOLVED = '\0' + ID
// the icons the code does not name, all in one module (one file in the build: lazyIconsModule)
const LAZY = 'virtual:bootbox-icons-lazy'
const LAZY_RESOLVED = '\0' + LAZY
const ICON_DIR = 'lucide-vue-next/dist/esm/icons'
const EXT = /\.(vue|ts|js|mjs|php|json)$/
const SKIP = new Set(['node_modules', 'vendor', 'dist', 'storage', '.git', 'tests'])

function* walk(dir: string): Generator<string> {
  if (!fs.existsSync(dir)) return
  for (const e of fs.readdirSync(dir, { withFileTypes: true })) {
    if (SKIP.has(e.name)) continue
    const p = path.join(dir, e.name)
    if (e.isDirectory()) yield* walk(p)
    else if (EXT.test(e.name)) yield p
  }
}

export function phoneIcons(phoneRoot: string): Plugin {
  const repo = path.resolve(phoneRoot, '../..')
  let serve = false
  let cache: { names: Set<string>; plain: Map<string, string>; files: Set<string> } | null = null
  const scan = () => {
    if (cache) return cache
    const require = createRequire(path.join(phoneRoot, 'package.json'))
    const esm = path.dirname(require.resolve('lucide-vue-next/dist/esm/lucide-vue-next.js'))
    const plain = plainNames(parseLucideExports(fs.readFileSync(path.join(esm, 'lucide-vue-next.js'), 'utf8')))
    const names = new Set<string>()
    // the server's names too in a full product (an icon a menu or module names there); a phone-only product has no api/, so it scans its own code alone
    for (const root of [path.join(phoneRoot, 'src'), path.join(repo, 'api/app'), path.join(repo, 'api/database')].filter((r) => fs.existsSync(r)))
      for (const file of walk(root)) for (const n of iconNamesIn(fs.readFileSync(file, 'utf8'), plain)) names.add(n)
    const files = new Set([...names].map((n) => fs.realpathSync(path.join(esm, 'icons', `${plain.get(n)}.js`))))
    return (cache = { names, plain, files })
  }
  return {
    name: 'bootbox-phone-icons',
    configResolved: (config) => {
      serve = config.command === 'serve' && !process.env.VITEST
    },
    resolveId: (id) => (id === ID ? RESOLVED : id === LAZY ? LAZY_RESOLVED : null),
    load(id) {
      if (id === LAZY_RESOLVED) {
        const s = scan()
        return lazyIconsModule(s.names, s.plain, ICON_DIR)
      }
      if (id !== RESOLVED) return null
      if (serve) return `import * as all from 'lucide-vue-next'\nexport const staticIcons = all\nexport const loaders = {}\nexport const aliases = {}\n`
      const s = scan()
      return iconsModule(s.names, s.plain, ICON_DIR, LAZY)
    },
  }
}
