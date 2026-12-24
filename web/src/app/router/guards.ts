import type { RouteLocationRaw, Router } from 'vue-router'
import { apiHooks } from '@/app/lib/api'
import { useAuthStore } from '@/app/stores/auth'
import { useMenusStore } from '@/app/stores/menus'
import { useOrgStore } from '@/app/stores/org'

/** A safe in-app redirect target (never an absolute URL). */
export function safeRedirect(value: unknown): string | null {
  return typeof value === 'string' && value.startsWith('/') && !value.startsWith('//') ? value : null
}

/**
 * Sign-in rules:
 * - not signed in → /login, remembering where they were going (?redirect=);
 * - signed in on /login (or its steps) → /orgs;
 * - /login/2fa without a pending step → /login;
 * - /:org must be one of the user's organizations, else /orgs; entering it sets X-Organization and loads the
 *   effective permissions for that organization.
 * - an organization that asks every user to use an authenticator app, while this user has none (the profile's
 *   two_step_owed), shows /:org/two-step before any of its pages, keeping the page asked for as ?redirect=; the step
 *   itself, once nothing is owed, goes on into the organization.
 * A 401 on any signed-in request clears the session and goes to /login. A 403 two_step_required (the requirement was
 * switched on while the user was working) opens the step for the organization open now.
 */
export function installGuards(router: Router) {
  apiHooks.onUnauthorized = () => {
    const auth = useAuthStore()
    if (!auth.signedIn) return
    auth.clear()
    const here = router.currentRoute.value
    void router.replace({ name: 'login', query: here.meta.public ? {} : { redirect: here.fullPath } })
  }

  // while the guard loads an organization it decides itself, from the profile, whether the step comes first
  let entering = false
  apiHooks.onTwoStepRequired = () => {
    const auth = useAuthStore()
    const slug = useOrgStore().slug
    const here = router.currentRoute.value
    if (entering || !auth.signedIn || !slug || here.name === 'two-step-required') return
    auth.profileLoaded = false // the profile, loaded again, says what is owed now
    void router.replace({ name: 'two-step-required', params: { org: slug }, query: here.meta.org ? { redirect: here.fullPath } : {} })
  }

  router.beforeEach(async (to): Promise<RouteLocationRaw | boolean | void> => {
    const auth = useAuthStore()
    const orgs = useOrgStore()

    if (!auth.signedIn) {
      if (to.name === 'twofa' && !auth.pending) return { name: 'login', query: to.query.redirect ? { redirect: to.query.redirect } : {} }
      if (to.meta.public) return
      return { name: 'login', query: to.fullPath === '/' ? {} : { redirect: to.fullPath } }
    }

    if (to.name === 'login' || to.name === 'twofa' || to.name === 'forgot') return { name: 'orgs' }

    if (to.meta.org) {
      const slug = String(to.params.org)
      try {
        await orgs.fetchMine()
      } catch {
        return { name: 'orgs' }
      }
      if (!orgs.orgs.some((o) => o.slug === slug)) return { name: 'orgs' }
      const menus = useMenusStore()
      if (orgs.slug !== slug || auth.profileOrg !== slug || !auth.profileLoaded || menus.loadedFor !== slug) {
        orgs.setCurrent(slug)
        auth.profileLoaded = false
        // The effective permissions and the menus belong to this organization: load both before the page.
        entering = true
        try {
          await Promise.all([
            auth.loadProfile().catch(() => undefined), // permissions stay empty: the page shows what a user with no access sees
            menus.load().catch(() => menus.clear()), // the shell shows a retry
          ])
        } finally {
          entering = false
        }
      }
      // The organization asks for an authenticator app this user does not have yet: its step comes before anything else.
      const owed = !!auth.user?.two_step_owed
      if (to.name === 'two-step-required') {
        if (!owed) return safeRedirect(to.query.redirect) ?? `/${slug}`
        return
      }
      if (owed) return { name: 'two-step-required', params: { org: slug }, query: to.path === `/${slug}` ? {} : { redirect: to.fullPath } }
      // Only the first segment names a page; one the menu does not know is the not-found page, at the same address.
      if (to.name === 'module' && menus.loaded && menus.access(String(to.params.section)).kind === 'unknown') {
        return { name: 'not-found', params: { pathMatch: to.path.slice(1).split('/') }, query: to.query, hash: to.hash, replace: true }
      }
    } else if (to.name === 'orgs') {
      orgs.setCurrent(null)
    }
  })
}
