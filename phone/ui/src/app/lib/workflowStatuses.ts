import { apiContext } from '@/app/lib/api'
import { backend } from '@/app/backend'
import { DATA_MODE } from '@/app/data'
import { computed, reactive, type ComputedRef } from 'vue'

/*
 * Workflow statuses on the phone: the website's lookup, read from GET /workflow-statuses and kept per
 * organization on the phone, so pills, quick tabs and the status choice work offline after one read (connected and
 * sync modes). With no server (phone mode) the module's declared defaults are the statuses. Code compares the code
 * only; labels and tones come from here.
 */
export type Tone = 'muted' | 'info' | 'wait' | 'warn' | 'live' | 'ok' | 'bad' | 'off'

export interface WorkflowStatus {
  id: number
  code: string
  /** The English, and the fallback. */
  label: string
  /** Its words in each other language the product has, by code: { sw: 'Wazi' }. */
  labels?: Record<string, string> | null
  /** The Swahili as a server before `labels` sent it (and as this phone may have kept it). */
  label_sw?: string | null
  tone: Tone
  sort_order: number
  is_terminal: boolean
  /** A record in it is no longer edited; the server says, else the module's, else is_terminal. */
  locked?: boolean
}

/** A module's declared status (its module.json workflows), as the phone module carries it for phone mode. */
export type DeclaredStatus = Omit<WorkflowStatus, 'id' | 'is_terminal'> & { is_terminal?: boolean }

/**
 * Words declared in several languages: the language's own from `others` (labels, tabs…), with an older `…_sw` field as
 * the Swahili, else the English.
 */
export function inLanguage(english: string, others: Record<string, string> | null | undefined, locale: string, sw?: string | null): string {
  const words: Record<string, string | null | undefined> = { ...(sw ? { sw } : {}), ...(others ?? {}) }
  return (locale !== 'en' && words[locale]?.trim()) || english
}

/** A status shows a tone, never a color of its own, so it reads the same in every theme and accent. */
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
const asked = new Set<string>()
const keyOf = (workflow: string) => `${apiContext.organization ?? ''}:${workflow}`
const stored = (key: string): WorkflowStatus[] | null => {
  try {
    const v = localStorage.getItem(`bootbox.wf.${key}`)
    return v ? (JSON.parse(v) as WorkflowStatus[]) : null
  } catch {
    return null
  }
}
const keep = (key: string, list: WorkflowStatus[]) => {
  try {
    localStorage.setItem(`bootbox.wf.${key}`, JSON.stringify(list))
  } catch {
    /* the phone's storage is full or off: the statuses are read again next time */
  }
}

/** The declared defaults as statuses: their ids are their places (phone mode has no server to number them). */
export const fromDeclared = (declared: readonly DeclaredStatus[]): WorkflowStatus[] =>
  [...declared].sort((a, b) => a.sort_order - b.sort_order).map((s, i) => ({ id: i + 1, is_terminal: false, ...s }))

/** The workflow's statuses: what the phone kept, then the API's answer; the module's defaults in phone mode or before either. */
export function loadWorkflow(workflow: string, declared: readonly DeclaredStatus[] = []): void {
  const key = keyOf(workflow)
  if (DATA_MODE === 'phone') {
    rows[key] ??= fromDeclared(declared)
    return
  }
  rows[key] ??= stored(key) ?? fromDeclared(declared)
  const read = backend().workflowStatuses // a product's own backend may not have statuses: the declared ones stay
  if (!read || asked.has(key)) return
  asked.add(key)
  read(workflow)
    .then((list) => {
      if (list.length) {
        rows[key] = list
        keep(key, list)
      }
    })
    .catch(() => asked.delete(key)) // offline: what was kept stays; ask again next time
}

export interface WorkflowLookup {
  rows: ComputedRef<WorkflowStatus[]>
  /** A status by its id; no id (a record not given one yet) is the first status. */
  byId: (id: number | null | undefined) => WorkflowStatus | undefined
  byCode: (code: string | null | undefined) => WorkflowStatus | undefined
  label: (s: WorkflowStatus, locale: string) => string
  /** A record in this status is no longer edited: `locked`, else a terminal status. */
  locked: (s: WorkflowStatus) => boolean
}

/** The website's useWorkflow, with the module's declared statuses for phone mode. */
export function useWorkflow(workflow: string, declared: readonly DeclaredStatus[] = []): WorkflowLookup {
  loadWorkflow(workflow, declared)
  const list = computed(() => rows[keyOf(workflow)] ?? [])
  return {
    rows: list,
    // a record without a status yet (made on the phone with no server) is in the first one, as the server would make it
    byId: (id) => (id == null ? [...list.value].sort((a, b) => a.sort_order - b.sort_order)[0] : list.value.find((s) => s.id === Number(id))),
    byCode: (code) => (code == null ? undefined : list.value.find((s) => s.code === code)),
    label: (s, locale) => inLanguage(s.label, s.labels, locale, s.label_sw),
    locked: (s) => s.locked ?? s.is_terminal,
  }
}

/** A workflow's statuses as they were just saved (Settings › Statuses): every pill, tab and choice shows them at once. */
export function adoptWorkflow(workflow: string, list: WorkflowStatus[]): void {
  const key = keyOf(workflow)
  rows[key] = list
  keep(key, list)
  asked.add(key)
}

/** Tests: start again. */
export function _resetWorkflows(): void {
  for (const k of Object.keys(rows)) delete rows[k]
  asked.clear()
}
