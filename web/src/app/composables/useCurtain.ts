import { reactive } from 'vue'

/**
 * Page transition curtain state machine (prototype runCurtain). Two halves close (440ms), the page swaps
 * while closed (the loader only shows after 300ms, a CSS delay), then the halves open (600ms).
 * Nothing runs under prefers-reduced-motion: the state stays `idle`.
 */
export type CurtainState = 'idle' | 'closing' | 'closed' | 'opening'

export const CURTAIN_CLOSE_MS = 440
export const CURTAIN_OPEN_MS = 600
/** Pause after the new page renders, before the halves open (lets its first paint settle). */
export const CURTAIN_SETTLE_MS = 90
/** The first-load curtain stays at least this long so "Loading Bootbox…" never flashes. */
export const CURTAIN_BOOT_MIN_MS = 300

const reduced = () => typeof window !== 'undefined' && !!window.matchMedia?.('(prefers-reduced-motion: reduce)').matches

export const curtain = reactive<{ state: CurtainState; booting: boolean; /** i18n key of the page being opened. */ label: string }>({
  state: reduced() ? 'idle' : 'closed',
  booting: !reduced(),
  label: '',
})

const wait = (ms: number) => new Promise<void>((r) => setTimeout(r, ms))
let epoch = 0
let closing: Promise<void> | null = null

/** Closes the curtain; resolves once it is fully closed. Safe to call while already closing or closed. */
export function closeCurtain(label = ''): Promise<void> {
  if (reduced()) return Promise.resolve()
  epoch++
  curtain.label = label
  if (curtain.state === 'closed') return Promise.resolve()
  if (curtain.state === 'closing' && closing) return closing
  curtain.state = 'closing'
  closing = wait(CURTAIN_CLOSE_MS).then(() => {
    curtain.state = 'closed'
    closing = null
  })
  return closing
}

/** Opens the curtain after `settle` ms. A later closeCurtain() cancels it (the newer page change wins). */
export async function openCurtain(settle = CURTAIN_SETTLE_MS): Promise<void> {
  if (reduced() || curtain.state === 'idle') return
  const mine = ++epoch
  if (closing) await closing
  await wait(settle)
  if (mine !== epoch) return
  curtain.state = 'opening'
  await wait(CURTAIN_OPEN_MS)
  if (mine !== epoch) return
  curtain.state = 'idle'
  curtain.booting = false
}

/** First load: the curtain starts closed (also in index.html) and opens once fonts and the first route are ready. */
export async function bootCurtain(ready: Promise<unknown>): Promise<void> {
  if (reduced()) {
    curtain.booting = false
    return
  }
  const fonts = typeof document !== 'undefined' && document.fonts?.ready ? Promise.race([document.fonts.ready, wait(1200)]) : Promise.resolve()
  await Promise.all([fonts, ready, wait(CURTAIN_BOOT_MIN_MS)])
  await openCurtain(0)
}

/** Test helper. */
export function resetCurtain(state: CurtainState = reduced() ? 'idle' : 'closed') {
  epoch++
  closing = null
  curtain.state = state
  curtain.booting = state !== 'idle'
  curtain.label = ''
}
