/*
 * Queue: the platform queue's runs as GET /queue-manager/runs and friends answer them, the status words,
 * and the small pure helpers the Queue page and the run page share.
 */
import { intl } from '@/app/i18n'
import type { ActiveFilter } from '@/components/app/list-toolbar/types'
import { registerStatusMap } from '@/components/app/status-pill'
import { backend } from '@/app/backend'
import type { ListResponse } from '@/app/composables/useListQuery'
import { api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'

export type QueueStatus = 'PENDING' | 'RUNNING' | 'COMPLETED' | 'FAILED'

/** One row of the runs list. */
export interface QueueRun {
  uuid: string
  /** The job's own record's page (a report run: reports/runs/<uuid>), which Queue opens instead of the job's details. */
  page?: string | null
  job_type_key: string | null
  job_type_label: string | null
  queue: string | null
  channel: string | null
  status: QueueStatus
  attempts: number
  duration_ms: number | null
  queued_at: string | null
  started_at: string | null
  completed_at: string | null
  failed_at: string | null
  error_message: string | null
  request_id: string | null
  can_retry: boolean
  retried_by_uuid: string | null
}

/** GET /queue-manager/runs/{uuid}/view: the row plus what only the details need. */
export interface QueueRunDetails extends QueueRun {
  error_trace: string | null
  payload: Record<string, unknown> | null
  result: unknown
  priority: number | null
  reference_type: string | null
  reference_id: string | number | null
  dispatched_by: { uuid: string; name: string } | null
}

export type StatusCounts = Record<QueueStatus, number>
export interface QueueStats {
  status_counts: StatusCounts
  status_counts_24h: StatusCounts
  avg_duration_ms: number | null
  total_types?: number
  total_runs: number
}

registerStatusMap('queueRun', {
  PENDING: { label: 'queue.status.PENDING', cls: 'bg-muted text-muted-foreground', dot: 'bg-muted-foreground/60' },
  RUNNING: { label: 'queue.status.RUNNING', cls: 'bg-primary/10 text-foreground', dot: 'bg-primary animate-pulse' },
  COMPLETED: { label: 'queue.status.COMPLETED', cls: 'bg-c1/15 text-foreground', dot: 'bg-c1' },
  FAILED: { label: 'queue.status.FAILED', cls: 'bg-destructive/10 text-destructive', dot: 'bg-destructive' },
})

export const STATUS_ICON: Record<QueueStatus, string> = { PENDING: 'Clock', RUNNING: 'LoaderCircle', COMPLETED: 'CircleCheck', FAILED: 'CircleX' }

/** PENDING and RUNNING rows are still moving, so the list keeps checking while any is visible. */
export const isActive = (status: QueueStatus) => status === 'PENDING' || status === 'RUNNING'
export const anyActive = (rows: readonly { status: QueueStatus }[]) => rows.some((r) => isActive(r.status))

/** "420 ms", "1.4 s", "12 s", "3m 05s", "1h 02m"; "–" when there is none. */
export function formatDuration(ms: number | null | undefined): string {
  if (ms == null || !Number.isFinite(ms) || ms < 0) return '–'
  if (ms < 1000) return `${Math.round(ms)} ms`
  const s = ms / 1000
  if (s < 60) return `${s < 10 ? String(Math.round(s * 10) / 10) : String(Math.round(s))} s`
  const total = Math.round(s)
  const h = Math.floor(total / 3600)
  const m = Math.floor((total % 3600) / 60)
  const sec = total % 60
  return h ? `${h}h ${String(m).padStart(2, '0')}m` : `${m}m ${String(sec).padStart(2, '0')}s`
}

/** The quick tab (All, Pending, ...) a `status` filter stands for; '' when the filter is something else (several statuses, not-in...). */
export function quickFromFilter(f: ActiveFilter | undefined): string {
  if (!f) return 'all'
  if (f.operator === 'in' && Array.isArray(f.value) && f.value.length === 1) return String(f.value[0])
  if (f.operator === 'eq' && !Array.isArray(f.value) && f.value !== '') return String(f.value)
  return ''
}
/** The `status` filter a quick tab sets (null clears it for All). */
export const filterFromQuick = (v: string): ActiveFilter | null => (v === 'all' ? null : { operator: 'in', value: [v] })

/** Where "see this request" goes: the Logs page's Requests tab, searched for the request id (the list's own `search` param). */
export const requestLogsQuery = (requestId: string): Record<string, string> => ({ tab: 'requests', search: requestId })

/** "12 Oct 2026, 14:03:09" in the viewer's time zone. */
export function formatStamp(iso: string | null | undefined, locale: string): string {
  if (!iso) return '–'
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return '–'
  return d.toLocaleString(intl(locale), { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit' })
}

/**
 * where the Queue pages get their data. The kit's own API is the default; a backend adapter may replace any part
 * (`modules.Queue`) and answer in these shapes (`uuid` is the run's key in the backend's own terms).
 */
export interface QueueClient {
  runs(query: Record<string, unknown>, signal: AbortSignal): Promise<ListResponse<QueueRun>>
  stats(signal?: AbortSignal): Promise<QueueStats>
  run(key: string, signal?: AbortSignal): Promise<QueueRunDetails>
  /** The new run. Throws ApiError (409 carries data.retried_by_uuid, 422 the reason). */
  retry(key: string): Promise<{ uuid: string; status: QueueStatus; retry_of?: string }>
}

export const kitQueueClient: QueueClient = {
  runs: async (query, signal) => payload<ListResponse<QueueRun>>(await api('/queue-manager/runs', { query, signal })),
  stats: async (signal) => payload<QueueStats>(await api('/queue-manager/stats', { signal })),
  run: async (key, signal) => payload<QueueRunDetails>(await api(`/queue-manager/runs/${key}/view`, { signal })),
  retry: async (key) => payload(await api(`/queue-manager/runs/${key}/retry`, { method: 'POST' })),
}

/** The Queue client for the backend in use. */
export function queueClient(): QueueClient {
  return { ...kitQueueClient, ...backend().modules?.Queue }
}

export const getQueueStats = (signal?: AbortSignal) => queueClient().stats(signal)
export const getQueueRun = (key: string, signal?: AbortSignal) => queueClient().run(key, signal)
export const retryQueueRun = (key: string) => queueClient().retry(key)
