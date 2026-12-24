import { api, apiContext } from '@/app/lib/api'
import { computed, reactive, type ComputedRef } from 'vue'

/*
 * Workflow statuses: one lookup per workflow, per organization, read once per load from GET /workflow-statuses
 * and forgotten when Settings saves. Pills, filter options and quick tabs read the label, tone and order from here;
 * code compares the code only.
 */
export type Tone = 'muted' | 'info' | 'wait' | 'warn' | 'live' | 'ok' | 'bad' | 'off'
export interface WorkflowStatus {
  id: number
  code: string
  /** The English, and the fallback. */
  label: string
  /** Its words in each other language the product has, by code: { sw: 'Wazi' }. */
  labels: Record<string, string>
  tone: Tone
  sort_order: number
  is_terminal: boolean
  /** A record in it is no longer edited (the module's `locked`, else is_terminal). */
  locked?: boolean
}

/** Words declared in several languages: the language's own (`others[locale]`), else the English. */
export const inLanguage = (english: string, others: Record<string, string> | null | undefined, locale: string): string =>
  (locale !== 'en' && others?.[locale]?.trim()) || english

/** A status carries a tone, never a color, so the theme decides how it looks. `wait` and `live` pulse. */
export const TONES: Record<Tone, { cls: string; dot: string }> = {
  muted: { cls: 'bg-muted text-muted-foreground', dot: 'bg-muted-foreground/60' },
  off: { cls: 'bg-muted text-muted-foreground', dot: 'bg-muted-foreground/40' },
  info: { cls: 'bg-c3/15 text-foreground', dot: 'bg-c3' },
  wait: { cls: 'bg-warning/10 text-warning', dot: 'bg-warning animate-pulse' },
  warn: { cls: 'bg-warning/10 text-warning', dot: 'bg-warning' },
  live: { cls: 'bg-c1/15 text-foreground', dot: 'bg-c1 animate-pulse' },
  ok: { cls: 'bg-success/15 text-foreground', dot: 'bg-success' },
  bad: { cls: 'bg-destructive/10 text-destructive', dot: 'bg-destructive' },
}

const rows = reactive<Record<string, WorkflowStatus[]>>({})
const pending = new Map<string, Promise<WorkflowStatus[]>>()
const keyOf = (workflow: string) => `${apiContext.organization ?? ''}:${workflow}`

/** The workflow's statuses in order; the first call per organization asks the API, the others share it. */
export function loadWorkflow(workflow: string): Promise<WorkflowStatus[]> {
  const key = keyOf(workflow)
  let p = pending.get(key)
  if (!p) {
    p = api<{ data?: WorkflowStatus[] }>('/workflow-statuses', { query: { workflow } }).then((res) => (rows[key] = res.data ?? []))
    p.catch(() => pending.delete(key))
    pending.set(key, p)
  }
  return p
}

/** After Settings saves, so relabeled statuses show at once. */
export function forgetWorkflow(workflow: string, next?: WorkflowStatus[]): void {
  const key = keyOf(workflow)
  pending.delete(key)
  if (next) {
    rows[key] = next
    pending.set(key, Promise.resolve(next))
  } else delete rows[key]
}

export interface WorkflowLookup {
  rows: ComputedRef<WorkflowStatus[]>
  byId: (id: number | null | undefined) => WorkflowStatus | undefined
  byCode: (code: string | null | undefined) => WorkflowStatus | undefined
  label: (s: WorkflowStatus, locale: string) => string
}

export function useWorkflow(workflow: string): WorkflowLookup {
  void loadWorkflow(workflow)
  const list = computed(() => rows[keyOf(workflow)] ?? [])
  return {
    rows: list,
    byId: (id) => (id == null ? undefined : list.value.find((s) => s.id === Number(id))),
    byCode: (code) => (code == null ? undefined : list.value.find((s) => s.code === code)),
    label: (s, locale) => inLanguage(s.label, s.labels, locale),
  }
}
