import { describe, expect, it } from 'vitest'
import { createI18n } from 'vue-i18n'
import { platformMessages, productWords } from '@/app/i18n'
import { productWordsProblems, withProductWords } from '@/app/i18n/words'

/* A product's words: it renames the platform's terms and replaces whole messages, in English and, if it wants,
   Swahili; what it leaves out keeps the platform's own words. */
const base = {
  en: { terms: { location: 'Location', locations: 'Locations', aLocation: 'a location' }, m: { search: "Search @.lower:{'terms.locations'}", saved: "@:{'terms.location'} saved." } },
  sw: { terms: { location: 'Eneo', locations: 'Maeneo', aLocation: 'eneo' }, m: { search: "Tafuta @.lower:{'terms.locations'}", saved: 'Eneo limehifadhiwa.' } },
}
const depot = { terms: { location: 'Depot', locations: 'Depots', aLocation: 'a depot' }, messages: { 'm.saved': 'Depot saved, and its buses with it.' } }

function t(messages: Record<string, unknown>, locale: string): (key: string) => string {
  const options = { legacy: false, locale, fallbackLocale: 'en', messages } as Parameters<typeof createI18n>[0]
  return (createI18n(options).global as unknown as { t: (key: string) => string }).t
}

describe("a product's words", () => {
  it('rename a term in every message that links it, and replace a whole message by its key', () => {
    const en = t({ en: withProductWords(base.en, depot) }, 'en')
    expect(en('m.search')).toBe('Search depots')
    expect(en('m.saved')).toBe('Depot saved, and its buses with it.')
    expect(t({ en: base.en }, 'en')('m.saved'), 'the platform itself is unchanged').toBe('Location saved.')
  })

  it('leave Swahili as the platform says it when the product gives none', () => {
    const sw = t({ en: withProductWords(base.en, depot), sw: withProductWords(base.sw, undefined) }, 'sw')
    expect(sw('m.search')).toBe('Tafuta maeneo')
    expect(sw('m.saved')).toBe('Eneo limehifadhiwa.')
  })

  it('name an unknown message, an unknown term and a term missing a form', () => {
    expect(productWordsProblems(base.en, { terms: { location: 'Depot', place: 'x' }, messages: { 'm.saveed': 'x' } }, 'en')).toEqual([
      'en: terms.place is not a platform term (organization, organizations, anOrganization, location, locations, aLocation)',
      'en: the location term needs all of location, locations, aLocation',
      'en: messages.m.saveed is not a platform message',
    ])
    expect(productWordsProblems(base.en, depot, 'en')).toEqual([])
  })

  it('may name a language the platform has no folder for: what they leave out shows in English', () => {
    const fr = withProductWords({}, { language: { name: 'Français', intl: 'fr' }, messages: { 'm.saved': 'Enregistré.' } })
    expect(fr.language).toEqual({ name: 'Français', intl: 'fr' })
    const say = t({ en: base.en, fr }, 'fr')
    expect([say('m.saved'), say('m.search')]).toEqual(['Enregistré.', 'Search locations'])
  })

  it("this product's own words files are right", () => {
    for (const [language, words] of Object.entries(productWords)) {
      expect(productWordsProblems(platformMessages[language] ?? platformMessages.en, words, language)).toEqual([])
    }
  })
})
