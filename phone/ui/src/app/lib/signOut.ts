import type { Router } from 'vue-router'
import { useAuthStore } from '@/app/stores/auth'
import { useNotificationsStore } from '@/app/stores/notifications'
import { useOrgStore } from '@/app/stores/org'
import { resetLock } from '@/app/lock/lock'
import { unregisterPush } from '@/app/lib/push'
import { forgetPhoneCopy } from '@/app/sync/sync'
import { forgetAllDrafts } from '@/app/draft/useDraft'
import { modules } from '@/app/modules'

/**
 * Signing out of this phone: the copy of the data, the PIN, the push registration and the session all go, and the
 * sign-in screen opens. Used by Profile, and by the lock screen (its Sign out, and the fifth wrong PIN).
 */
export async function signOutOfThisPhone(router: Router): Promise<void> {
  await forgetPhoneCopy()
  await resetLock()
  await forgetAllDrafts() // what the last user left half typed is theirs, not the next user's
  for (const m of modules) await m.onSignOut?.().catch(() => undefined) // what a module keeps on the phone of its own
  await unregisterPush() // this phone stops getting this user's notifications
  await useAuthStore().logout()
  useOrgStore().clear()
  useNotificationsStore().clear()
  await router.replace('/login')
}
