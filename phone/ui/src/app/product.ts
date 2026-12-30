import { API_URL } from '@/app/lib/api'

/** What a product sets once for its phone app, in src/product/settings.json; none in Bootbox itself. All of it optional. */
export interface ProductSettings {
  /** The web address users open the product at, shown before an organization's address: "claims.example.com". */
  address?: string
}

export const productSettings: ProductSettings = Object.values(import.meta.glob<ProductSettings>('../product/settings.json', { eager: true, import: 'default' }))[0] ?? {}

/** Where an organization is found: the product's web address (else the server the app talks to), then its slug. */
export const webAddress = (slug = '', settings: ProductSettings = productSettings): string => `${settings.address || new URL(API_URL, location.href).host}/${slug}`
