import { useRoute, useRouter } from 'vue-router'
import { safeRedirect } from '@/app/router/guards'
import { afterSignIn } from '@/app/modules'
import { useAuthStore } from '@/app/stores/auth'

/**
 * Where a finished sign-in goes: back to the page they were heading for (?redirect=), else the
 * page a module sends them to (ModuleDefinition.afterSignIn), else the organization they chose to open every time,
 * else the picker.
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
    const redirect = safeRedirect(route.query.redirect)
    return router.replace(redirect ?? afterSignIn({ user: useAuthStore().user, openOrg }) ?? (openOrg ? `/${openOrg}` : '/orgs'))
  }

  return { carry, finish }
}
