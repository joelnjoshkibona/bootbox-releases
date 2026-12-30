import { afterEach, describe, expect, it, vi } from 'vitest'
import { productSettings, productSubtitle, webAddress } from '@/app/product'
import { LIST_VIEWS } from '@/components/app/list-card/views'

/* What a product sets once in src/product/settings.json: its web address and the view its lists start in. */
describe('what a product sets once', () => {
  afterEach(() => {
    vi.resetModules()
    vi.doUnmock('@/app/product')
  })

  it("an organization's address is the product's, else the one the app is opened at", () => {
    expect(webAddress('kilima-retail', { address: 'claims.example.com' })).toBe('claims.example.com/kilima-retail')
    expect(webAddress('kilima-retail', {})).toBe(`${location.host}/kilima-retail`)
  })

  it("lists start in the product's view; a list's own start and the user's choice win", async () => {
    vi.doMock('@/app/product', () => ({ productSettings: { list_view: 'full' }, webAddress: () => '', productSubtitle: () => '' }))
    const { useListView } = await import('@/components/app/list-card/views')
    expect(useListView(() => ({ key: 'users' })).view.value).toBe('full')
    expect(useListView(() => ({ key: 'tiles', view: 'cards' })).view.value).toBe('cards')
    const mine = useListView(() => ({ key: 'roles' }))
    mine.setView('fit')
    expect(mine.view.value).toBe('fit')
  })

  it('the line under its name follows the language, else English, and is not there without one', () => {
    expect(productSubtitle('sw', { subtitle: 'Claims and policies' })).toBe('Claims and policies')
    expect(productSubtitle('sw', { subtitle: { en: 'Claims', sw: 'Madai' } })).toBe('Madai')
    expect(productSubtitle('fr', { subtitle: { en: 'Claims', sw: 'Madai' } })).toBe('Claims')
    expect(productSubtitle('en', {})).toBe('')
  })

  it("this product's settings name a view there is, and an address without a scheme or a path", () => {
    if (productSettings.list_view !== undefined) expect(LIST_VIEWS.map((v) => v.id)).toContain(productSettings.list_view)
    if (productSettings.address !== undefined) expect(productSettings.address).toMatch(/^[a-z0-9.-]+(:\d+)?$/)
  })
})
