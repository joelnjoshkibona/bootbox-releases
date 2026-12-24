/*
 * an organization's accent is a kit preset or any `#rrggbb`; one input gives every token in both themes, and
 * contrast is enforced by darkening (never refused). A port of the kit's ACCENT-CORE (prototype parts_helpers.js).
 * The API runs the same derivation (AccentTokens.php) and both must reproduce the kit's accent vectors (each part's tests hold a copy).
 *
 * No imports and only erasable TypeScript: the brand step (scripts/brand.mjs) imports this file directly with Node.
 */

/** Every token an accent sets: light and dark primary with their foregrounds, and the curtain pair per theme. */
export interface AccentTokens {
  value: string
  preset: boolean
  l: string
  lfg: string
  d: string
  dfg: string
  cl: string
  clfg: string
  cd: string
  cdfg: string
  adjusted: { from: string; to: string } | null
}

export interface AccentPreset {
  label: string
  l: string
  d: string
  dfg?: string
  cl: string
  clfg: string
  cd: string
  cdfg: string
}

/** The six kit presets (they all pass the contrast checks). */
export const PRESETS: Record<string, AccentPreset> = {
  teal: { label: 'Teal', l: '174 72% 26%', d: '170 62% 46%', cl: '170 62% 46%', clfg: '174 80% 8%', cd: '166 58% 13%', cdfg: '166 40% 92%' },
  blue: { label: 'Blue', l: '221 83% 45%', d: '217 91% 64%', dfg: '222 47% 8%', cl: '217 91% 64%', clfg: '221 80% 8%', cd: '217 58% 13%', cdfg: '217 40% 92%' },
  violet: { label: 'Violet', l: '262 62% 50%', d: '262 80% 72%', cl: '262 80% 72%', clfg: '262 80% 8%', cd: '262 58% 13%', cdfg: '262 40% 92%' },
  rose: { label: 'Rose', l: '346 72% 44%', d: '346 80% 66%', cl: '346 80% 66%', clfg: '346 80% 8%', cd: '346 58% 13%', cdfg: '346 40% 92%' },
  amber: { label: 'Amber', l: '28 90% 36%', d: '38 92% 56%', cl: '38 92% 56%', clfg: '28 80% 8%', cd: '38 58% 13%', cdfg: '38 40% 92%' },
  slate: { label: 'Slate', l: '215 25% 27%', d: '215 20% 72%', cl: '215 20% 72%', clfg: '215 80% 8%', cd: '215 25% 15%', cdfg: '215 20% 92%' },
}

/** The minimums after derivation: button text, primary against the page, curtain text. */
export const ACCENT_MIN = { text: 4.5, ui: 3, curtain: 6 }

type Hsl = [number, number, number]
const PAGE: { l: Hsl; d: Hsl } = { l: [0, 0, 100], d: [240, 10, 3.9] }
const INK: { light: Hsl; dark: Hsl } = { light: [0, 0, 98], dark: [240, 10, 4] }

const parse = (t: string): Hsl => String(t).trim().split(/\s+/).map(parseFloat) as Hsl
const str = ([h, s, l]: Hsl): string => `${Math.round(h)} ${Math.round(s)}% ${Math.round(l * 10) / 10}%`

function rgb([h, s, l]: Hsl): number[] {
  s /= 100
  l /= 100
  const k = (n: number) => (n + h / 30) % 12
  const a = s * Math.min(l, 1 - l)
  return [0, 8, 4].map((n) => l - a * Math.max(-1, Math.min(k(n) - 3, 9 - k(n), 1)))
}

function lum(c: Hsl): number {
  return rgb(c)
    .map((v) => (v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4)))
    .reduce((t, v, i) => t + v * [0.2126, 0.7152, 0.0722][i], 0)
}

/** WCAG contrast of two HSL colors, as triples or `h s% l%` strings. */
export function contrast(a: Hsl | string, b: Hsl | string): number {
  const x = lum(typeof a === 'string' ? parse(a) : a)
  const y = lum(typeof b === 'string' ? parse(b) : b)
  return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05)
}

/** `#rrggbb` → HSL, or null. */
export function hexToHsl(hex: string): Hsl | null {
  const m = /^#?([0-9a-f]{6})$/i.exec(String(hex || '').trim())
  if (!m) return null
  const [r, g, b] = [0, 2, 4].map((i) => parseInt(m[1].slice(i, i + 2), 16) / 255)
  const mx = Math.max(r, g, b)
  const mn = Math.min(r, g, b)
  const l = (mx + mn) / 2
  const d = mx - mn
  if (!d) return [0, 0, l * 100]
  const s = d / (1 - Math.abs(2 * l - 1))
  const h = mx === r ? ((g - b) / d) % 6 : mx === g ? (b - r) / d + 2 : (r - g) / d + 4
  return [(h * 60 + 360) % 360, s * 100, l * 100]
}

/** HSL (triple or string) → `#rrggbb`. */
export function hslToHex(c: Hsl | string): string {
  return '#' + rgb(typeof c === 'string' ? parse(c) : c).map((v) => Math.round(v * 255).toString(16).padStart(2, '0')).join('')
}

