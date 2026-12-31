import { existsSync, readdirSync, readFileSync } from 'node:fs'
import { join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { createI18n } from 'vue-i18n'
import { withProductWords } from '../../src/app/i18n/words'

/*
 * What the app says for a key, in English, with the product's own words. A product may call a location a depot, so a test
 * names a button that says "location" or "organization" by its key: said('locations.new.submit'), never 'Create location'.
 */
const SRC = fileURLToPath(new URL('../../src', import.meta.url))
const json = (file: string) => JSON.parse(readFileSync(file, 'utf8'))
const words: Record<string, unknown> = {}
for (const folder of ['app/i18n/locales/en', ...readdirSync(join(SRC, 'modules')).map((m) => `modules/${m}/locales/en`)]) {
  const at = join(SRC, folder)
  if (!existsSync(at)) continue
  for (const file of readdirSync(at).filter((f) => f.endsWith('.json'))) words[file.slice(0, -5)] = json(join(at, file))
}
const own = join(SRC, 'product/words/en.json')
const messages = { en: withProductWords(words, existsSync(own) ? json(own) : undefined) }
const { t, te } = createI18n({ legacy: false, locale: 'en', messages } as object).global as unknown as { t: (key: string) => string; te: (key: string) => boolean }

export function said(key: string): string {
  if (!te(key)) throw new Error(`The app has no words for ${key}.`)
  return t(key)
}

/** A name that contains it, whatever comes with it (a tab's count). */
export const saying = (key: string): RegExp => new RegExp(said(key).replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'i')
