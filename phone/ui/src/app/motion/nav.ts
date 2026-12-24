import { reactive } from 'vue'
import type { Router } from 'vue-router'

/**
 * which way the page moves, decided by the navigation, never by a screen. A deeper page pushes in from the right,
 * Back pops it out to the right, a bottom-bar tab or a top-level page fades. A wizard sets `step-next` / `step-back`
 * on its own body with PageTransition's `kind` prop.
 */
export type PageMove = 'push' | 'pop' | 'tab' | 'step-next' | 'step-back' | 'none'

export const pageMotion = reactive<{ kind: PageMove }>({ kind: 'none' })

/** The history position the router keeps in `history.state.position`: larger is forward, smaller is Back. */
let last = 0

/** Watches the router: the direction comes from the history position, a tab from `meta.tab` on both ends. */
export function installPageMotion(router: Router) {
  last = (window.history.state as { position?: number } | null)?.position ?? 0
  router.afterEach((to, from, failure) => {
    if (failure) return
    const pos = (window.history.state as { position?: number } | null)?.position ?? last
    if (!from.matched.length) pageMotion.kind = 'none' // the first page: the splash opens onto it
    else if (to.path === from.path) pageMotion.kind = 'none' // a changed query (filter, search, scope) moves nothing
    else if (to.meta.tab && from.meta.tab) pageMotion.kind = 'tab'
    else pageMotion.kind = pos < last ? 'pop' : 'push'
    last = pos
  })
}

/**
 * The leaving page or wizard step is pinned at its own box (where it was, its own width and height),
 * never `position: absolute; inset: 0`, which stretches it over the nearest positioned box: a step's body then rose
 * over the wizard's header and steps on every Next and Back.
 */
export function pinLeaving(el: Element) {
  const node = el as HTMLElement
  const box = { top: node.offsetTop, left: node.offsetLeft, width: node.offsetWidth, height: node.offsetHeight }
  Object.assign(node.style, { position: 'absolute', top: `${box.top}px`, left: `${box.left}px`, width: `${box.width}px`, height: `${box.height}px` })
}
