import { IS_APP, nativeCall } from '@/app/lib/native'

/**
 * Keep sheets and forms above the on-screen keyboard (B4; DeviceUtils.GetKeyboard). On some phones (Android 10) the keyboard
 * opens on top of the web view without resizing it, so it hides the lower part of a sheet and the field being typed in. While a
 * text field has focus this asks Android how much of the screen the keyboard covers, writes it to `--kbd` (px; `0px` when it is
 * down), and scrolls the field into view. A sheet sits at `bottom: var(--kbd)`.
 *
 * Newer phones (Android 15 and 16, edge to edge: a Samsung) do not resize the window. Their web view shrinks only the
 * visible area and scrolls it to the field, so lifting by the keyboard's height again floated a sheet a keyboard
 * above it and took the header off the top. index.html asks for `interactive-widget=resizes-content` (a web view that
 * honors it shrinks the page itself); where it is ignored, the app and its layers follow the visible area instead
 * (`fitVisible`: its height, at its offset), so the header stays on top and a sheet on the keys. `--kbd` is only
 * what the keyboard still covers: its height less what the page or the visible area already gave up (`keyboardOverlap`).
 */
const TEXT = 'input:not([type=checkbox]):not([type=radio]):not([type=button]):not([type=submit]), textarea, [contenteditable=true]'
let started = false
let ask = 0
/** The web view's height with the keyboard down (taller after a rotation or when the system bars hide). */
let fullHeight = 0

/** The page's height, or the visible area's when the web view shrank only that for the keyboard. */
const visibleHeight = () => Math.min(window.innerHeight, window.visualViewport?.height ?? window.innerHeight)

/** How much of the page the keyboard still covers: its height, less what the window shrank for it. */
export function keyboardOverlap(keyboard: number, full: number, now: number): number {
  if (keyboard <= 0) return 0
  return Math.max(0, Math.round(keyboard - Math.max(0, full - now)))
}

export function setKeyboard(height: number, root: HTMLElement = document.documentElement): void {
  root.style.setProperty('--kbd', `${Math.max(0, Math.round(height))}px`)
}

async function read(): Promise<number> {
  const r = await nativeCall<{ visible?: boolean; height?: number }>('DeviceUtils.GetKeyboard')
  return r?.visible ? Number(r.height) || 0 : 0
}

/** Asks a few times: the answer can lag the focus by a frame. */
async function settle(target: Element | null) {
  const mine = ++ask
  for (const ms of [0, 120, 300, 700]) {
    await new Promise((r) => setTimeout(r, ms === 0 ? 0 : ms))
    if (mine !== ask) return
    const h = await read()
    setKeyboard(keyboardOverlap(h, fullHeight, visibleHeight()))
    if (h > 120) {
      // nearest, not center: centring scrolled the whole page and took the header off the top
      ;(target as HTMLElement | null)?.scrollIntoView?.({ block: 'nearest', behavior: 'smooth' })
      return
    }
  }
}

/** The visible area's box while the web view shrank only that, or null when the page and the visible area are one. */
export function visibleBox(innerHeight: number, vv: { height: number; offsetTop: number } | null | undefined): { top: number; height: number } | null {
  if (!vv || vv.height >= innerHeight - 1) return null
  return { top: Math.round(vv.offsetTop), height: Math.round(vv.height) }
}

const FRAMES = ['app', 'phone-layers']

/** Puts the app and its layers over the visible area (or back to the whole page). */
function fitVisible() {
  const box = visibleBox(window.innerHeight, window.visualViewport)
  // the navigation bar is under the keyboard then: what sits on the keyboard needs no room for it (--kb-open, 0 or 1)
  document.documentElement.style.setProperty('--kb-open', box ? '1' : '0')
  for (const id of FRAMES) {
    const el = document.getElementById(id)
    if (!el) continue
    if (box) Object.assign(el.style, { position: 'fixed', left: '0', right: '0', top: `${box.top}px`, bottom: 'auto', height: `${box.height}px` })
    else Object.assign(el.style, { position: '', left: '', right: '', top: '', bottom: '', height: '' })
  }
}

export function startKeyboard(): void {
  if (!IS_APP || started) return
  started = true
  fullHeight = window.innerHeight
  document.addEventListener('focusin', (e) => {
    const t = e.target as Element | null
    if (t?.matches?.(TEXT)) void settle(t)
  })
  document.addEventListener('focusout', () => {
    ask++
    setTimeout(() => {
      if (!document.activeElement?.matches?.(TEXT)) setKeyboard(0)
    }, 150)
  })
  window.visualViewport?.addEventListener('resize', fitVisible)
  window.visualViewport?.addEventListener('scroll', fitVisible)
  window.addEventListener('resize', () => {
    if (document.activeElement?.matches?.(TEXT)) void settle(document.activeElement)
    else fullHeight = window.innerHeight // no keyboard: this is the full height (a rotation, the bars)
  })
}
