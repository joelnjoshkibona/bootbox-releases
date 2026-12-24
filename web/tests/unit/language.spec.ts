import { afterEach, describe, expect, it } from 'vitest'
import { i18n } from '@/app/i18n'
import { currentLanguage, setLanguage, startingLanguage } from '@/app/i18n/language'
import { apiHeaders } from '@/app/lib/api'

/*
 * The user's language: the web starts in the one chosen in this browser, else the browser's own, else English; the
 * profile's choice replaces it after sign-in (the auth store). The API is asked to answer in it.
 */
describe('the web app speaks the user language', () => {
  afterEach(() => {
    setLanguage('en')
    localStorage.clear()
  })

  it('starts in the language chosen here, else the first of the browser languages the product has, else English', () => {
    expect(startingLanguage('sw', ['en-GB'])).toBe('sw')
    expect(startingLanguage(null, ['fr-FR', 'sw-TZ', 'en'])).toBe('sw')
    expect(startingLanguage(null, ['fr-FR', 'de'])).toBe('en')
    expect(startingLanguage('fr', [])).toBe('en') // a language the product no longer has
  })

  it('shows the language, sets the page lang, keeps it when chosen, and asks the API to answer in it', () => {
    setLanguage('sw')
    expect(currentLanguage()).toBe('sw')
    expect(i18n.global.t('shell.userMenu.signOut')).toBe('Toka')
    expect(document.documentElement.lang).toBe('sw')
    expect(localStorage.getItem('bootbox.language')).toBeNull()
    expect(apiHeaders()['Accept-Language']).toBe('sw')

    setLanguage('sw', { keep: true })
    expect(startingLanguage()).toBe('sw')

    setLanguage('fr') // not the product's: nothing changes
    expect(currentLanguage()).toBe('sw')
  })
})
