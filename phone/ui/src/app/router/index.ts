// evaluated before createWebHistory below, so the app's Back guard sits under the router's first entry.
import { followBackWith } from '@/app/lib/phoneBack'
import { appLog, describeReason } from '@/app/device/log'
import { routePattern } from '@/app/lib/requestLog'
import { ON_PHONE } from '@/app/lib/thisPhone'
import { connection, installConnection } from '@/app/lib/connection'
import { apiContext, apiHooks } from '@/app/lib/api'
import { owesTwoStep, TWO_STEP_SETUP } from '@/app/lib/twoStepOwed'
import { useAuthStore } from '@/app/stores/auth'
import { useOrgStore } from '@/app/stores/org'
import { createRouter, createWebHistory, isNavigationFailure, NavigationFailureType, type RouteRecordRaw } from 'vue-router'
import { modules } from '@/app/modules'
import { applySavedLang } from '@/app/lib/systemLang'
import { has, installBackend } from '@/app/backend'
import { productBackend } from '@/app/backend/product'
import { installPageMotion } from '@/app/motion/nav'
import { withScreens } from '@/app/extensions'

declare module 'vue-router' {
  interface RouteMeta {
    /** Reachable without signing in. */
    public?: boolean
    /** One of the four tabs: the shell shows the bottom bar. */
    tab?: boolean
    /** Under /:org: the organization must be one of the user's. */
    org?: boolean
    /** The permission the page needs (the page says "No access" without it). */
    perm?: string
  }
}

/**
 * The phone's pages and their addresses. They are the website's, /{org}/approvals/{uuid}, so a notification's
 * link and a shared link open the same page. A page the phone has no screen for yet shows a plain notice.
 */
// the product's backend (if any) is wired before the first request
installBackend(productBackend)
// the saved language is applied before the first screen draws
applySavedLang()
// the pages are what the phone's modules declare (src/modules/*/module.ts); nothing is listed here.
for (const m of modules) m.setup?.()

// a module may draw one screen of another instead (ModuleDefinition.screens)
const routes: RouteRecordRaw[] = withScreens([
  { path: '/', name: 'start', component: { render: () => null } },
  ...modules.flatMap((m) => m.rootRoutes ?? []),
  {
    path: '/:org',
    component: () => import('@/app/layout/PhoneShell.vue'),
    meta: { org: true },
    children: [
      ...modules.flatMap((m) => m.routes ?? []),
      // a page the phone has no screen for: a plain notice, never a blank
      { path: ':rest(.*)*', name: 'page', component: () => import('@/app/screens/NotYet.vue') },
    ],
  },
], modules)

export const router = createRouter({ history: createWebHistory(), routes })

// the phone's Back goes to the page's parent when nothing is behind it, and the organization's first page is the
// last before leaving
followBackWith(
  (path) => void router.replace(path),
  () => {
    const org = router.currentRoute.value.params.org
    return typeof org === 'string' && org ? `/${org}` : null
  },
)
installConnection(router)
// The app log follows the pages by name (never their ids or words), so a shared log shows where the user went, and
// says why a page change failed or was stopped.
router.afterEach((to, from, failure) => {
  const where = `${String(from.name ?? from.matched.at(-1)?.path ?? '-')} → ${String(to.name ?? to.matched.at(-1)?.path ?? '-')}`
  if (!failure) return appLog.debug('nav', where)
  if (isNavigationFailure(failure, NavigationFailureType.aborted)) appLog.warn('nav', `${where} stopped by a guard`)
})
router.onError((e, to) => appLog.error('nav', `to ${String(to.name ?? to.matched.at(-1)?.path ?? '-')} failed: ${describeReason(e)}`))
// pages push, pop or fade by the navigation
installPageMotion(router)

/** Where "/" sends someone: sign in, the organization they chose to open every time, or the chooser. */
async function startPage(): Promise<string> {
  if (!useAuthStore().signedIn) return '/login'
  const slug = await useOrgStore().startSlug().catch(() => null)
  return slug ? `/${slug}` : '/orgs'
}

