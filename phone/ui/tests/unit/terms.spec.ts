import { describe, expect, it } from 'vitest'
import { platformMessages } from '@/app/i18n'
import { LINKED_TERM, leaves } from '@/app/i18n/words'

/* A platform message that means an organization or a location links the term (@:{'terms.location'}) so a product's
   rename reaches it; one that means something else (the device's position) keeps the plain word and is listed here. */
const MEANS_SOMETHING_ELSE = new Set<string>([
  // the trail: the phone's own position, its location permission and the phone's Location setting
  'trail.state.missing',
  'trail.state.ask',
  'trail.allow',
  'trail.ask.title',
  'trail.allTime.textSettings',
  'trail.health.runs',
  'trail.health.location.title',
  'trail.health.location.why',
  'trail.health.allTheTime.title',
  'trail.health.locationOn.title',
  'trail.health.locationOn.why',
  'trail.health.locationOn.bad',
])

describe('the platform names its terms', () => {
  it('no English message says location or organization as a plain word', () => {
    const plain = leaves(platformMessages.en)
      .filter(([key]) => !key.startsWith('terms.') && !MEANS_SOMETHING_ELSE.has(key))
      .filter(([, text]) => /\b(locations?|organi[sz]ations?)\b/i.test(text.replace(LINKED_TERM, '').replace(/\{[^}]*\}/g, '')))
      .map(([key, text]) => `${key}: ${text}`)
    expect(plain, 'link the term, e.g. "@.lower:{\'terms.location\'}", or list the key as meaning something else').toEqual([])
  })

  it('every term has its three forms in every language', () => {
    for (const language of Object.keys(platformMessages)) {
      expect(Object.keys(platformMessages[language].terms).sort(), language).toEqual(['aLocation', 'anOrganization', 'location', 'locations', 'organization', 'organizations'])
    }
  })
})
