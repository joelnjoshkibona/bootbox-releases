import { useAuthStore } from '@/app/stores/auth'
import { computed } from 'vue'

/** The signed-in user as the shell shows them: initials, name, email, and whether they are the owner (what the drawer hides from a viewer is decided by permission, not by role). */
export function useMe() {
  const auth = useAuthStore()
  const initials = computed(() => {
    const parts = (auth.user?.name ?? '').trim().split(/\s+/).filter(Boolean)
    return ((parts[0]?.[0] ?? '') + (parts.length > 1 ? (parts[parts.length - 1]?.[0] ?? '') : '')).toUpperCase() || '?'
  })
  return { auth, initials, name: computed(() => auth.user?.name ?? ''), email: computed(() => auth.user?.email ?? ''), can: (p: string) => auth.can(p) }
}
