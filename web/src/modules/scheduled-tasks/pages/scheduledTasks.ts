/*
 * Scheduled Tasks (not in the prototype): the shapes of /scheduled-tasks/* and what the page and the
 * details page share (status map, relative times that can point forward, durations, the stale-scheduler wording).
 */
import { intl } from '@/app/i18n'
import { registerStatusMap } from '@/components/app/status-pill'
import { whenParts } from '@/app/lib/relativeTime'

export type RunStatus = 'running' | 'completed' | 'failed'
export type TaskType = 'command' | 'announcement'

/** A row of GET /scheduled-tasks/runs. */
export interface ScheduledRun {
  id: number
  task_key: string
  task_type: TaskType
  name: string
  cron_expression: string | null
  schedule: string | null
  status: RunStatus
  started_at: string | null
  completed_at: string | null
  duration_ms: number | null
  error_message: string | null
  has_output: boolean
}

/** GET /scheduled-tasks/runs/{id}/view: the row plus the full texts. */
export interface ScheduledRunDetail extends ScheduledRun {
  output: string | null
  reference_id: string | number | null
  created_at: string | null
}

export interface UpcomingTask {
  task_key: string
  task_type: TaskType
  label: string
  description: string | null
  cron_expression: string | null
  next_run_at: string | null
  last_run: { status: RunStatus; started_at: string | null; duration_ms: number | null } | null
  is_recurring?: boolean
  organization?: string | null
  created_by?: string | null
}

export interface SchedulerHealth {
  last_run_at: string | null
  minutes_since: number | null
  stale: boolean
  threshold_seconds: number
  checked_at: string
  /** Null when the server doesn't tell. */
  php_cache: { full: boolean; memory_mb: number; files: number; max_files: number; settings: string } | null
}

registerStatusMap('scheduledRun', {
  running: { label: 'scheduledTasks.status.running', cls: 'bg-primary/10 text-foreground', dot: 'bg-primary animate-pulse' },
  completed: { label: 'scheduledTasks.status.completed', cls: 'bg-c1/15 text-foreground', dot: 'bg-c1' },
  failed: { label: 'scheduledTasks.status.failed', cls: 'bg-destructive/10 text-destructive', dot: 'bg-destructive' },
})

type Translate = (key: string, named?: Record<string, unknown>, plural?: number) => string

/**
 * "5 min ago", "Yesterday" for the past and "in 5 min", "in 3 h", "in 2 days" for the future. Keys are scheduledTasks.when.*.
 * Under a minute ahead is "In a moment"; an overdue next run reads like any past time.
 */
export function relativeWhen(t: Translate, iso: string | null | undefined, now: number = Date.now()): string {
  if (!iso) return '–'
  const at = Date.parse(iso)
  if (!Number.isFinite(at)) return '–'
  if (at > now) {
    const minutes = Math.floor((at - now) / 60_000)
    if (minutes < 1) return t('scheduledTasks.when.soon')
    if (minutes < 60) return t('scheduledTasks.when.inMinutes', { n: minutes })
    const hours = Math.floor(minutes / 60)
    if (hours < 24) return t('scheduledTasks.when.inHours', { n: hours })
    return t('scheduledTasks.when.inDays', { n: Math.floor(hours / 24) })
  }
  const p = whenParts(at, now)
  return t(`scheduledTasks.when.${p.key}`, 'n' in p ? { n: p.n } : {})
}

/** "180 ms", "1.2 s", "2 min 5 s", "1 h 3 min"; "–" when nothing was measured. */
export function formatDuration(ms: number | null | undefined): string {
  if (ms === null || ms === undefined || !Number.isFinite(ms) || ms < 0) return '–'
  if (ms < 1000) return `${Math.round(ms)} ms`
  const seconds = ms / 1000
  if (seconds < 10) return `${(Math.round(seconds * 10) / 10).toString()} s`
  if (seconds < 60) return `${Math.round(seconds)} s`
  const minutes = Math.floor(seconds / 60)
  if (minutes < 60) {
    const rest = Math.round(seconds - minutes * 60)
    return rest ? `${minutes} min ${rest} s` : `${minutes} min`
  }
  const hours = Math.floor(minutes / 60)
  const restMinutes = minutes - hours * 60
  return restMinutes ? `${hours} h ${restMinutes} min` : `${hours} h`
}

/** How long the scheduler has been silent, as a count and a unit for the plural keys scheduledTasks.span.*. */
export function silentSpan(minutes: number): { unit: 'minutes' | 'hours' | 'days'; n: number } {
  const m = Math.max(1, Math.floor(minutes))
  if (m < 120) return { unit: 'minutes', n: m }
  if (m < 48 * 60) return { unit: 'hours', n: Math.floor(m / 60) }
  return { unit: 'days', n: Math.floor(m / 1440) }
}

/** The viewer's local date and time, like the other details pages. */
export function stamp(iso: string | null | undefined, locale: string): string {
  if (!iso) return '–'
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return '–'
  return d.toLocaleString(intl(locale), { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit' })
}

/** What goes in the server's crontab so the scheduler runs (shown in the stale banner). */
export const CRON_ENTRY = '* * * * * cd /path/to/api && php artisan schedule:run >> /dev/null 2>&1'
