import { describe, expect, it } from 'vitest'
import { languages, messages, platformMessages } from '@/app/i18n'

const keys = (o: unknown, prefix = ''): string[] =>
  o && typeof o === 'object' ? Object.entries(o as Record<string, unknown>).flatMap(([k, v]) => keys(v, prefix ? `${prefix}.${k}` : k)) : [prefix]

describe('i18n', () => {
  it('every language has the same keys as English', () => {
    // the platform's own languages; one a product adds through its words is partial by design, the rest in English
    for (const code of Object.keys(platformMessages)) expect(keys(platformMessages[code]).sort(), code).toEqual(keys(platformMessages.en).sort())
  })

  it('every language names itself and its Intl tag, English first', () => {
    expect(languages[0]?.code).toBe('en')
    expect(languages.map((l) => l.code)).toContain('sw')
    for (const l of languages) {
      expect(messages[l.code].language?.name, `${l.code}: locales/${l.code}/language.json names it`).toBeTruthy()
      expect(() => new Intl.DateTimeFormat(l.intl), `${l.code}: its intl tag`).not.toThrow()
    }
    expect(languages.find((l) => l.code === 'sw')).toEqual({ code: 'sw', name: 'Kiswahili', intl: 'sw-TZ' })
  })
})
