import { DEFAULT_ACCENT, deriveAccent, tokensOf, type AccentTokens } from '@/components/app/accent-swatches/accents'
import { topShade } from '@/components/app/accent-swatches/accentCore'

/*
 * The organization's accent: it recolors --primary, --ring, --primary-foreground and the
 * curtain (--curtain, --curtain-fg) and the colored top (--top, --top-light) in light and dark, and nothing else. One <style id="org-accent"> holds the
 * same selectors as tokens.css, one step more specific (html:root), so it wins whatever order the CSS loads in.
 * stores/org.ts calls applyAccent with the organization's stored tokens (the API derived them) whenever the
 * current organization or its accent changes, and with null when it clears. The value and the curtain pair are
 * remembered (bootbox.accent, bootbox.accent-curtain) so the boot curtain in index.html opens in the same color.
 */
export const ACCENT_STYLE_ID = 'org-accent'
export const ACCENT_STORAGE_KEY = 'bootbox.accent'
/** [light curtain, its text, dark curtain, its text]: what index.html's boot script paints before the app loads. */
export const ACCENT_CURTAIN_KEY = 'bootbox.accent-curtain'

export interface AccentVars {
  '--primary': string
  '--ring': string
  '--primary-foreground': string
  '--curtain': string
  '--curtain-fg': string
  '--top': string
  '--top-light': string
}

type AccentInput = string | AccentTokens | null | undefined

const TOKEN = /^\d{1,3} \d{1,3}% \d{1,3}(\.\d)?%$/

/** Tokens from the server are used as they are when they are well formed; anything else is derived. */
function resolveTokens(input: AccentInput): AccentTokens {
  if (input && typeof input === 'object') {
    const ok = (['l', 'lfg', 'd', 'dfg', 'cl', 'clfg', 'cd', 'cdfg'] as const).every((k) => TOKEN.test(String(input[k] ?? '')))
    return ok ? input : tokensOf(input.value)
  }
  return tokensOf(input)
}

/** The custom properties an accent sets in one theme. Unknown values resolve to the product default. */
export function accentVars(input: AccentInput, theme: 'light' | 'dark'): AccentVars {
  const t = resolveTokens(input)
  const dark = theme === 'dark'
  const primary = dark ? t.d : t.l
  const shade = topShade(primary, theme)
  return { '--primary': primary, '--ring': primary, '--primary-foreground': dark ? t.dfg : t.lfg, '--curtain': dark ? t.cd : t.cl, '--curtain-fg': dark ? t.cdfg : t.clfg, '--top': shade.top, '--top-light': shade.light }
}

const decl = (v: AccentVars) =>
  Object.entries(v)
    .map(([k, x]) => `${k}:${x}`)
    .join(';')

/** The stylesheet for an accent: light on :root, dark for the OS preference and for a forced data-theme="dark". */
export function accentCss(input: AccentInput): string {
  const light = decl(accentVars(input, 'light'))
  const dark = decl(accentVars(input, 'dark'))
  return [
    `html:root{${light}}`,
    `@media (prefers-color-scheme: dark){html:root:not([data-theme="light"]){${dark}}}`,
    `html:root[data-theme="dark"]{${dark}}`,
  ].join('\n')
}

/** The value that is actually applied for a requested one (unknown or empty → the product default). */
export function resolveAccent(input: AccentInput): string {
  if (input && typeof input === 'object') return resolveTokens(input).value
  return deriveAccent(input)?.value ?? DEFAULT_ACCENT
}

/**
 * Applies an organization's accent to the whole app: its stored tokens, a preset key or a color (the picker's live
 * preview). null or an unknown value restores the product default. Returns the value applied.
 */
export function applyAccent(input: AccentInput): string {
  const t = resolveTokens(input)
  if (typeof document === 'undefined') return t.value
  let el = document.getElementById(ACCENT_STYLE_ID) as HTMLStyleElement | null
  if (!el) {
    el = document.createElement('style')
    el.id = ACCENT_STYLE_ID
    document.head.appendChild(el)
  }
  el.dataset.accent = t.value
  el.textContent = accentCss(t)
  try {
    localStorage.setItem(ACCENT_STORAGE_KEY, t.value)
    localStorage.setItem(ACCENT_CURTAIN_KEY, JSON.stringify([t.cl, t.clfg, t.cd, t.cdfg]))
  } catch {
    /* storage blocked: the boot curtain falls back to the product default */
  }
  return t.value
}