export const isHexAccent = (v: unknown): boolean => /^#[0-9a-f]{6}$/i.test(String(v ?? ''))

/** A preset key or a `#rrggbb`: the only values the API accepts. */
export const isAccent = (v: unknown): boolean => (typeof v === 'string' && Object.prototype.hasOwnProperty.call(PRESETS, v)) || isHexAccent(v)

/** Every token for a preset key or a `#rrggbb`; null for anything else. */
export function deriveAccent(value: string | null | undefined): AccentTokens | null {
  if (typeof value !== 'string') return null
  if (Object.prototype.hasOwnProperty.call(PRESETS, value)) {
    const a = PRESETS[value]
    return { value, preset: true, l: a.l, lfg: str(INK.light), d: a.d, dfg: a.dfg ?? str(INK.dark), cl: a.cl, clfg: a.clfg, cd: a.cd, cdfg: a.cdfg, adjusted: null }
  }
  const base = isHexAccent(value) ? hexToHsl(value) : null
  if (!base) return null
  const [h0, s0, l0] = base
  const h = Math.round(h0)
  const s = Math.round(s0)
  const sd = Math.min(s, 85)
  const sc = Math.min(s, 58)
  const r = (x: number) => Math.round(x * 10) / 10
  const C = (a: Hsl, b: Hsl) => contrast(a.map(r) as Hsl, b)
  let l = r(Math.min(l0, 60))
  while (l > 4 && C([h, s, l], INK.light) < ACCENT_MIN.text) l = r(l - 0.5)
  let d = r(Math.min(Math.max(l0 + 20, 46), 80))
  while (d < 96 && C([h, sd, d], INK.dark) < ACCENT_MIN.text) d = r(d + 0.5)
  let cl = d
  const clfg: Hsl = [h, Math.min(80, s), 8]
  while (cl < 97 && C([h, sd, cl], clfg) < ACCENT_MIN.curtain) cl = r(cl + 0.5)
  let cd = 13
  const cdfg: Hsl = [h, Math.min(40, s), 92]
  while (cd > 3 && C([h, sc, cd], cdfg) < ACCENT_MIN.curtain) cd = r(cd - 0.5)
  const lower = value.toLowerCase()
  const lightPrimary = str([h, s, l])
  return {
    value: lower,
    preset: false,
    l: lightPrimary,
    lfg: str(INK.light),
    d: str([h, sd, d]),
    dfg: str(INK.dark),
    cl: str([h, sd, cl]),
    clfg: str(clfg),
    cd: str([h, sc, cd]),
    cdfg: str(cdfg),
    adjusted: Math.abs(l - l0) > 0.5 ? { from: lower, to: hslToHex(lightPrimary) } : null,
  }
}

export interface AccentCheck {
  theme: 'light' | 'dark'
  what: 'text' | 'ui' | 'curtain'
  ratio: number
  min: number
  pass: boolean
}

/** The six rules (three per theme) for a set of tokens; the tests and the picker both read this. */
export function accentChecks(t: AccentTokens): AccentCheck[] {
  const c = (a: Hsl | string, b: Hsl | string) => Math.round(contrast(a, b) * 10) / 10
  const rows: Omit<AccentCheck, 'pass'>[] = [
    { theme: 'light', what: 'text', ratio: c(t.lfg, t.l), min: ACCENT_MIN.text },
    { theme: 'light', what: 'ui', ratio: c(t.l, PAGE.l), min: ACCENT_MIN.ui },
    { theme: 'light', what: 'curtain', ratio: c(t.clfg, t.cl), min: ACCENT_MIN.curtain },
    { theme: 'dark', what: 'text', ratio: c(t.dfg, t.d), min: ACCENT_MIN.text },
    { theme: 'dark', what: 'ui', ratio: c(t.d, PAGE.d), min: ACCENT_MIN.ui },
    { theme: 'dark', what: 'curtain', ratio: c(t.cdfg, t.cd), min: ACCENT_MIN.curtain },
  ]
  return rows.map((x) => ({ ...x, pass: x.ratio >= x.min }))
}

const rgbToHsl = (c: number[]): Hsl => hexToHsl('#' + c.map((v) => Math.round(Math.min(1, Math.max(0, v)) * 255).toString(16).padStart(2, '0')).join('')) as Hsl

/**
 * The colored top (behind the greeting, the profile, the menu's head, sign-in and a record's card): a deep shade of an
 * accent's primary, and the light in its corner. The same recipe for every accent, so white text on it always reads; no
 * accent has a shade of its own to choose. Worked out here, as finished colors: an older web view has no color-mix.
 */
export function topShade(primary: string, theme: 'light' | 'dark'): { top: string; light: string } {
  const accent = rgb(parse(primary))
  const mix = (a: number[], b: number[], part: number) => a.map((v, i) => v * part + b[i]! * (1 - part))
  const dark = theme === 'dark'
  const top = mix(accent, dark ? [6 / 255, 8 / 255, 14 / 255] : [5 / 255, 7 / 255, 13 / 255], dark ? 0.2 : 0.36)
  return { top: str(rgbToHsl(top)), light: str(rgbToHsl(mix(accent, top, dark ? 0.34 : 0.6))) }
}
