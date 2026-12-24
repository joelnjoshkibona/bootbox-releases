import { api } from '@/app/lib/api'

/** A notification rule (GET /notifications/rules): one of the platform's notifications and how it goes out here. */
export interface Rule {
  key: string
  label: string
  description: string | null
  module: string | null
  channels: string[]
  followers: { type: 'user' | 'role'; name: string }[]
  always_on: boolean
  on: boolean
}

/** One announcement (a row of GET /announcements/list). */
export interface Announcement {
  uuid: string
  title: string
  subject: string
  recipients: { type: 'user' | 'role'; id: number }[]
  channels: string[] | null
  status: 'draft' | 'scheduled' | 'running' | 'sent' | string
  scheduled_at: string | null
  sent_at: string | null
  created_at: string | null
  creator?: { name?: string | null } | null
}

/** A role an announcement may go to (a row of GET /roles/list). */
export interface RoleOption {
  id: number
  name: string
  role_type?: string | null
}

const ALL = { params: { paginate: false } }
const rowsOf = <T>(r: unknown): T[] => {
  const d = (r as { data?: unknown })?.data
  if (Array.isArray(d)) return d as T[]
  const inner = (d as { data?: unknown })?.data
  return Array.isArray(inner) ? (inner as T[]) : []
}

export const rulesApi = {
  list: async (signal?: AbortSignal) => rowsOf<Rule>(await api('/notifications/rules', { signal })),
  set: async (key: string, on: boolean) => api(`/notifications/rules/${encodeURIComponent(key)}`, { method: 'PUT', body: { on } }),
}

export const announcementsApi = {
  list: async (signal?: AbortSignal) => rowsOf<Announcement>(await api('/announcements/list', { query: { params: { paginate: false, sort: 'created_at', order: 'desc' } }, signal })),
  roles: async (signal?: AbortSignal) => rowsOf<RoleOption>(await api('/roles/list', { query: ALL, signal })),
  /** Creates the announcement, then sends it now or schedules it. */
  send: async (a: { title: string; message: string; roles: number[]; channels: string[]; at: string | null }) => {
    const html = a.message
      .split(/\n{2,}/)
      .map((p) => `<p>${escapeHtml(p).replace(/\n/g, '<br>')}</p>`)
      .join('')
    const created = (await api('/announcements/create', {
      method: 'POST',
      body: { title: a.title, subject: a.title, body_text: a.message, body_html: html, recipients: a.roles.map((id) => ({ type: 'role', id })), channels: ['inapp', ...a.channels] },
    })) as { data?: { uuid?: string } }
    const uuid = created?.data?.uuid
    if (!uuid) throw new Error('The announcement was not created')
    if (a.at) await api(`/announcements/${uuid}/schedule`, { method: 'POST', body: { scheduled_at: a.at } })
    else await api(`/announcements/${uuid}/send`, { method: 'POST' })
  },
  /** Sends one that is written already: a draft, as an approved one is. */
  sendDraft: async (uuid: string) => void (await api(`/announcements/${uuid}/send`, { method: 'POST' })),
}

function escapeHtml(s: string): string {
  return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;')
}
