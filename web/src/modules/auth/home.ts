import type { RouteLocationRaw } from 'vue-router'
import { useAuthStore } from '@/app/stores/auth'
import { useOrgStore } from '@/app/stores/org'

/** Where "/" sends someone: sign in, their start organization, or the chooser. */
export async function homeTarget(): Promise<RouteLocationRaw> {
  if (!useAuthStore().signedIn) return { name: 'login' }
  const slug = await useOrgStore().startSlug().catch(() => null)
  return slug ? `/${slug}` : { name: 'orgs' }
}
