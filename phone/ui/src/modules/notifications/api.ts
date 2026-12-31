import { api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'

/** One of the signed-in user's notifications (GET /my-notifications). url is inside the organization ("" = home). */
export interface NotificationRow {
  uuid: string
  title: string
  body: string | null
  url: string | null
  read_at: string | null
  created_at: string | null
}
export interface MySettings { email: boolean; sms: boolean; push: boolean; has_phone?: boolean; has_push?: boolean }

interface Mine { data?: NotificationRow[]; unread?: number }

/** The user's own notifications and channel settings (Core › Messages › Notifications). */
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
