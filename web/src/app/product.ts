import type { ListView } from '@/components/app/list-card/types'

/** What a product sets once for its web app, in src/product/settings.json; none in Bootbox itself. All of it optional. */
export interface ProductSettings {
  /** The web address users open the product at, shown before an organization's address: "claims.example.com". */
  address?: string
  /** One short line under the product's name in the sidebar; in several languages: { "en": "…", "sw": "…" }. */
  subtitle?: string | Record<string, string>
  /** The view every list starts in on a wide screen; a list with its own start keeps it. */
  list_view?: ListView
  /** How its sign-in looks; a value there is not is the default. */
  sign_in?: Partial<SignInLook>
}

export interface SignInLook {
  /** Where the form is: beside the brand panel (`right`, `left`), or centered, bare (`center`) or on a see-through card (`card`). */
  layout: 'right' | 'left' | 'center' | 'card'
  /** Behind a centered form: the brand color, or the page's own background. */
  ground: 'brand' | 'plain'
  /** Where the product's line drawing (brand/line-*.svg) is: thin under the form, large behind it, or not shown. */
  line: 'foot' | 'fill' | 'off'
}

/** The choices there are, the default first. */
export const SIGN_IN = { layout: ['right', 'left', 'center', 'card'], ground: ['brand', 'plain'], line: ['foot', 'fill', 'off'] } as const

export const productSettings: ProductSettings = Object.values(import.meta.glob<ProductSettings>('../product/settings.json', { eager: true, import: 'default' }))[0] ?? {}

export const readSignInLook = ({ sign_in: own = {} }: ProductSettings = productSettings): SignInLook => {
  const pick = <T extends string>(choices: readonly T[], value?: T): T => (value && choices.includes(value) ? value : choices[0]!)
  return { layout: pick(SIGN_IN.layout, own.layout), ground: pick(SIGN_IN.ground, own.ground), line: pick(SIGN_IN.line, own.line) }
}
export const signInLook = readSignInLook()

/** Where an organization is found: the product's web address (else the one the app is opened at), then its slug. */
export const webAddress = (slug = '', settings: ProductSettings = productSettings): string => `${settings.address || location.host}/${slug}`

/** The line under the product's name in a language, else in English; empty when the product sets none. */
export const productSubtitle = (language: string, { subtitle }: ProductSettings = productSettings): string =>
  (typeof subtitle === 'string' ? subtitle : (subtitle?.[language] ?? subtitle?.en)) ?? ''