/**
 * Where an address under no organization of this user goes: the chooser, or their first organization in an app without
 * one (on the phone the Auth module is left out). There "/orgs" would itself be read as an organization, and sent to
 * "/orgs" again without end. With neither, the app stays where it is.
 */
function noOrgPage(): string | false {
  if (!router.resolve('/orgs').meta.org) return '/orgs'
  const first = useOrgStore().orgs[0]
  return first ? `/${first.slug}` : false
}

apiHooks.onUnauthorized = (path) => {
  // on the phone there is no sign-in to lose; a server that refuses "this phone" never ends it
  if (ON_PHONE) return appLog.warn('auth', `401 from ${path ? routePattern(path) : 'a request'}: kept (this phone has no sign-in)`)
  const auth = useAuthStore()
  if (!auth.signedIn) return
  appLog.warn('auth', `signed out: 401 from ${path ? routePattern(path) : 'a request'}`)
  auth.clear()
  void router.replace({ name: 'ended' })
}

/**
 * Makes the address's organization the current one, with its profile and permissions. Returns where to go instead when
 * it is not one of the user's.
 */
async function openOrg(slug: string): Promise<string | false | undefined> {
  const auth = useAuthStore()
  const orgs = useOrgStore()
  try {
    await orgs.fetchMine()
  } catch {
    return noOrgPage()
  }
  if (!orgs.orgs.some((o) => o.slug === slug)) return noOrgPage()
  if (orgs.slug !== slug || auth.profileOrg !== slug || !auth.profileLoaded) {
    orgs.setCurrent(slug)
    auth.profileLoaded = false
    await auth.loadProfile().catch(() => undefined)
  }
}

/** The organization requires an authenticator app this user has not set up yet: the setup step, while the server can be asked. */
const owed = () => owesTwoStep(useAuthStore().user, { onPhone: ON_PHONE, offline: connection.lost }) && router.hasRoute(TWO_STEP_SETUP)

// The server refused the organization's data until the step is done (the requirement was switched on since the profile
// loaded, or an old screen asked): the step opens, whatever screen asked. The profile is asked again on the way.
apiHooks.onTwoStepRequired = (path) => {
  const slug = apiContext.organization
  const here = router.currentRoute.value
  if (ON_PHONE || !slug || here.name === TWO_STEP_SETUP || !router.hasRoute(TWO_STEP_SETUP)) return
  appLog.warn('auth', `two-step setup owed: 403 from ${routePattern(path)}`)
  useAuthStore().profileLoaded = false
  void router.replace({ name: TWO_STEP_SETUP, params: { org: slug }, query: here.params.org === slug ? { redirect: here.fullPath } : {} })
}

router.beforeEach(async (to) => {
  const auth = useAuthStore()
  const orgs = useOrgStore()
  if (to.name === 'start') return startPage()
  if (!auth.signedIn) {
    if (to.name === 'twofa' && !auth.pending) return { name: 'login' }
    if (to.meta.public) return
    return { name: 'login', query: { redirect: to.fullPath } }
  }
  if (to.name === 'login' || to.name === 'twofa' || to.name === 'forgot' || to.name === 'ended') return '/orgs'
  if (to.meta.org) {
    const slug = String(to.params.org)
    const elsewhere = await openOrg(slug)
    if (elsewhere !== undefined) return elsewhere
    // nothing of the organization opens before the step it requires
    if (owed()) return { name: TWO_STEP_SETUP, params: { org: slug }, query: { redirect: to.fullPath } }
  } else if (to.name === TWO_STEP_SETUP) {
    const slug = String(to.params.org)
    const elsewhere = await openOrg(slug)
    if (elsewhere !== undefined) return elsewhere
    // done, or not required (any more): into the organization
    if (!owed()) return `/${slug}`
  } else if (to.name === 'orgs') {
    // a backend with one organization per account has no picker; that organization opens at once
    if (!has('organizations')) {
      const one = (await orgs.fetchMine().catch(() => []))[0]
      if (one) return `/${one.slug}`
    }
    orgs.setCurrent(null)
  }
})
