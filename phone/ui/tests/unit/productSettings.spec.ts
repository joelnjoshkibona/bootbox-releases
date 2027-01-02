import { describe, expect, it } from 'vitest'
import { alertsOnHome, productSettings, webAddress } from '@/app/product'

/* The web address shown before an organization's: the product's (src/product/settings.json), else its server's. */
describe("an organization's web address on the phone", () => {
  it("is the product's, else the one of the server the app talks to", () => {
    expect(webAddress('kilima-retail', { address: 'claims.example.com' })).toBe('claims.example.com/kilima-retail')
    expect(webAddress('kilima-retail', {})).toMatch(/^[^/]+\/kilima-retail$/)
    if (productSettings.address !== undefined) expect(productSettings.address).toMatch(/^[a-z0-9.-]+(:\d+)?$/)
  })
})

describe('where the phone has Alerts', () => {
  it.each([[{}, false], [{ alerts: 'bar' as const }, false], [{ alerts: 'home' as const }, true]])('%o: on Home %s', (settings, home) => expect(alertsOnHome(settings)).toBe(home))
  it('a product says bar or home', () => expect(['bar', 'home', undefined]).toContain(productSettings.alerts))
})
