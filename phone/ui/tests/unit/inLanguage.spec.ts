import { describe, expect, it } from 'vitest'
import { inLanguage } from '@/app/lib/workflowStatuses'

/* Status names and declared words in every language: `labels` by code, an older `label_sw` as the Swahili (what a server
 * before `labels` sent, and what this phone may have kept), else the English. */
describe('inLanguage', () => {
  it("reads the language's own words, else the English", () => {
    expect(inLanguage('Open', { sw: 'Wazi', fr: 'Ouvert' }, 'fr')).toBe('Ouvert')
    expect(inLanguage('Open', { sw: 'Wazi' }, 'sw')).toBe('Wazi')
    expect(inLanguage('Open', { sw: 'Wazi' }, 'en')).toBe('Open')
    expect(inLanguage('Open', { sw: '  ' }, 'sw')).toBe('Open')
    expect(inLanguage('Open', null, 'sw')).toBe('Open')
  })

  it('takes an older label_sw as the Swahili, and labels before it', () => {
    expect(inLanguage('Open', undefined, 'sw', 'Wazi')).toBe('Wazi')
    expect(inLanguage('Open', { sw: 'Wazi kabisa' }, 'sw', 'Wazi')).toBe('Wazi kabisa')
    expect(inLanguage('Open', undefined, 'fr', 'Wazi')).toBe('Open')
  })
})
