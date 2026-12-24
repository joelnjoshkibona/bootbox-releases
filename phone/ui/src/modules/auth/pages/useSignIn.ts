import { useRoute, useRouter } from 'vue-router'
import { safeRedirect } from '@/app/router/guards'
import { checkAppVersionSoon } from '@/app/lib/appUpdate'
import { hasModule } from '@/app/modules'

/**
 * Where a finished sign-in goes: back to the page they were heading for (?redirect=), else straight into the
 * organization they chose to open every time, else the picker.
 */
export function useSignIn() {
  const route = useRoute()
  const router = useRouter()

  /** Keeps ?redirect= across the sign-in steps. */
  const carry = () => {
    const redirect = safeRedirect(route.query.redirect)
    return redirect ? { redirect } : {}
  }

  function finish(openOrg: string | null) {
    // a sign-in asks about updates again, so the offer opens as the organization does
    if (hasModule('PhoneReleases')) void checkAppVersionSoon(0)
    const redirect = safeRedirect(route.query.redirect)
    return router.replace(redirect ?? (openOrg ? `/${openOrg}` : '/orgs'))
  }

  return { carry, finish }
}
