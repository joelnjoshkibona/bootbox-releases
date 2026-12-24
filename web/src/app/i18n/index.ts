import { createI18n } from 'vue-i18n'
import { withProductWords, type ProductWords } from '@/app/i18n/words'

/** A language's code: the name of its folder of words (en, sw…). */
export type Locale = string
type Messages = Record<string, any> // eslint-disable-line @typescript-eslint/no-explicit-any -- nested message trees

/**
 * Every user-facing string goes through t(). Strings live in one JSON file per namespace: the app's own in
 * src/app/i18n/locales/<language>/<namespace>.json, each module's in src/modules/<module>/locales/<language>/, keyed by
 * namespace: t('apiSelect.placeholder') reads locales/en/apiSelect.json → "placeholder".
 *
 * A language is its folder: a product adds one by adding the folders, with locales/<language>/language.json naming it in
 * its own words ({ "name": "Kiswahili", "intl": "sw-TZ" }: what the language menu shows, and the tag dates and numbers
 * are written with). English is the default and the fallback: a line a language lacks shows its English
 * (tests/unit/i18n.spec.ts fails on a line no English has).
 *
 * A product's words (src/product/words/<language>.json, see words.ts) are laid over them: its terms and the messages
 * it replaces. A language it leaves out keeps the platform's words. A product adds a language the platform has no
 * folder for with a words file that names it (`language`): what it translates shows in it, the rest in English.
 */
function byLanguage(files: Record<string, Messages>): Record<Locale, Messages> {
  const out: Record<Locale, Messages> = {}
  for (const [path, messages] of Object.entries(files)) {
    const parts = path.split('/')
    const namespace = parts.pop()!.replace(/\.json$/, '')
    ;(out[parts.pop()!] ??= {})[namespace] = messages
  }
  return out
}

/** The platform's own messages by language, before a product's words. */
export const platformMessages: Record<Locale, Messages> = byLanguage(
  import.meta.glob<Messages>(['./locales/*/*.json', '../../modules/*/locales/*/*.json'], { eager: true, import: 'default' }),
)

/** A product's words by language, from src/product/words/<language>.json (none in Bootbox itself). */
export const productWords: Record<string, ProductWords> = Object.fromEntries(
  Object.entries(import.meta.glob<ProductWords>('../../product/words/*.json', { eager: true, import: 'default' })).map(([path, words]) => [path.split('/').pop()!.replace(/\.json$/, ''), words]),
)

/** The platform's languages and the ones a product adds (its words name the language), each with the product's words. */
export const messages: Record<Locale, Messages> = Object.fromEntries(
  [...new Set([...Object.keys(platformMessages), ...Object.keys(productWords).filter((code) => productWords[code].language)])].map((language) => [language, withProductWords(platformMessages[language] ?? {}, productWords[language])]),
)

export interface Language {
  code: Locale
  /** Its name in its own words: "English", "Kiswahili". */
  name: string
  /** The Intl tag dates and numbers are written with: "en-GB", "sw-TZ". */
  intl: string
}

/** The product's languages: English first, then the others by code. */
export const languages: Language[] = Object.keys(messages)
  .sort((a, b) => (a === 'en' ? -1 : b === 'en' ? 1 : a.localeCompare(b)))
  .map((code) => ({ code, name: messages[code].language?.name ?? code, intl: messages[code].language?.intl ?? code }))

/** The Intl tag for a language: its language.json's, else the code itself. */
export const intlTag = (code: Locale): string => languages.find((l) => l.code === code)?.intl ?? code

export const i18n = createI18n({
  legacy: false,
  locale: 'en',
  fallbackLocale: 'en',
  messages,
})

/**
 * The one place dates and numbers learn the language: the Intl tag of the given language, or of the app's current one.
 * Every toLocale…String() and Intl formatter takes its tag from here (tests/unit/formats.spec.ts), never a tag of its own.
 */
export const intl = (code?: Locale): string => intlTag(code ?? String((i18n.global.locale as unknown as { value?: string }).value ?? i18n.global.locale))
