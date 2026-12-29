import { createI18n } from 'vue-i18n'
import { withProductWords, type ProductWords } from '@/app/i18n/words'

type Messages = Record<string, any> // eslint-disable-line @typescript-eslint/no-explicit-any -- nested message trees

/**
 * The phone's words are its own: src/app/i18n/locales/<language>/<namespace>.json and each module's
 * src/modules/<m>/locales/<language>/. Every file named phone.json or phone-*.json is merged into the one `phone`
 * namespace (phone.json for the shell, phone-home.json for Home…). A language is its folder, named in its own words by
 * locales/<language>/language.json. English is the default and the fallback: a line a language lacks shows its English,
 * never its key (docs/guide/4-translations.md).
 */
function merge(into: Messages, from: Messages) {
  for (const [k, v] of Object.entries(from)) {
    if (v && typeof v === 'object' && !Array.isArray(v)) merge((into[k] ??= {}), v as Messages)
    else into[k] = v
  }
}
function byLanguage(files: Record<string, Messages>): Record<string, Messages> {
  const out: Record<string, Messages> = {}
  for (const [path, m] of Object.entries(files)) {
    const parts = path.split('/')
    const name = parts.pop()!.replace(/\.json$/, '')
    merge((out[parts.pop()!] ??= {}), name === 'phone' || name.startsWith('phone-') ? { phone: m } : { [name]: m })
  }
  return out
}

// the database viewer's words ship only in a debug build, like the viewer itself
const DEBUG_BUILD = import.meta.env.DEV || import.meta.env.VITE_DEBUG === '1'
const debugWords = DEBUG_BUILD ? import.meta.glob<Messages>('./locales/*/phone-debug.json', { eager: true, import: 'default' }) : {}

/** The platform's own messages by language, before a product's words. */
export const platformMessages: Record<string, Messages> = byLanguage({
  ...import.meta.glob<Messages>(['./locales/*/*.json', '!./locales/*/phone-debug.json', '../../modules/*/locales/*/*.json'], { eager: true, import: 'default' }),
  ...debugWords,
})

/** A product's words by language, from src/product/words/<language>.json (none in Bootbox itself): its renamed terms
 * and replaced messages. A language it leaves out keeps the platform's words (words.ts). */
export const productWords: Record<string, ProductWords> = Object.fromEntries(
  Object.entries(import.meta.glob<ProductWords>('../../product/words/*.json', { eager: true, import: 'default' })).map(([path, words]) => [path.split('/').pop()!.replace(/\.json$/, ''), words]),
)

/** The platform's languages and the ones a product adds (its words name the language), each with the product's words. */
export const messages: Record<string, Messages> = Object.fromEntries(
  [...new Set([...Object.keys(platformMessages), ...Object.keys(productWords).filter((code) => productWords[code].language)])].map((language) => [language, withProductWords(platformMessages[language] ?? {}, productWords[language])]),
)

/** Every language with words, offered or not: English first, then the others by code; each named in its own words, with the Intl tag
 * its dates and numbers are written with (locales/<language>/language.json). */
export const knownLanguages: { code: string; name: string; intl: string }[] = Object.keys(messages)
  .sort((a, b) => (a === 'en' ? -1 : b === 'en' ? 1 : a.localeCompare(b)))
  .map((code) => ({ code, name: messages[code].language?.name ?? code, intl: messages[code].language?.intl ?? code }))

/**
 * The known languages a product's list names, in its order; every one of them for no list, or one that names none of
 * them. The words of a language left out stay, and English still fills in any message.
 */
export function offered<T extends { code: string }>(known: T[], list?: readonly string[] | null): T[] {
  const picked = [...new Set(list ?? [])].map((code) => known.find((l) => l.code === code)).filter((l): l is T => !!l)
  return picked.length ? picked : known
}

/** The product's list, src/product/languages.json (["en"]: its main language first); none in Bootbox itself. */
export const productLanguages: string[] | null = Object.values(import.meta.glob<string[]>('../../product/languages.json', { eager: true, import: 'default' }))[0] ?? null

/** The languages the product offers, its main one first. The platform's own unit tests run with every language. */
export const languages = offered(knownLanguages, import.meta.env.MODE === 'test' ? null : productLanguages)

export const i18n = createI18n({
  legacy: false,
  locale: languages[0].code,
  fallbackLocale: 'en',
  missingWarn: false,
  fallbackWarn: false,
  messages,
})

/** The Intl tag for a language: its language.json's, else the code itself. */
export const intlTag = (code: string): string => knownLanguages.find((l) => l.code === code)?.intl ?? code

/**
 * The one place dates and numbers learn the language: the Intl tag of the given language, or of the app's current one.
 * Every toLocale…String() and Intl formatter takes its tag from here (tests/unit/formats.spec.ts), never a tag of its own.
 */
export const intl = (code?: string): string => intlTag(code ?? String((i18n.global.locale as unknown as { value?: string }).value ?? i18n.global.locale))
