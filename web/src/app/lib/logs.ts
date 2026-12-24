/*
 * Logs (platform): what the Logs list tabs, the three details pages and the request timeline share.
 * The data is server-wide (all organizations) and only the developer account holds Logs.*.
 */
import { intl } from '@/app/i18n'
import { registerStatusMap } from '@/components/app/status-pill'
import { backend } from '@/app/backend'
import { defaultListFetcher, type ListResponse } from '@/app/composables/useListQuery'
import { api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'
import type { LocationQuery, RouteLocationRaw } from 'vue-router'

export type LogsTab = 'errors' | 'requests' | 'activity' | 'live' | 'archives'
export const LOGS_TABS: LogsTab[] = ['errors', 'requests', 'activity', 'live', 'archives']

export interface UserRef {
  id?: number
  uuid: string
  name: string
  email?: string | null
}
export interface ErrorLogRow {
  id: number
  uuid: string
  request_id: string | null
  module: string | null
  action: string | null
  message: string
  created_at: string
}
export interface ErrorContext {
  exception_class?: string
  file?: string
  line?: number
  url?: string
  method?: string
  ip?: string
  user_agent?: string
  user_id?: number | null
  environment?: string
  previous_exceptions?: unknown[]
  headers?: unknown
  query?: unknown
  body?: unknown
  /** An error the phone app reported: the app, the phone and the last lines of its log. */
  phone_app?: { version: string; build: string | null; android: string | null; phone: string | null; page: string | null; times: number; happened_at: string; log: string[] }
}
export interface ErrorLog extends ErrorLogRow {
  stack_trace: string | null
  context: ErrorContext
  request_log_uuid: string | null
}
export interface QueuedJob {
  uuid: string
  job_type_key: string | null
  job_type_label: string | null
  status: string
  duration_ms: number | null
}
export interface RequestLogRow {
  id: number
  uuid: string
  request_id: string | null
  method: string
  url: string
  route_name: string | null
  response_status: number | null
  duration: number | null
  ip_address: string | null
  user_id: number | null
  created_at: string
  user: UserRef | null
}
export interface RequestLog extends RequestLogRow {
  user_agent: string | null
  headers: unknown
  payload: unknown
  response_body: unknown
  exception_message?: string | null
  exception_trace?: string | null
  queued_jobs: QueuedJob[]
}
export interface ActivityChange {
  field: string
  old: unknown
  new: unknown
}
export interface ActivityLogRow {
  id: number
  uuid: string
  request_id: string | null
  module: string | null
  action: string | null
  type: string | null
  message: string | null
  user_id: number | null
  organization_id: number | null
  created_at: string
  user: UserRef | null
  organization: { uuid: string; name: string } | null
  summary: string
}
export interface ActivityLog extends ActivityLogRow {
  old_data: unknown
  new_data: unknown
  changes: ActivityChange[]
}

/** One archive file: the entries of one log in one month, moved out of the database 90 days after the month. */
export interface LogArchiveRow {
  id: number
  uuid: string
  log: 'requests' | 'sign_ins' | 'errors' | 'app' | 'jobs' | 'scheduled'
  /** YYYY-MM */
  month: string
  rows: number
  bytes: number
  /** Set while the month is loaded back into the database. */
  restored_at: string | null
}

export type TimelineType = 'request_in' | 'activity' | 'error' | 'queue' | 'response_out'
export interface TimelineEntry {
  type: TimelineType
  uuid: string
  event_sequence: number | null
  created_at: string
  data: Record<string, unknown>
}
export interface Timeline {
  summary: {
    request_id: string
    total_events: number
    activity_count: number
    error_count: number
    request_count: number
    queue_count: number
    request: { method: string; url: string; response_status: number | null; duration: number | null } | null
  }
  timeline: TimelineEntry[]
}

interface Opts {
  signal?: AbortSignal
}
/** The log lists (each its own endpoint in the kit's API). */
export type LogKind = 'errors' | 'requests' | 'activity' | 'archives'

/**
 * where the Logs pages get their data. The kit's own API is the default; a backend adapter may replace any part
 * (`modules.Logs`), returning the kit's shapes: `uuid` is the record's key in the backend's own terms (an integer id
 * is fine), never shown to users.
 */
export interface LogsClient {
  list(kind: LogKind, query: Record<string, unknown>, signal: AbortSignal): Promise<ListResponse<unknown>>
  error(key: string, o?: Opts): Promise<ErrorLog>
  request(key: string, o?: Opts): Promise<RequestLog>
  activity(key: string, o?: Opts): Promise<ActivityLog>
  timeline(requestId: string, o?: Opts): Promise<Timeline>
  /** The server-sent log tail; null leaves the Live tab out. */
  streamPath: string | null
  /** Where an archive file is downloaded; null leaves the Archives tab out. */
  archivePath: ((key: string) => string) | null
}

export const kitLogsClient: LogsClient = {
  list: (kind, query, signal) => defaultListFetcher(`/logs/${kind}/list`, query, signal),
  error: async (key, o = {}) => payload<ErrorLog>(await api(`/logs/errors/${key}/view`, { signal: o.signal })),
  request: async (key, o = {}) => payload<RequestLog>(await api(`/logs/requests/${key}/view`, { signal: o.signal })),
  activity: async (key, o = {}) => payload<ActivityLog>(await api(`/logs/activity/${key}/view`, { signal: o.signal })),
  timeline: async (requestId, o = {}) => payload<Timeline>(await api(`/logs/timeline/${encodeURIComponent(requestId)}`, { signal: o.signal })),
  streamPath: '/logs/stream',
  archivePath: (key) => `/logs/archives/${key}/download`,
}

/** The Logs client for the backend in use. */
export function logsClient(): LogsClient {
  return { ...kitLogsClient, ...backend().modules?.Logs }
}

export const getErrorLog = (key: string, o: Opts = {}) => logsClient().error(key, o)
export const getRequestLog = (key: string, o: Opts = {}) => logsClient().request(key, o)
export const getActivityLog = (key: string, o: Opts = {}) => logsClient().activity(key, o)
export const getTimeline = (requestId: string, o: Opts = {}) => logsClient().timeline(requestId, o)

/** The Live tab exists only when the backend streams its log, Archives only when it archives them. */
export function logsTabs(): LogsTab[] {
  const { streamPath, archivePath } = logsClient()
  return LOGS_TABS.filter((t) => (t === 'live' ? !!streamPath : t === 'archives' ? !!archivePath : true))
}

// ── status pills ────────────────────────────────────────────────────────────────────────────────────────────────────
export type StatusClass = '2xx' | '3xx' | '4xx' | '5xx' | 'other'

/** 2xx success, 3xx muted, 4xx warning, 5xx destructive; a missing or odd code is "other" (muted). */
registerStatusMap('httpStatus', {
  '2xx': { label: '2xx', cls: 'bg-c1/15 text-foreground', dot: 'bg-c1' },
  '3xx': { label: '3xx', cls: 'bg-muted text-muted-foreground', dot: 'bg-muted-foreground/50' },
  '4xx': { label: '4xx', cls: 'bg-warning/10 text-warning', dot: 'bg-warning' },
  '5xx': { label: '5xx', cls: 'bg-destructive/10 text-destructive', dot: 'bg-destructive' },
  other: { label: 'other', cls: 'bg-muted text-muted-foreground', dot: 'bg-muted-foreground/50' },
})

/** Queue run statuses as the request details list them (the Queue pages keep their own map). */
registerStatusMap('logJobStatus', {
  PENDING: { label: 'logs.job.PENDING', cls: 'bg-muted text-muted-foreground', dot: 'bg-muted-foreground/50' },
  RUNNING: { label: 'logs.job.RUNNING', cls: 'bg-primary/10 text-foreground', dot: 'bg-primary animate-pulse' },
  COMPLETED: { label: 'logs.job.COMPLETED', cls: 'bg-c1/15 text-foreground', dot: 'bg-c1' },
  FAILED: { label: 'logs.job.FAILED', cls: 'bg-destructive/10 text-destructive', dot: 'bg-destructive' },
})

export function statusClass(code: number | null | undefined): StatusClass {
  if (typeof code !== 'number' || !Number.isFinite(code)) return 'other'
  const hundreds = Math.floor(code / 100)
  return hundreds >= 2 && hundreds <= 5 ? (`${hundreds}xx` as StatusClass) : 'other'
}

// ── words and numbers ───────────────────────────────────────────────────────────────────────────────────────────────
/** "123 ms", "1.24 s", "12.3 s", "2 m 5 s"; an en dash when unknown. */
export function formatDuration(ms: number | null | undefined): string {
  if (typeof ms !== 'number' || !Number.isFinite(ms) || ms < 0) return '–'
  if (ms < 1000) return `${Math.round(ms)} ms`
  if (ms < 10_000) return `${(ms / 1000).toFixed(2)} s`
  if (ms < 60_000) return `${(ms / 1000).toFixed(1)} s`
  const s = Math.round(ms / 1000)
  return `${Math.floor(s / 60)} m ${s % 60} s`
}

/** The first 8 characters of a request id (the full id is copyable on the details). */
export const shortId = (id: string | null | undefined): string => (id ? id.slice(0, 8) : '–')

/** "RolesModel" becomes "Roles"; module names from the API are class names. */
export const moduleName = (m: string | null | undefined): string => (m ? m.replace(/Model$/, '') : '–')

/** "Module · action" for a row. */
export const moduleAction = (module: string | null | undefined, action: string | null | undefined): string => [module ? moduleName(module) : '', action ?? ''].filter(Boolean).join(' · ') || '–'

/** "August 2026" for 2026-08. */
export function monthName(month: string, locale = 'en'): string {
  const [y, m] = month.split('-').map(Number)
  return new Date(y, m - 1, 1).toLocaleDateString(intl(locale), { month: 'long', year: 'numeric' })
}

/** Absolute time in the viewer's time zone (the title of every relative time). */
export function absoluteTime(iso: string | null | undefined, locale = 'en'): string {
  if (!iso) return '–'
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return '–'
  return d.toLocaleString(intl(locale), { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit' })
}

/** "+0 ms", "+120 ms", "+1.20 s": how long after the first event of a timeline an event happened (never negative). */
export function offsetLabel(ms: number): string {
  return `+${formatDuration(Math.max(0, ms))}`
}

/** Each entry's offset from the first event's time, in ms. Entries with an unreadable time get 0. */
export function timelineOffsets(entries: readonly Pick<TimelineEntry, 'created_at'>[]): number[] {
  const times = entries.map((e) => Date.parse(e.created_at))
  const first = times.find((t) => Number.isFinite(t))
  return times.map((t) => (first !== undefined && Number.isFinite(t) ? Math.max(0, t - first) : 0))
}

export const TIMELINE_ICON: Record<TimelineType, string> = {
  request_in: 'ArrowDownToLine',
  activity: 'Activity',
  error: 'AlertTriangle',
  queue: 'ListOrdered',
  response_out: 'ArrowUpFromLine',
}

export const TIMELINE_TONE: Record<TimelineType, string> = {
  request_in: 'bg-primary/10 text-primary',
  activity: 'bg-muted text-muted-foreground',
  error: 'bg-destructive/10 text-destructive',
  queue: 'bg-c1/15 text-foreground',
  response_out: 'bg-primary/10 text-primary',
}

/** Where an entry's own page is: errors and activity open their log, queue entries the run; the request bookends have none. */
export function timelineTarget(entry: Pick<TimelineEntry, 'type' | 'uuid'>, slug: string): string | null {
  if (!entry.uuid) return null
  if (entry.type === 'error') return `/${slug}/logs/errors/${entry.uuid}`
  if (entry.type === 'activity') return `/${slug}/logs/activity/${entry.uuid}`
  if (entry.type === 'queue') return `/${slug}/queue/${entry.uuid}`
  return null
}

/** Where "Logs" in a details breadcrumb goes: the page we came from (?back=, an in-app path) or the list tab. */
export function logsBack(query: LocationQuery, slug: string, tab: LogsTab): RouteLocationRaw {
  const b = query.back
  if (typeof b === 'string' && b.startsWith('/') && !b.startsWith('//')) return b
  return { path: `/${slug}/logs`, query: tab === 'errors' ? {} : { tab } }
}

/** The first line of a (possibly multi-line) message. */
export const firstLine = (s: string | null | undefined): string => (s ?? '').split('\n', 1)[0]
