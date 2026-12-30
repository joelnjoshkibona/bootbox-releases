import { isNavigationFailure, NavigationFailureType, START_LOCATION, type RouteMeta, type Router } from 'vue-router'
import { closeCurtain, openCurtain } from '@/app/composables/useCurtain'
import { arriveAtPage, leavePage } from '@/app/composables/usePageVeil'

/**
 * What a change of page shows. Between two pages of the organization: the page that arrives rises in, under a veil
 * meanwhile when it is not there at once. Where the whole screen changes (in and out of the app): the curtain. Neither
 * between sign-in steps (routes with meta.area 'auth'), between tabs (query/hash-only changes, no nested routes) nor on
 * the very first navigation (the boot curtain covers it). A route can opt out with meta.curtain = false.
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

/** Between two pages of the app the menu stays, so only the page changes, with the veil. The curtain is for everything changing: into the app and out of it. */
const isInside = (to: Place, from: Place) => !!to.meta.org && !!from.meta.org && to.path.split('/')[1] === from.path.split('/')[1]

/** Register after the auth guards so a redirect never closes the curtain twice. */
export function installCurtain(router: Router) {
  let played = false
  let veiled = false
  router.beforeEach(async (to, from) => {
    const label = typeof to.meta.label === 'string' ? to.meta.label : ''
    const plays = playsCurtain(to, from)
    veiled = plays && isInside(to, from)
    played = plays && !veiled
    if (veiled) leavePage(label)
    else arriveAtPage(false) // a tab or a filter instead of the page that was loading: its veil goes
    if (played) await closeCurtain(label)
  })
  router.afterEach((_to, _from, failure) => {
    // A canceled navigation was superseded: the newer one opens the curtain, or takes the veil away.
    if (failure && isNavigationFailure(failure, NavigationFailureType.cancelled)) return // glossary: allow (vue-router's name)
    if (veiled) {
      veiled = false
      arriveAtPage(!failure)
      if (!failure) window.scrollTo?.({ top: 0 })
      return
    }
    if (!played) return
    played = false
    window.scrollTo?.({ top: 0 })
    void openCurtain()
  })
  router.onError(() => {
    played = veiled = false
    arriveAtPage(false)
    void openCurtain()
  })
}
