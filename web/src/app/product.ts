import type { ListView } from '@/components/app/list-card/types'

/** What a product sets once for its web app, in src/product/settings.json; none in Bootbox itself. All of it optional. */
export interface ProductSettings {
  /** The web address users open the product at, shown before an organization's address: "claims.example.com". */
  address?: string
  /** One short line under the product's name in the sidebar; in several languages: { "en": "…", "sw": "…" }. */
  subtitle?: string | Record<string, string>
  /** The view every list starts in on a wide screen; a list with its own start keeps it. */
  list_view?: ListView
}

export const productSettings: ProductSettings = Object.values(import.meta.glob<ProductSettings>('../product/settings.json', { eager: true, import: 'default' }))[0] ?? {}

/** Where an organization is found: the product's web address (else the one the app is opened at), then its slug. */
export const webAddress = (slug = '', settings: ProductSettings = productSettings): string => `${settings.address || location.host}/${slug}`

/** The line under the product's name in a language, else in English; empty when the product sets none. */
export const productSubtitle = (language: string, { subtitle }: ProductSettings = productSettings): string =>
  (typeof subtitle === 'string' ? subtitle : (subtitle?.[language] ?? subtitle?.en)) ?? ''
