import { nextTick } from 'vue'

/*
 * Motion: motion explains a change (something arrives, leaves, moves, changes or was refused) and never
 * decorates. Nothing loops (spinners aside), nothing moves on hover. Tokens are CSS (app/styles/base.css):
 * --dur-fast 120ms, --dur-base 180ms, --dur-slow 280ms, --ease-standard, --ease-exit. Under prefers-reduced-motion
 * everything here is off: values jump, nothing shakes or staggers, dialogs and rows appear and go at once.
 */
export const EASE_STANDARD = 'cubic-bezier(.2,.8,.2,1)'
export const EASE_EXIT = 'cubic-bezier(.4,0,1,1)'

export function reducedMotion(): boolean {
  return typeof window !== 'undefined' && !!window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
}

/** `ms`, or 0 under reduced motion: for waits that hold something on screen while it leaves. */
export const motionMs = (ms: number): number => (reducedMotion() ? 0 : ms)

/** One 6px shake over 300ms: a value that was refused. */
export function motionShake(el: Element | null | undefined): void {
  if (!el || !('animate' in el) || reducedMotion()) return
  ;(el as HTMLElement).animate(
    [{ transform: 'translateX(0)' }, { transform: 'translateX(-6px)' }, { transform: 'translateX(6px)' }, { transform: 'translateX(-4px)' }, { transform: 'translateX(3px)' }, { transform: 'translateX(0)' }],
    { duration: 300, easing: 'ease-in-out' },
  )
}

/** The field error lines a form shows (`p.text-destructive`, not an alert banner), visible ones only. */
export function fieldErrors(root: ParentNode): HTMLElement[] {
  return [...root.querySelectorAll<HTMLElement>('p.text-destructive, [data-field-error]')].filter((x) => !x.matches('[role=alert]') && x.offsetParent !== null)
}

/**
 * After a refused submit: focus the first field that shows an error and shake it once. The field is the closest
 * `.grid` around its error line (the label/input/error stack every form uses), else the line's parent.
 */
export function motionInvalid(root: ParentNode | null | undefined): void {
  void nextTick(() => {
    if (!root) return
    const msg = fieldErrors(root)[0]
    if (!msg) return
    const field = msg.closest('.grid') ?? msg.parentElement
    const input = field?.querySelector<HTMLElement>('input:not([type=hidden]):not([disabled]), textarea, select, button[role=combobox], [contenteditable=true]')
    input?.focus({ preventScroll: false })
    motionShake(field)
  })
}

type Box = Record<'height' | 'paddingTop' | 'paddingBottom' | 'marginTop' | 'marginBottom', string> & { opacity: number }
const ZERO: Box = { height: '0px', paddingTop: '0px', paddingBottom: '0px', marginTop: '0px', marginBottom: '0px', opacity: 0 }
function boxOf(el: HTMLElement, height: number): Box {
  const cs = getComputedStyle(el)
  return { height: `${height}px`, paddingTop: cs.paddingTop, paddingBottom: cs.paddingBottom, marginTop: cs.marginTop, marginBottom: cs.marginBottom, opacity: 1 }
}

/** Height + fade in for an element that just mounted (a Transition's enter hook). */
export function collapseIn(el: Element, done: () => void, ms = 180): void {
  const h = el as HTMLElement
  if (reducedMotion() || !h.animate) return done()
  const full = boxOf(h, h.scrollHeight)
  h.style.overflow = 'hidden'
  const a = h.animate([ZERO, full], { duration: ms, easing: EASE_STANDARD })
  a.onfinish = a.oncancel = () => {
    h.style.overflow = ''
    done()
  }
}

/** Height + fade out for an element about to leave (a Transition's leave hook); its padding and margins collapse too. */
export function collapseOut(el: Element, done: () => void, ms = 135): void {
  const h = el as HTMLElement
  if (reducedMotion() || !h.animate) return done()
  const full = boxOf(h, h.offsetHeight)
  h.style.overflow = 'hidden'
  const a = h.animate([full, ZERO], { duration: ms, easing: EASE_EXIT, fill: 'forwards' })
  a.onfinish = a.oncancel = () => done()
}

/** A cubic ease-out tween from `from` to `to` over `ms`; calls `set` every frame and returns a cancel function. */
export function tween(from: number, to: number, ms: number, set: (v: number) => void): () => void {
  if (reducedMotion() || typeof requestAnimationFrame === 'undefined' || from === to) {
    set(to)
    return () => {}
  }
  const t0 = performance.now()
  let raf = 0
  const step = (now: number) => {
    const k = Math.min(1, (now - t0) / ms)
    set(k < 1 ? from + (to - from) * (1 - Math.pow(1 - k, 3)) : to)
    if (k < 1) raf = requestAnimationFrame(step)
  }
  raf = requestAnimationFrame(step)
  return () => cancelAnimationFrame(raf)
}
