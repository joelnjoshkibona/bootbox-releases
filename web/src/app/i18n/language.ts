import { i18n, languages, type Locale } from '@/app/i18n'
import { apiContext } from '@/app/lib/api'

const STORAGE_KEY = 'bootbox.language'

const has = (code: unknown): code is Locale => typeof code === 'string' && languages.some((l) => l.code === code)

/** The language the app shows now. */
export const currentLanguage = (): Locale => String((i18n.global.locale as unknown as { value?: string }).value ?? i18n.global.locale)

/** The language chosen in this browser (the avatar menu keeps it), if the product still has it. */
function kept(): Locale | null {
  try {
    const v = localStorage.getItem(STORAGE_KEY)
    return has(v) ? v : null
  } catch {
    return null
  }
}

/**
 * The language the app starts in, before the profile arrives: the one chosen in this browser, else the first of the
 * browser's own languages the product has (sw-TZ → sw), else its main language. After sign-in the profile's choice wins.
 */
export function startingLanguage(stored: Locale | null = kept(), browser: readonly string[] = typeof navigator === 'undefined' ? [] : navigator.languages ?? [navigator.language]): Locale {
  if (has(stored)) return stored
  for (const tag of browser) {
    const code = String(tag).split('-')[0].toLowerCase()
    if (has(code)) return code
  }
  return languages[0].code
}

/**
 * Shows the app in a language the product has: its words, its dates and numbers (intl()), the page's lang, and what the
 * API is asked to answer in (Accept-Language). `keep` remembers it in this browser (the user chose it).
 */
export function setLanguage(code: Locale, { keep = false }: { keep?: boolean } = {}): void {
  if (!has(code)) return
  ;(i18n.global.locale as unknown as { value: string }).value = code
  apiContext.language = code
  if (typeof document !== 'undefined') document.documentElement.lang = code
  if (!keep) return
  try {
    localStorage.setItem(STORAGE_KEY, code)
  } catch {
    /* storage blocked: the choice lasts for this page, and the profile keeps it */
  }
}
