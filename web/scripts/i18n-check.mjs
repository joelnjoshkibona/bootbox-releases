// The language rules: English is the default and the fallback. Fails on a key with no English text, a line in another
// language with no English, and placeholders or plural forms that differ; a line not yet in a language is only listed
// (English is shown). Compares every en/*.json with each other language's <code>/*.json (a language is its folder), in
// src/app/i18n/locales and in each src/modules/<m>/locales: missing and extra files and keys, plural forms that don't
// match ("a | b"), placeholders ({x}) and linked messages (@:key) that differ (a linked term is not compared: each
// language links the form its sentence needs), and values that are the English text unchanged. Usage:
// `npm run i18n:check` (exits non-zero on any problem). tests/unit/i18nCheck.spec.ts runs the same check.
import { readdirSync, readFileSync, existsSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const SRC = join(dirname(fileURLToPath(import.meta.url)), '..', 'src')
/** The app's locales and every module's. */
export const LOCALE_ROOTS = [
  join(SRC, 'app', 'i18n', 'locales'),
  ...readdirSync(join(SRC, 'modules')).map((m) => join(SRC, 'modules', m, 'locales')).filter((d) => existsSync(d)),
]

/**
 * Keys whose words in another language are rightly the same as the English: names, codes, sample data and words Swahili borrows as they
 * are. A value with no letters outside its placeholders ("{v} · {cat}", "–") never needs an entry.
 */
export const SAME_AS_ENGLISH = {
  'accounts.form.kind.lipa_namba': 'Lipa Namba is the payment network’s own name',
  'accounts.form.number.lipa_namba': 'Lipa Namba is the payment network’s own name',
  'approvals.channels.sms': 'SMS and the NJIWA gateway are names',
  'notifications.channels.sms': 'SMS is used as is in Swahili',
  'notifications.channels.push': 'the channel’s name, as the phone settings show it',
  'auth.brand.name': 'brand',
  'shell.brand': 'brand',
  'auth.brand.total': 'sample amount on the sign-in panel',
  'auth.brand.copyright': 'brand and city',
  'auth.login.placeholder': 'sample email address',
  'brandPanel.placeholder': 'sample email address',
  'docLines.cols.vat': 'VAT is used as is in Swahili (Bila VAT, Pamoja na VAT)',
  'docLines.totals.vat': 'VAT is used as is in Swahili',
  'docLines.modal.vat': 'VAT is used as is in Swahili',
  'docLines.modal.vatLabel': 'VAT is used as is in Swahili',
  'docLines.vatOn': 'VAT is used as is in Swahili',
  'reports.chart.pdf': 'a file format’s name',
  'reports.export.pdf': 'a file format’s name',
  'reports.export.csv': 'a file format’s name',
  'reports.export.xlsx': 'a file format’s and a program’s name',
  'auth.twofa.recoveryPlaceholder': 'code format',
  'newOrg.namePlaceholder': 'sample business name',
  'newOrg.prefix': 'web address',
  'settingsPage.addressPrefix': 'web address',
  'orgSwitcher.address': 'web address',
  'logs.sorts.url': 'URL is a technical term',
  'logs.columns.url': 'URL is a technical term',
  'logs.details.url': 'URL is a technical term',
  'logs.timeline.data': '“Data” is the Swahili word too',
  'media.types.pdf': 'file type',
  'media.kinds.pdf': 'file type',
  'media.types.video': '“Video” is the Swahili word too',
  'media.kinds.doc': 'product name and file type',
  'media.kinds.sheet': 'product name and file type',
}

const flatten = (tree, prefix = '') =>
  Object.entries(tree).flatMap(([key, value]) =>
    value && typeof value === 'object' ? flatten(value, `${prefix}${key}.`) : [[`${prefix}${key}`, value]],
  )

/** A linked platform term (@.lower:{'terms.location'}): each language links the form its sentence needs, or none. */
const TERM = /@(?:\.(?:lower|upper|capitalize))?:(?:\{'terms\.\w+'\}|terms\.\w+)/g
const tokens = (value) => [...String(value).replace(TERM, '').matchAll(/\{[^{}]*\}|@:[\w.]+/g)].map((m) => m[0]).sort().join(' ')
const forms = (value) => String(value).split(/\s\|\s/).length
const wordless = (value) => !/\p{L}/u.test(String(value).replace(TERM, '').replace(/\{[^{}]*\}/g, ''))

/** Every problem found, as strings; an empty list means every language is right (lines it lacks show English). */
export function checkLocales(roots = LOCALE_ROOTS) {
  return (Array.isArray(roots) ? roots : [roots]).flatMap((root) => checkRoot(root))
}

/** Lines not yet in a language: allowed (English is shown), listed by `npm run i18n:check` so they get translated. */
export const warnings = []

/** A language's name in English, for the messages: "Swahili" for sw. */
const named = (code) => new Intl.DisplayNames(['en'], { type: 'language' }).of(code) ?? code

function checkRoot(root) {
  const problems = []
  const en = readdirSync(join(root, 'en')).filter((f) => f.endsWith('.json')).sort()
  const english = (file) => new Map(flatten(JSON.parse(readFileSync(join(root, 'en', file), 'utf8'))))
  for (const file of en) for (const [key, text] of english(file)) if (String(text).trim() === '') problems.push(`no English text: ${file.replace(/\.json$/, '')}.${key}`)
  const others = readdirSync(root, { withFileTypes: true }).filter((d) => d.isDirectory() && d.name !== 'en').map((d) => d.name).sort()
  for (const code of others) {
    const name = named(code)
    const files = new Set(readdirSync(join(root, code)).filter((f) => f.endsWith('.json')))
    for (const file of files) if (!en.includes(file)) problems.push(`${name} without English: ${code}/${file}`)
    for (const file of en) {
      if (!files.has(file)) {
        warnings.push(`not yet in ${name} (English is used): ${file}`)
        continue
      }
      const ns = file.replace(/\.json$/, '')
      const eng = english(file)
      const other = new Map(flatten(JSON.parse(readFileSync(join(root, code, file), 'utf8'))))
      for (const key of other.keys()) if (!eng.has(key)) problems.push(`${name} without English: ${ns}.${key}`)
      for (const [key, text] of eng) {
        const id = `${ns}.${key}`
        if (!other.has(key)) {
          warnings.push(`not yet in ${name} (English is used): ${id}`)
          continue
        }
        const theirs = other.get(key)
        if (forms(text) !== forms(theirs)) problems.push(`plural forms differ: ${id} (${forms(text)} in English, ${forms(theirs)} in ${name})`)
        if (tokens(text) !== tokens(theirs)) problems.push(`placeholders differ: ${id} ("${tokens(text)}" in English, "${tokens(theirs)}" in ${name})`)
        if (text === theirs && !wordless(text) && !(id in SAME_AS_ENGLISH)) warnings.push(`same as English: ${id} = ${JSON.stringify(text)}`)
      }
    }
  }
  return problems
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  const problems = checkLocales()
  for (const warning of warnings) console.log(warning)
  for (const problem of problems) console.log(problem)
  console.log(problems.length ? `\n${problems.length} problem(s) in the strings.` : warnings.length ? `Strings: fine; ${warnings.length} line(s) to look at, listed above (not yet translated, or the same as English).` : 'Strings: complete in every language.')
  process.exit(problems.length ? 1 : 0)
}
