import fs from 'node:fs'
import { createRequire } from 'node:module'
import path from 'node:path'
import type { Plugin } from 'vite'
import { iconNamesIn, iconsModule, parseLucideExports, plainNames } from './iconNames.ts'

/**
 * `<Icon name>` takes any Lucide name, because menus and other records store icon names as data. Importing
 * the whole of lucide-vue-next for that put every icon (~760 KB) in app.js. This plugin writes `virtual:bootbox-icons`:
 * the icons named as string literals in the code (web/src) and in the system and demo seed data (api/app, api/database,
 * the prototype's seed JSON) are imported by name and stay in app.js; every other icon is a dynamic import of
 * its own file under assets/icons/, fetched the first time it is shown.
 */
export const ICONS_ID = 'virtual:bootbox-icons'
const RESOLVED = '\0' + ICONS_ID
const ICON_DIR = 'lucide-vue-next/dist/esm/icons'
const EXT = /\.(vue|ts|js|mjs|php|json)$/
const SKIP = new Set(['node_modules', 'vendor', 'dist', 'storage', '.git'])

function* walk(dir: string): Generator<string> {
  if (!fs.existsSync(dir)) return
  for (const e of fs.readdirSync(dir, { withFileTypes: true })) {
    if (SKIP.has(e.name)) continue
    const p = path.join(dir, e.name)
    if (e.isDirectory()) yield* walk(p)
    else if (EXT.test(e.name)) yield p
  }
}

export interface IconSet {
  /** Plain icon name → Lucide file (without .js). */
  plain: Map<string, string>
  /** Names found in the code and seed data. */
  staticNames: Set<string>
  /** Absolute paths of the icon files that stay in app.js. */
  staticFiles: Set<string>
}

export function scanIcons(webRoot: string): IconSet {
  const require = createRequire(path.join(webRoot, 'package.json'))
  const esm = path.dirname(require.resolve('lucide-vue-next/dist/esm/lucide-vue-next.js'))
  const plain = plainNames(parseLucideExports(fs.readFileSync(path.join(esm, 'lucide-vue-next.js'), 'utf8')))
  const repo = path.resolve(webRoot, '..')
  const roots = [path.join(webRoot, 'src'), path.join(repo, 'api/app'), path.join(repo, 'api/database'), path.join(repo, 'docs/design/prototype/seed')]
  const staticNames = new Set<string>()
  for (const root of roots) for (const file of walk(root)) for (const n of iconNamesIn(fs.readFileSync(file, 'utf8'), plain)) staticNames.add(n)
  const staticFiles = new Set([...staticNames].map((n) => fs.realpathSync(path.join(esm, 'icons', `${plain.get(n)}.js`))))
  return { plain, staticNames, staticFiles }
}

export function lucideIcons(webRoot: string): Plugin & { icons: () => IconSet } {
  let set: IconSet | null = null
  let serve = false
  const icons = () => (set ??= scanIcons(webRoot))
  return {
    name: 'bootbox-lucide-icons',
    icons,
    configResolved: (config) => {
      serve = config.command === 'serve' && !process.env.VITEST
    },
    resolveId: (id) => (id === ICONS_ID ? RESOLVED : null),
    load(id) {
      if (id !== RESOLVED) return null
      // The dev server takes every icon from the one pre-bundled lucide-vue-next: serving hundreds of icon
      // files one by one made pages wait on a busy machine. Only the production build loads data-named icons on demand.
      if (serve) return `import * as all from 'lucide-vue-next'\nexport const staticIcons = all\nexport const loaders = {}\nexport const aliases = {}\n`
      const s = icons()
      return iconsModule(s.staticNames, s.plain, ICON_DIR)
    },
  }
}
