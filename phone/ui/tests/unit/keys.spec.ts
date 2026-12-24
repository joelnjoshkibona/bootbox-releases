import { readFileSync, readdirSync, statSync } from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'
import { i18n, languages } from '../../src/app/i18n'

/**
 * The language rules (docs/guide/4-translations.md): every t('key') a phone screen asks for has English words, so the key
 * itself never shows; a Swahili line never exists without its English; a line not yet in Swahili shows its English.
 */
const SRC = path.resolve(__dirname, '../../src')
function files(dir: string): string[] {
  return readdirSync(dir).flatMap((f) => {
    const p = path.join(dir, f)
    return statSync(p).isDirectory() ? files(p) : /\.(vue|ts)$/.test(f) ? [p] : []
  })
}
const used = new Map<string, string>()
for (const f of files(SRC)) {
  const src = readFileSync(f, 'utf8')
  for (const m of src.matchAll(/\bt\(\s*'([A-Za-z0-9_.]+)'/g)) used.set(m[1], path.relative(SRC, f))
}
const g = i18n.global as unknown as { te: (k: string, l: string) => boolean; getLocaleMessage: (l: string) => Record<string, unknown> }
const has = (locale: string, key: string) => g.te(key, locale)
const flat = (o: Record<string, unknown>, pre = ''): string[] => Object.entries(o).flatMap(([k, v]) => (v && typeof v === 'object' ? flat(v as Record<string, unknown>, pre + k + '.') : [pre + k]))

describe('phone words', () => {
  it('notices a key that is not there', () => {
    expect(has('en', 'phone.nope.nothing')).toBe(false)
    expect(has('en', 'phone.tabs.home')).toBe(true)
  })
  it('every key a screen asks for has English words', () => {
    const missing = [...used].filter(([k]) => !has('en', k)).map(([k, f]) => `${k} (${f})`)
    expect(missing).toEqual([])
  })
  it('a line in any language never exists without its English', () => {
    const en = new Set(flat(g.getLocaleMessage('en')))
    for (const { code } of languages) expect(flat(g.getLocaleMessage(code)).filter((k) => !en.has(k)), code).toEqual([])
  })
  it('every language names itself and its Intl tag, English first', () => {
    expect(languages[0]?.code).toBe('en')
    expect(languages.find((l) => l.code === 'sw')).toEqual({ code: 'sw', name: 'Kiswahili', intl: 'sw-TZ' })
    for (const l of languages) expect(() => new Intl.DateTimeFormat(l.intl), l.code).not.toThrow()
  })
  it('a line with no Swahili shows its English, never the key', () => {
    const global = i18n.global as unknown as { locale: { value: string }; mergeLocaleMessage: (l: string, m: object) => void; t: (k: string) => string }
    global.locale.value = 'sw'
    global.mergeLocaleMessage('en', { phone: { onlyEnglish: 'Only in English' } })
    expect(global.t('phone.onlyEnglish')).toBe('Only in English')
    global.locale.value = 'en'
  })
})
