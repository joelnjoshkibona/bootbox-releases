import fs from 'node:fs'
import path from 'node:path'
import type { Plugin } from 'vite'

/**
 * `virtual:bootbox-licenses` for the phone app: the open-source software in it, each with its own license text (Profile ›
 * Open-source licenses). The build lists what is really in the app: the packages and fonts that ended up in the built
 * files, and the PHP packages Composer installed without its development ones. It is a file of its own, loaded when the
 * page opens. A package that brings no license text takes phone/licenses/<vendor>__<package>.txt, else
 * phone/licenses/<vendor>.txt; with none of them a release build (RELEASE_BUILD=1, scripts/release.sh) stops.
 */
export interface License { name: string; version: string; license: string; text: string }

const ID = 'virtual:bootbox-licenses'
const RESOLVED = '\0' + ID
const MARK = '__BOOTBOX_LICENSES__'
const FILE = /(licen[cs]e|copying)/i

/** The folder of the npm package a file belongs to, or null for the app's own files. */
export function packageDir(file: string): string | null {
  const m = file.replace(/\\/g, '/').match(/^(.*\/node_modules\/(?:@[^/]+\/)?[^/]+)\//)
  return m ? m[1].replace(/^\0/, '') : null
}

/** The package's own license text, else the one kept for it (or its vendor) in `kept`; null when there is none. */
export function licenseText(dir: string, name: string, kept: string): string | null {
  const own = fs.existsSync(dir) ? fs.readdirSync(dir).filter((f) => FILE.test(f) && fs.statSync(path.join(dir, f)).isFile()).sort() : []
  if (own.length) return own.map((f) => fs.readFileSync(path.join(dir, f), 'utf8').trim()).join('\n\n')
  for (const f of [name.replace(/^@/, '').replace('/', '__'), name.replace(/^@/, '').split('/')[0]]) {
    const file = path.join(kept, `${f}.txt`)
    if (fs.existsSync(file)) return fs.readFileSync(file, 'utf8').trim()
  }
  return null
}

/** The list for these npm package folders and this Composer vendor folder, by name, and the packages with no text. */
export function licensesOf(npmDirs: Iterable<string>, vendor: string, kept: string): { list: License[]; missing: string[] } {
  const list = new Map<string, License>()
  const missing: string[] = []
  const add = (name: string, version: string, license: string, dir: string) => {
    const text = licenseText(dir, name, kept)
    if (text === null) missing.push(name)
    else list.set(name, { name, version, license, text })
  }
  for (const dir of new Set(npmDirs)) {
    const p = JSON.parse(fs.readFileSync(path.join(dir, 'package.json'), 'utf8')) as { name: string; version: string; license?: string }
    add(p.name, p.version, p.license ?? '', dir)
  }
  const installed = path.join(vendor, 'composer/installed.json')
  if (fs.existsSync(installed)) {
    const c = JSON.parse(fs.readFileSync(installed, 'utf8')) as { packages: { name: string; version: string; type?: string; license?: string[] }[]; 'dev-package-names'?: string[] }
    const dev = new Set(c['dev-package-names'] ?? [])
    for (const p of c.packages) {
      // the product's own packages are proprietary: nothing to pass on
      if (dev.has(p.name) || p.type === 'metapackage' || p.license?.includes('proprietary')) continue
      add(p.name, p.version.replace(/^v/, ''), (p.license ?? []).join(' or '), path.join(vendor, p.name))
    }
  }
  return { list: [...list.values()].sort((a, b) => a.name.replace(/^@/, '').localeCompare(b.name.replace(/^@/, ''))), missing: missing.sort() }
}

/** @param ui the phone's ui folder */
export function openSourceLicenses(ui: string): Plugin {
  const vendor = path.join(ui, '../vendor')
  const kept = path.join(ui, '../licenses')
  let serving = false
  return {
    name: 'bootbox-licenses',
    configResolved: (c) => { serving = c.command === 'serve' },
    resolveId: (id) => (id === ID ? RESOLVED : undefined),
    load(id) {
      if (id !== RESOLVED) return
      if (!serving) return `export default JSON.parse(${JSON.stringify(MARK)})` // written once the app's files are known
      // the dev server and the tests build nothing: the packages the interface names stand for it
      const names = Object.keys((JSON.parse(fs.readFileSync(path.join(ui, 'package.json'), 'utf8')) as { dependencies: Record<string, string> }).dependencies)
      return `export default ${JSON.stringify(licensesOf(names.map((n) => path.join(ui, 'node_modules', n)), vendor, kept).list)}`
    },
    generateBundle: {
      order: 'post',
      handler(_, bundle) {
        const files = Object.values(bundle)
        // code by the modules in each file; fonts and pictures by the file they were made from
        const used = files.flatMap((f) => (f.type === 'chunk' ? f.moduleIds : (f.originalFileNames ?? []).map((n) => path.resolve(ui, n))))
        const { list, missing } = licensesOf(used.map(packageDir).filter((d): d is string => !!d), vendor, kept)
        if (missing.length) {
          const why = `No license text for: ${missing.join(', ')}. Put it in phone/licenses/<vendor>__<package>.txt.`
          if (process.env.RELEASE_BUILD === '1') this.error(why)
          this.warn(why)
        }
        const marked = files.filter((f) => f.type === 'chunk' && f.code.includes(MARK))
        if (marked.length !== 1) this.error(`The licenses go in one file; ${marked.length} ask for them.`)
        for (const f of marked) if (f.type === 'chunk') f.code = f.code.replace(new RegExp(`(["'\`])${MARK}\\1`), () => JSON.stringify(JSON.stringify(list)))
      },
    },
  }
}
