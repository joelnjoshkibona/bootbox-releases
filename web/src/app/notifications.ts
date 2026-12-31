import { api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'
import { reactive } from 'vue'

/** One of the signed-in user's notifications (GET /my-notifications). url is inside the organization ("" = home). */
export interface NotificationRow {
  uuid: string
  title: string
  body: string | null
  url: string | null
  /** the icon its sender named (data.icon), else none: the bell's own */
  icon?: string | null
  read_at: string | null
  created_at: string | null
}
export interface MySettings { email: boolean; sms: boolean; push: boolean; has_phone?: boolean; has_push?: boolean }

interface Mine { data?: NotificationRow[]; unread?: number }

/** The user's own notifications and channel settings (Core › Messages › Notifications): the shell's bell reads them, so they are the platform's, not the module's. */
export const notificationsApi = {
  mine: async (limit = 50, signal?: AbortSignal) => {
    const r = (await api(`/my-notifications?limit=${limit}`, { signal })) as Mine
    return { items: Array.isArray(r?.data) ? r.data : [], unread: typeof r?.unread === 'number' ? r.unread : 0 }
  },
  read: async (uuid: string) => api(`/notifications/${uuid}/mark-read`, { method: 'PUT', quiet: true }),
  readAll: async () => api('/my-notifications/mark-all-read', { method: 'PUT' }),
  settings: async (signal?: AbortSignal) => payload<MySettings>(await api('/my-notification-settings', { signal })),
  saveSettings: async (body: { email: boolean; sms: boolean; push: boolean }) => payload<MySettings>(await api('/my-notification-settings', { method: 'PUT', body })),
}

/** The organization path a notification opens, or null when it opens nothing. */
export const rowHref = (slug: string, row: Pick<NotificationRow, 'url'>): string | null => {
  if (row.url == null) return null
  const p = row.url.replace(/^\/+/, '')
  return p ? `/${slug}/${p}` : `/${slug}`
}

type Prefs = { email: boolean; sms: boolean; push: boolean }

/**
 * The signed-in user's channel switches, loaded from GET /my-notification-settings; every change is saved (PUT) at
 * once and put back, with `onFail`, when the save fails. Shared by the account menu's sheet and the Notifications
 * My settings tab.
 */
export function myChannelSettings(user: { email?: string | null; phone?: string | null; has_push_device?: boolean } | null | undefined, onFail: () => void) {
  const state = reactive({
    email: user?.email ?? null,
    phone: user?.phone ?? null,
    hasPush: !!user?.has_push_device,
    prefs: null as Prefs | null,
    onChange: async (channel: 'email' | 'sms' | 'push' | 'in_app', on: boolean) => {
      if (channel === 'in_app') return
      const before = state.prefs ?? { email: true, sms: true, push: true }
      const next = { ...before, [channel]: on }
      state.prefs = next
      try {
        const saved = await notificationsApi.saveSettings(next)
        if (saved && typeof saved.email === 'boolean') state.prefs = { email: saved.email, sms: saved.sms, push: saved.push }
      } catch {
        state.prefs = { ...before }
        onFail()
      }
    },
    load: async (signal?: AbortSignal) => {
      const r = await notificationsApi.settings(signal).catch(() => null)
      if (!r || typeof r.email !== 'boolean') return
      state.prefs = { email: r.email, sms: r.sms, push: r.push }
      if (r.has_push !== undefined) state.hasPush = r.has_push
      if (r.has_phone === false) state.phone = null
    },
  })
  return state
}
