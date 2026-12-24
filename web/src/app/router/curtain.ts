import { isNavigationFailure, NavigationFailureType, START_LOCATION, type RouteMeta, type Router } from 'vue-router'
import { closeCurtain, openCurtain } from '@/app/composables/useCurtain'

/**
 * the curtain plays on every page change, sidebar navigation included, but not between sign-in steps
 * (routes with meta.area 'auth'), not between tabs (query/hash-only changes, no nested routes) and not on the very
 * first navigation (the boot curtain covers it). A route can opt out with meta.curtain = false.
 * Its `meta.label` is the i18n key shown as "Opening {page}…".
 */
type Place = { path: string; meta: RouteMeta }

export function playsCurtain(to: Place, from: Place): boolean {
  if ((from as unknown) === START_LOCATION) return false
  if (to.meta.curtain === false) return false
  if (to.path === from.path) return false
  if (to.meta.area === 'auth' && from.meta.area === 'auth') return false
  return true
}

/** Register after the auth guards so a redirect never closes the curtain twice. */
export function installCurtain(router: Router) {
  let played = false
  router.beforeEach(async (to, from) => {
    played = playsCurtain(to, from)
    if (played) await closeCurtain(typeof to.meta.label === 'string' ? to.meta.label : '')
  })
  router.afterEach((_to, _from, failure) => {
    if (!played) return
    // A canceled navigation was superseded: the newer one opens the curtain.
    if (failure && isNavigationFailure(failure, NavigationFailureType.cancelled)) return // glossary: allow (vue-router's name)
    played = false
    window.scrollTo?.({ top: 0 })
    void openCurtain()
  })
  router.onError(() => {
    played = false
    void openCurtain()
  })
}
