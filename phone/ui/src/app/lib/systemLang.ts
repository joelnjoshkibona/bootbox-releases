import { i18n as webI18n } from '@/app/i18n'
import type { Ref } from 'vue'
import { i18n, languages } from '@/app/i18n'
import { apiContext } from '@/app/lib/api'

/**
 * The phone's language (Profile, Language): one of the product's languages (a folder of words each). The user's choice
 * is kept on their profile, so the website and the phone speak the same one; once the profile is read it wins over this
 * phone's. Before that: the one chosen on this phone, else the phone's own language, else English. Every request asks
 * the server to answer in it (Accept-Language), and alerts and exports to the user are written in it. Applied when the
 * routes load, so the first screen already speaks it.
 */
export type Lang = string
const KEY = 'bootbox.locale'
export const LANGS: Lang[] = languages.map((l) => l.code)

const current = () => i18n.global.locale as unknown as Ref<string>
/** Shared website code reads the website's own i18n instance: it speaks the same language. */
const web = () => (webI18n.global as unknown as { locale: Ref<string> }).locale

/** The first of the phone's own languages the product has (sw-TZ → sw), else its main one. */
export function deviceLang(device: readonly string[] = typeof navigator === 'undefined' ? [] : navigator.languages ?? [navigator.language]): Lang {
  for (const tag of device) {
    const code = String(tag).split('-')[0].toLowerCase()
    if (LANGS.includes(code)) return code
  }
  return LANGS[0]
}

export function savedLang(): Lang {
  try {
    const v = localStorage.getItem(KEY)
    return v && LANGS.includes(v) ? v : deviceLang()
  } catch {
    return deviceLang()
  }
}

/** The language the app shows now. */
export const currentLang = (): Lang => String(current().value)

export function applySavedLang() {
  current().value = web().value = apiContext.language = savedLang()
  if (typeof document !== 'undefined') document.documentElement.lang = savedLang()
}

export function setLang(lang: Lang) {
  if (!LANGS.includes(lang)) return
  current().value = web().value = apiContext.language = lang
  if (typeof document !== 'undefined') document.documentElement.lang = lang
  try {
    localStorage.setItem(KEY, lang)
  } catch {
    /* storage blocked: the choice lasts until the app closes */
  }
}
