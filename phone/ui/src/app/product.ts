import { API_URL } from '@/app/lib/api'

/** What a product sets once for its phone app, in src/product/settings.json; none in Bootbox itself. All of it optional. */
export interface ProductSettings {
  /** The web address users open the product at, shown before an organization's address: "claims.example.com". */
  address?: string
  /** Where Alerts is: the last place in the bottom bar (`bar`, as without it), or a bell at the top of Home (`home`), for a product whose own places fill the bar. */
  alerts?: 'bar' | 'home'
}

export const productSettings: ProductSettings = Object.values(import.meta.glob<ProductSettings>('../product/settings.json', { eager: true, import: 'default' }))[0] ?? {}

/** Alerts is a bell at the top of Home, not a place in the bottom bar. */
export const alertsOnHome = (settings: ProductSettings = productSettings): boolean => settings.alerts === 'home'

/** Where an organization is found: the product's web address (else the server the app talks to), then its slug. */
export const webAddress = (slug = '', settings: ProductSettings = productSettings): string => `${settings.address || new URL(API_URL, location.href).host}/${slug}`
