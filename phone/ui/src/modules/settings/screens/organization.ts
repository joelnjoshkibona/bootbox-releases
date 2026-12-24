import { api } from '@/app/lib/api'
import type { Tone, WorkflowStatus } from '@/app/lib/workflowStatuses'

/*
 * The organization's notification rules and statuses on the phone, on the kit's API (the website's Notifications › Rules
 * and Settings › Statuses): what each rule is, who else follows it and how it goes out, switched on or off for this
 * organization only; each workflow's statuses renamed, translated and recolored, their codes never changed.
 */

/** A notification rule (GET /notifications/rules). */
export interface Rule {
  key: string
  label: string
  description: string | null
  module: string | null
  /** The channels its message goes out on, besides in the app: the platform's, the same in every organization. */
  channels: string[]
  /** The roles and users of this organization who follow it, on top of whom it always tells. */
  followers: { type: 'user' | 'role'; name: string }[]
  /** Sign-in and account messages: never switched off, or no one could sign in. */
  always_on: boolean
  on: boolean
}

/** The channels besides the app, in the order the phone shows them, with their icons. */
export const CHANNELS = [
  ['email', 'Mail'],
  ['sms', 'MessageSquare'],
  ['push', 'Smartphone'],
] as const

const isInApp = (c: string) => c === 'inapp' || c === 'in_app' || c === 'database'
/** Whether a rule goes out on a channel (email, sms, push). */
export const sendsBy = (r: Pick<Rule, 'channels'>, channel: string): boolean => r.channels.some((c) => c === channel)

/** How a rule goes out, in words: in the app always, then its other channels (a product's own by its key). */
export function channelWords(r: Pick<Rule, 'channels'>, t: (key: string) => string): string {
  const known: string[] = CHANNELS.map(([c]) => c)
  const others = [...new Set(r.channels.filter((c) => !isInApp(c) && !known.includes(c)))]
  return [t('notifications.channels.in_app'), ...CHANNELS.filter(([c]) => sendsBy(r, c)).map(([c]) => t(`notifications.channels.${c}`)), ...others].join(', ')
}

/** How many of the rules that may be switched are on, of how many. */
export function rulesOn(rules: readonly Rule[]): { on: number; of: number } {
  const free = rules.filter((r) => !r.always_on)
  return { on: free.filter((r) => r.on).length, of: free.length }
}

const rowsOf = <T>(r: unknown): T[] => {
  const d = (r as { data?: unknown })?.data
  if (Array.isArray(d)) return d as T[]
  const inner = (d as { data?: unknown })?.data
  return Array.isArray(inner) ? (inner as T[]) : []
}

export const rulesApi = {
  list: async (): Promise<Rule[]> => rowsOf<Rule>(await api('/notifications/rules')),
  set: async (key: string, on: boolean): Promise<void> => void (await api(`/notifications/rules/${encodeURIComponent(key)}`, { method: 'PUT', body: { on } })),
}

/* statuses */
export interface Workflow {
  key: string
  name: string
  names: Record<string, string>
}

/** The colors a status may have, in the website's order. */
export const TONE_NAMES: Tone[] = ['muted', 'info', 'wait', 'warn', 'live', 'ok', 'bad', 'off']

/** The status sheet as it is filled in: the English name, the other languages' by code, the color. */
export interface StatusForm {
  label: string
  labels: Record<string, string>
  tone: Tone
}

export const statusForm = (s: WorkflowStatus, languages: readonly string[]): StatusForm => ({
  label: s.label,
  labels: Object.fromEntries(languages.map((code) => [code, s.labels?.[code] ?? (code === 'sw' ? (s.label_sw ?? '') : '')])),
  tone: s.tone,
})

/**
 * What a status's save sends: only what changed (a language left empty goes back to the English). Null when nothing
 * changed; an empty name is never sent, a status always has one.
 */
export function statusPatch(s: WorkflowStatus, f: StatusForm, languages: readonly string[]): Partial<Pick<WorkflowStatus, 'label' | 'tone'>> & { labels?: Record<string, string> } | null {
  const before = statusForm(s, languages)
  const out: Partial<Pick<WorkflowStatus, 'label' | 'tone'>> & { labels?: Record<string, string> } = {}
  const label = f.label.trim()
  if (label && label !== before.label) out.label = label
  const labels = Object.fromEntries(languages.filter((code) => (f.labels[code] ?? '').trim() !== (before.labels[code] ?? '').trim()).map((code) => [code, (f.labels[code] ?? '').trim()]))
  if (Object.keys(labels).length) out.labels = labels
  if (f.tone !== before.tone) out.tone = f.tone
  return Object.keys(out).length ? out : null
}

export const statusesApi = {
  workflows: async (): Promise<Workflow[]> => rowsOf<Workflow>(await api('/workflow-statuses/workflows')),
  rows: async (workflow: string): Promise<WorkflowStatus[]> => rowsOf<WorkflowStatus>(await api('/workflow-statuses', { query: { workflow } })),
  save: async (workflow: string, id: number, body: Record<string, unknown>): Promise<WorkflowStatus[]> => rowsOf<WorkflowStatus>(await api(`/workflow-statuses/${workflow}/${id}`, { method: 'PATCH', body })),
  reset: async (workflow: string): Promise<WorkflowStatus[]> => rowsOf<WorkflowStatus>(await api(`/workflow-statuses/${workflow}/reset`, { method: 'POST' })),
}
