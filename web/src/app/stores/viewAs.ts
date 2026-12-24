import { defineStore } from 'pinia'
import { ref } from 'vue'
import type { ViewAs, ViewAsPreview, ViewAsStart } from '@/components/app/view-as'
import { api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'
import { useAuthStore, type ViewAsCurrent } from '@/app/stores/auth'
import { useMenusStore } from '@/app/stores/menus'
import { useNotificationsStore } from '@/app/stores/notifications'

export type { ViewAsPreview, ViewAsStart }

/** The banner's shape for the profile's view_as object. */
export function toBanner(v: ViewAsCurrent | null | undefined): ViewAs | null {
  if (!v) return null
  return {
    kind: v.mode,
    name: v.name,
    email: v.email ?? undefined,
    role: v.role ?? '',
    roleName: v.role_label ?? undefined,
    rolesHere: v.custom_roles.length ? v.custom_roles.join(', ') : undefined,
    location: v.location?.name,
  }
}

/**
 * View as: a read-only session on the admin's own token. Starting or ending it changes the
 * effective permissions and the menus, so both are reloaded; the caller then navigates (curtain included).
 * While it is open every write the page makes is answered 403 by the server.
 */
export const useViewAsStore = defineStore('viewAs', () => {
  const auth = useAuthStore()
  const menus = useMenusStore()
  const busy = ref(false)
  /** Where the admin was when the session started, so Exit returns there (prototype exitViewAs). */
  const back = ref<string | null>(null)

  async function reload(): Promise<void> {
    await Promise.all([auth.loadProfile(), menus.load(), useNotificationsStore().load().catch(() => undefined)])
  }

  async function start(input: ViewAsStart, from?: string): Promise<ViewAsCurrent> {
    busy.value = true
    try {
      const current = payload<ViewAsCurrent>(await api('/view-as/start', { method: 'POST', body: input }))
      back.value = from ?? back.value
      await reload()
      return current
    } finally {
      busy.value = false
    }
  }

  /** Ends the session and returns the path the admin was on when it started (null when unknown). */
  async function exit(): Promise<string | null> {
    busy.value = true
    try {
      await api('/view-as/exit', { method: 'POST' })
      await reload()
      const to = back.value
      back.value = null
      return to
    } finally {
      busy.value = false
    }
  }

  async function preview(params: { main_role: string; role_uuid?: string; location_uuid?: string }, signal?: AbortSignal): Promise<ViewAsPreview> {
    return payload<ViewAsPreview>(await api('/view-as/preview', { query: params, signal }))
  }

  return { busy, back, start, exit, preview, reload }
})
