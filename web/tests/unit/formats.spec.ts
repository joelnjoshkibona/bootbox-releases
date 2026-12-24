import { readdirSync, readFileSync } from 'node:fs'
import { join, relative } from 'node:path'
import { describe, expect, it } from 'vitest'
import { i18n, intl } from '@/app/i18n'

/*
 * Dates and numbers follow the language through one place: intl() gives the current language's Intl tag (its
 * language.json's), and every toLocale…String() and Intl formatter takes it from there. No screen checks the language
 * itself or names a tag of its own. The design page's samples are exempt.
 */
const SRC = join(__dirname, '..', '..', 'src')
const files = (dir: string): string[] =>
  readdirSync(dir, { withFileTypes: true }).flatMap((e) => (e.isDirectory() ? files(join(dir, e.name)) : /\.(ts|vue)$/.test(e.name) ? [join(dir, e.name)] : []))
const EXEMPT = /\/modules\/design\/|\/app\/i18n\/index\.ts$|\/app\/device\/log\.ts$/

const RULES: [string, RegExp][] = [
  ['a tag of its own (take intl())', /['"`][a-z]{2,3}-[A-Z]{2}['"`]/],
  ["a language check (intl() knows each language's tag)", /\blocale(?:\.value|\(\))?\s*===\s*'sw'|'sw'\s*===/],
  ["the browser's language, not the app's (pass intl())", /toLocale(?:Date|Time)?String\(\s*(?:\)|undefined)|new Intl\.\w+\(\s*(?:\)|undefined)/],
]

describe('dates and numbers follow the language through one place', () => {
  it('no file formats with a tag or a language check of its own', () => {
    const found: string[] = []
    for (const file of files(SRC).filter((f) => !EXEMPT.test(f))) {
      readFileSync(file, 'utf8').split('\n').forEach((line, i) => {
        for (const [what, rule] of RULES) if (rule.test(line)) found.push(`${relative(SRC, file)}:${i + 1}: ${what}`)
      })
    }
    expect(found).toEqual([])
  })

  it("intl() gives the language's own tag, and the current language's by default", () => {
    expect(intl('en')).toBe('en-GB')
    expect(intl('sw')).toBe('sw-TZ')
    const locale = i18n.global.locale as unknown as { value: string }
    const was = locale.value
    try {
      locale.value = 'sw'
      expect(intl()).toBe('sw-TZ')
      expect(new Date('2026-05-04T12:00:00').toLocaleDateString(intl(), { month: 'long' })).toBe('Mei')
    } finally {
      locale.value = was
    }
    expect(intl()).toBe('en-GB')
  })
})
