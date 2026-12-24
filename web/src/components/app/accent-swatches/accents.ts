/**
 * The six preset accents, one table for the whole app (prototype parts_helpers.js ACCENTS).
 * An organization may also pick any `#rrggbb`: accentCore.ts derives every token from it.
 * - `l` / `d`: the light and dark HSL triples. A form's accent (`accentStyle`), the organization badge and, for the
 *   organization's accent, `--primary` and `--ring` (applyAccent, composables/useAccent.ts).
 * - `fgL` / `fgD`: `--primary-foreground` where the accent needs its own (else the product default).
 * - `curtain`: the page-change curtain pair per theme, `[background, foreground]`, each at least 6:1.
 */
import { deriveAccent, PRESETS, type AccentTokens } from '@/components/app/accent-swatches/accentCore'
import brand from '@brand/brand.json'

export { accentChecks, deriveAccent, hslToHex, isAccent, isHexAccent, PRESETS, type AccentCheck, type AccentTokens } from '@/components/app/accent-swatches/accentCore'

export interface Accent {
  label: string
  l: string
  d: string
  fgL?: string
  fgD?: string
  curtain: { light: [string, string]; dark: [string, string] }
}

/** The six presets as the accents table; the values come from accentCore.ts, which the API mirrors. */
export const ACCENTS: Record<string, Accent> = Object.fromEntries(
  Object.entries(PRESETS).map(([k, p]) => [k, { label: p.label, l: p.l, d: p.d, ...(p.dfg ? { fgD: p.dfg } : {}), curtain: { light: [p.cl, p.clfg], dark: [p.cd, p.cdfg] } } as Accent]),
)

export const ACCENT_KEYS = Object.keys(ACCENTS)

/**
 * The product's accent when an organization has none or an unknown one (Bootbox is blue): `accent` in the product's own
 * brand/brand.json, a preset key or a `#rrggbb` (the API's brand/brand.json says the same). npm run brand paints its
 * tokens into brand/brand.css and the boot curtain.
 */
export const DEFAULT_ACCENT: string = brand.accent

/** Every token for an accent value (a preset or a color), falling back to the product default. */
export function tokensOf(value: string | null | undefined): AccentTokens {
  return deriveAccent(value) ?? (deriveAccent(DEFAULT_ACCENT) as AccentTokens)
}

/**
 * The two variables a `.form-theme` element (`bg-fa`, `text-fa-fg`) needs to paint itself in some organization's
 * accent rather than the current one: badges, dots and swatches (the prototype's accChip). Works for presets and colors.
 */
export function accentChip(value: string | null | undefined): Record<string, string> {
  const t = tokensOf(value)
  return { '--fa-l': t.l, '--fa-d': t.d }
}

/** The accent for a preset key or a color, falling back to the product default (a color gets its derived table row). */
export function accentOf(value: string | null | undefined): Accent {
  const t = tokensOf(value)
  return (
    ACCENTS[t.value] ?? { label: t.value.toUpperCase(), l: t.l, d: t.d, fgL: t.lfg, fgD: t.dfg, curtain: { light: [t.cl, t.clfg], dark: [t.cd, t.cdfg] } }
  )
}

/**
 * The style that gives an element (with the `form-theme` class) a form's accent: `bg-fa`, `text-fa` and
 * `text-fa-fg` below it follow the key and the light / dark theme. Unknown keys fall back to teal (form accents).
 */
export function accentStyle(key: string | null | undefined): Record<string, string> {
  const a = ACCENTS[key ?? ''] ?? ACCENTS.teal
  return { '--fa-l': a.l, '--fa-d': a.d }
}
