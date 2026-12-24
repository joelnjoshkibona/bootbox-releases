import { describe, expect, it } from 'vitest'
import { sidebarRoute } from '@/components/app/sidebar'

/* On a tab-only module's page (an item's image) the sidebar marks the parent's entry. */
describe('sidebarRoute', () => {
  const mods = [
    { key: 'Items', path: 'items' },
    { key: 'ItemImages', path: 'item-images', extraTabs: [{ on: 'Items.images', child: { via: 'item_id' } }] },
  ]
  it('marks the parent of a tab-only module', () => expect(sidebarRoute('/item-images/7f9c', false, mods)).toBe('/items'))
})
