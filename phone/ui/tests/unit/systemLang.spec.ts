import { afterEach, describe, expect, it } from 'vitest'
import { apiHeaders } from '@/app/lib/api'
import { currentLang, deviceLang, savedLang, setLang } from '@/app/lib/systemLang'

/* The phone's language: the one chosen here (or on the profile, which wins once read), else the phone's own, else
 * English; every request asks the server to answer in it. */
describe('the phone language', () => {
  afterEach(() => {
    setLang('en')
    localStorage.clear()
  })

  it("starts in the phone's own language when none was chosen here", () => {
    expect(deviceLang(['fr-FR', 'sw-TZ'])).toBe('sw')
    expect(deviceLang(['fr-FR'])).toBe('en')
    localStorage.clear()
    expect(LANGUAGE_CODES).toContain(savedLang())
  })

  it('keeps a chosen language, ignores one the product lacks, and sends it with every request', () => {
    setLang('sw')
    expect(currentLang()).toBe('sw')
    expect(savedLang()).toBe('sw')
    expect(apiHeaders()['Accept-Language']).toBe('sw')
    setLang('fr')
    expect(currentLang()).toBe('sw')
  })
})

const LANGUAGE_CODES = ['en', 'sw']
