/**
 * Keeps what sits on the bottom of the window above a phone's on-screen keyboard. index.html asks for
 * `interactive-widget=resizes-content`: Chrome on Android then shrinks the page itself. Safari on an iPhone ignores it
 * and shrinks only the visible area, so whatever is fixed to the bottom stays behind the keys; how much the keyboard
 * covers goes into `--kb` (px; `0px` when it is down, or when the page shrank for it), and a bottom sheet or bar sits at
 * `bottom: var(--kb, 0px)`.
 */
interface Visible { height: number; offsetTop: number; scale: number }

/** The strip at the bottom of the page the keyboard covers. Zoomed in, the visible area is smaller for another reason: none. */
export function coveredByKeyboard(pageHeight: number, visible: Visible | null | undefined): number {
  if (!visible || Math.abs(visible.scale - 1) > 0.01) return 0
  const covered = Math.round(pageHeight - visible.height - visible.offsetTop)
  return covered > 60 ? covered : 0 // less than that is the browser's own bar moving
}

export function watchKeyboard(): void {
  const visible = window.visualViewport
  if (!visible) return
  const update = () => document.documentElement.style.setProperty('--kb', `${coveredByKeyboard(window.innerHeight, visible)}px`)
  visible.addEventListener('resize', update)
  visible.addEventListener('scroll', update)
}
