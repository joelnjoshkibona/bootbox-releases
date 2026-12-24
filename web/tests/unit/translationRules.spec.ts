import { readFileSync } from 'node:fs'
import { join, relative } from 'node:path'
import { describe, expect, it } from 'vitest'
import { createI18n } from 'vue-i18n'
import { i18n, messages } from '@/app/i18n'

/*
 * The language rules (owner, 2026-11-07): English is the default and the fallback; every key the code uses has English
 * words, so the screen never shows a raw key; a line not yet in Swahili shows its English.
 */
const SRC = join(__dirname, '..', '..', 'src')
const files = (import.meta.glob('/src/**/*.{ts,vue}', { query: '?raw', import: 'default', eager: true }) as Record<string, string>)

const english = (key: string): unknown => key.split('.').reduce<unknown>((node, part) => (node && typeof node === 'object' ? (node as Record<string, unknown>)[part] : undefined), messages.en)

describe('translations', () => {
  it('English is the default and the fallback', () => {
    expect(i18n.global.locale.value).toBe('en')
    expect(i18n.global.fallbackLocale.value).toBe('en')
  })

  it('every key the code names has English words', () => {
    const missing: string[] = []
    for (const [path, text] of Object.entries(files)) {
      for (const [, key] of text.matchAll(/\b(?:t|\$t|te)\(\s*'([a-zA-Z][\w-]*\.[\w.-]+)'/g)) {
        const value = english(key)
        if (typeof value !== 'string' || value.trim() === '') missing.push(`${relative(SRC, join(SRC, '..', path))}: ${key}`)
      }
    }
    expect([...new Set(missing)]).toEqual([])
  })

  it('a line a language lacks shows its English, never the key', () => {
    const local = createI18n({ legacy: false, locale: 'sw', fallbackLocale: 'en', missingWarn: false, fallbackWarn: false, messages: { en: { demo: { onlyEnglish: 'Only in English' } }, sw: { demo: {} } } })
    expect(local.global.t('demo.onlyEnglish')).toBe('Only in English')
  })

  it('the app reads the English file of every namespace any language has', () => {
    for (const [code, m] of Object.entries(messages)) for (const ns of Object.keys(m)) expect(Object.keys(messages.en), `${code}: ${ns}`).toContain(ns)
    expect(readFileSync(join(SRC, 'app', 'i18n', 'index.ts'), 'utf8')).toMatch(/fallbackLocale: 'en'/)
  })
})
