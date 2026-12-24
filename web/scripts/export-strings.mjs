// The words of the server-built exports: the web's own strings for every CSV header and value an export
// writes, copied to api/lang/<language>/exports.json for each of the web's languages, so the API's ExportText reads exactly what the screens say. The
// web's locales stay the one source; tests/unit/exportStrings.spec.ts fails when the API's copy is stale.
// Usage: `node scripts/export-strings.mjs` (writes every language's file) after changing one of the keys below.
import { existsSync, mkdirSync, readdirSync, readFileSync, writeFileSync } from 'node:fs'
import { LOCALE_ROOTS } from './i18n-check.mjs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const HERE = dirname(fileURLToPath(import.meta.url))
export const API_LANG = join(HERE, '..', '..', 'api', 'lang')
/** The web's languages: the folders of its own words. */
export const LANGUAGES = readdirSync(join(HERE, '..', 'src', 'app', 'i18n', 'locales')).sort()

/** Keys (a trailing dot: every key under it) the API's export columns use. */
export const EXPORT_KEYS = [
  'locations.users.cols.user', 'locations.users.cols.mainRole', 'locations.users.cols.rolesHere', 'locations.users.cols.since', 'locations.users.csv.',
  // what a save that waits for approval would change (SaveChanges)
  'forms.changes.', 'docLines.cols.',
  'roles.users.colUser', 'roles.users.email', 'roles.users.phone', 'roles.users.colLocations', 'roles.users.colDirect',
]

/**
 * And every key a module's own CSV (`*Csv.php` under api/app/Modules, written by the module skeleton and its generator) asks for,
 * every field label in a module's import block and in its `fields` map (module.json):
 * `$t->t('tasks.columns.name')` keeps that key, `$t->t('tasks.values.kind.'.…)` every key under the prefix. A new or
 * generated module's headers are picked up without listing them here.
 */
export function csvKeys(modulesDir = join(HERE, '..', '..', 'api', 'app', 'Modules')) {
  const files = []
  const walk = (dir) => {
    if (!existsSync(dir)) return
    for (const entry of readdirSync(dir, { withFileTypes: true })) {
      if (entry.isDirectory()) walk(join(dir, entry.name))
      else if (entry.name.endsWith('Csv.php')) files.push(join(dir, entry.name))
      else if (entry.name === 'module.json') manifests.push(join(dir, entry.name))
    }
  }
  const manifests = []
  walk(modulesDir)
  const keys = new Set()
  for (const file of files) {
    for (const m of readFileSync(file, 'utf8').matchAll(/\$t->t\('([\w.]+)'(\s*\.)?/g)) keys.add(m[2] ? (m[1].endsWith('.') ? m[1] : `${m[1]}.`) : m[1])
  }
  // and the label of every field a module's import block declares (its template headers and its row errors)
  for (const file of manifests) {
    const manifest = JSON.parse(readFileSync(file, 'utf8'))
    for (const f of manifest.import?.fields ?? []) if (typeof f.label === 'string') keys.add(f.label)
    // and the name of every field a request to save shows (SaveChanges)
    for (const f of Object.values(manifest.fields ?? {})) {
      const label = typeof f === 'string' ? f : f?.label
      if (typeof label === 'string') keys.add(label)
    }
  }
  return [...keys].sort()
}

const flatten = (tree, prefix = '') =>
  Object.entries(tree).flatMap(([key, value]) => (value && typeof value === 'object' ? flatten(value, `${prefix}${key}.`) : [[`${prefix}${key}`, value]]))

/** The export strings of one locale, flat and sorted: { "tasks.csv.date": "Date", … }. */
export function exportStrings(locale, roots = LOCALE_ROOTS) {
  const all = roots
    .filter((root) => existsSync(join(root, locale)))
    .flatMap((root) => readdirSync(join(root, locale)).filter((f) => f.endsWith('.json')).map((f) => join(root, locale, f)))
    .flatMap((f) => flatten(JSON.parse(readFileSync(f, 'utf8')), `${f.split('/').pop().replace(/\.json$/, '')}.`))
  const wanted = [...EXPORT_KEYS, ...csvKeys()]
  const keep = all.filter(([key]) => wanted.some((k) => (k.endsWith('.') ? key.startsWith(k) : key === k)))
  return Object.fromEntries(keep.sort(([a], [b]) => (a < b ? -1 : a > b ? 1 : 0)))
}

/** The file's text as written (4-space JSON like the other API lang files, a final newline). */
export const exportStringsFile = (locale) => `${JSON.stringify(exportStrings(locale), null, 4)}\n`

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  // a product without the api (the web app for another server) has no copy to write
  if (!existsSync(API_LANG)) {
    console.log('No api/lang beside the web app: nothing to write')
    process.exit(0)
  }
  for (const locale of LANGUAGES) {
    mkdirSync(join(API_LANG, locale), { recursive: true })
    writeFileSync(join(API_LANG, locale, 'exports.json'), exportStringsFile(locale))
    console.log(`api/lang/${locale}/exports.json: ${Object.keys(exportStrings(locale)).length} strings`)
  }
}
