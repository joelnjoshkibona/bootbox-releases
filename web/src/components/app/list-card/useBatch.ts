import { api } from '@/app/lib/api'
import { i18n } from '@/app/i18n'
import { modalStack, openModal } from '@/app/composables/useModal'
import { scopeFilter, type ListScope } from '@/app/composables/useListQuery'
import { NotSavedYet } from '@/app/lib/held'
import { useAuthStore } from '@/app/stores/auth'
import { toast } from '@/components/app/toast'
import type { ListController } from '@/components/app/list-toolbar/types'
import { computed, onBeforeUnmount, onMounted, reactive, watch, type ComputedRef, type Ref } from 'vue'
import BatchConfirmDialog from '@/components/app/list-card/BatchConfirmDialog.vue'
import BatchResultDialog from '@/components/app/list-card/BatchResultDialog.vue'

/*
 * Batch mode on a list. Off by default: no tick boxes until the user turns it on (Select many rows in the list's More
 * menu, or a long press on a row on a phone). Then rows tick (a tap ticks instead of opening the record), Tick this page, or All N
 * that match, which is sent to the server as the filter (mode: filter), never as ids. Changing the filters or the search
 * clears the ticks with a toast; All that match follows the filters. Done or Esc ends it. Ticks are never in the link.
 *
 *   useBatch(list, { endpoint: '/users', noun: t('users.noun'), actions: [
 *     { key: 'reinvite', label: t('users.batch.reinvite'), icon: 'Send', allowed: () => auth.can('Users.resendInvitation') },
 *   ] })
 *
 * An action is a bulk action the module's list service declares (`$bulkActions`); the server checks every row and
 * answers what it did and what it skipped, and why. Up to 100 ticked rows are done at once with that result; All that
 * match, or more than 100, run as a background job whose page the toast opens. Destructive actions confirm with
 * the count; `typeYes` (deletes) needs YES typed. While the action waits for approval its button says "Request to …" and
 * the batch becomes one request, decided as a whole (the server says so; api() asks): nothing is confirmed twice.
 */

/** One bulk action. `key` is the action the module's list service declares. */
/** What a batch action is about to change, for its confirmation. */
export interface BatchTicked {
  count: number
  /** All that match, not only what was ticked. */
  all: boolean
  /** The ticked rows this page of the list shows; fewer than `count` when others are on other pages. */
  rows: unknown[]
}

export interface BatchAction {
  key: string
  label: string
  /** Its own label, while `label` says "Request to …" (useBatch sets it). */
  name?: string
  icon?: string
  /** Deletes or cannot be undone: asks first, in red. */
  danger?: boolean
  /** A delete: YES must be typed. */
  typeYes?: boolean
  /** Ask first with this text (the count is added to the title), or with one made from what is ticked: '3 invoices, TZS 1,240,000 in all'. */
  confirm?: string | ((ticked: BatchTicked) => string)
  /** Whether this user may use it (their permission); hidden when false. */
  allowed?: () => boolean
}

/** What the server answers: the rows done and the rows skipped with why, or the background run it started. */
export interface BatchAnswer {
  done?: number
  skipped?: { uuid: string; label: string; reason: string }[]
  /** A background run: its page is /reports/runs/{uuid}. */
  run?: { uuid: string; title?: string }
}

export interface BatchRequest {
  action: string
  mode: 'ids' | 'filter'
  ids?: string[]
  filters?: Record<string, unknown>
  /** The action's label, for the background run's title. */
  label?: string
}

export interface UseBatchOptions<T> {
  /** The module's API base, e.g. '/users': the actions POST to `{endpoint}/bulk-action`. */
  endpoint?: string
  /** Plural noun for the count and the confirmation ("users"). */
  noun: string
  actions: BatchAction[]
  /** The row's key sent as an id (default `uuid`, then `id`). */
  key?: (row: T) => string
  /** Whether batch mode is offered at all (e.g. not while viewing as someone else). */
  usable?: () => boolean
  /** Sends the request (a backend adapter, a test); default POST {endpoint}/bulk-action. */
  send?: (request: BatchRequest) => Promise<BatchAnswer>
  /** Opens a background run's page. */
  openRun?: (uuid: string) => void
}

export interface BatchController {
  on: boolean
  all: boolean
  ids: string[]
  noun: string
  readonly actions: BatchAction[]
  readonly total: number
  readonly count: number
  running: boolean
  usable(): boolean
  isTicked(row: unknown): boolean
  start(row?: unknown): void
  stop(): void
  tick(row: unknown): void
  tickPage(): void
  selectAll(): void
  clear(): void
  run(action: BatchAction): Promise<void>
}

/** What useBatch reads from a list: its controller, its rows, and (server lists) the total and the fixed scope. */
type BatchList<T> = ListController & {
  rows: Ref<T[]> | ComputedRef<T[]>
  meta?: Ref<{ total?: number }>
  scope?: ComputedRef<ListScope>
  batch?: BatchController
}

const t = (k: string, p: Record<string, unknown> = {}) => (i18n.global as unknown as { t: (k: string, p: Record<string, unknown>) => string }).t(k, p)

/** At most this many ticked rows are done at once; more run in the background. */
export const BATCH_NOW_LIMIT = 100

/** The list's filters as the list endpoint reads them: the scope, the user's filters and the search. */
export function batchFilters(list: Pick<BatchList<unknown>, 'filters' | 'search' | 'scope'>): Record<string, unknown> {
  const out: Record<string, unknown> = {}
  const scope = list.scope?.value ?? {}
  for (const [k, f] of Object.entries(list.filters.value)) if (!(k in scope)) out[k] = { operator: f.operator, value: f.value, ...(f.below !== undefined ? { below: f.below } : {}) }
  for (const [k, v] of Object.entries(scope)) {
    const f = scopeFilter(v)
    out[k] = { operator: f.operator, value: f.value, ...(f.below !== undefined ? { below: f.below } : {}) }
  }
  const q = list.search.value.trim()
  if (q) out.search = { operator: 'contains', value: q }
  return out
}

/** The server's answer, unwrapped: 200 { done, skipped } or 202 with the run. */
export function readBatchAnswer(res: unknown): BatchAnswer {
  const d = ((res as { data?: unknown })?.data ?? res) as Record<string, unknown>
  if (d && typeof d.uuid === 'string' && d.type) return { run: { uuid: d.uuid, title: d.title as string | undefined } }
  return { done: Number(d?.done ?? d?.succeeded_count ?? 0), skipped: (d?.skipped as BatchAnswer['skipped']) ?? [] }
}

export function useBatch<T>(list: BatchList<T>, o: UseBatchOptions<T>): BatchController {
  const keyOf = (r: unknown): string => (o.key ? o.key(r as T) : String((r as { uuid?: string; id?: string | number }).uuid ?? (r as { id?: string | number }).id ?? ''))
  const send =
    o.send ??
    (async (body: BatchRequest) => readBatchAnswer(await api(`${o.endpoint}/bulk-action`, { method: 'POST', body })))

  const auth = useAuthStore()
  // '/task-notes' is TaskNotes: the module whose action it is
  const module = (o.endpoint ?? '').split('/').filter(Boolean).at(-1)?.replace(/(^|-)([a-z])/g, (_, __, c: string) => c.toUpperCase()) ?? ''
  const waits = (a: BatchAction) => auth.waits(`${module}.${a.key}`)
  const actions = computed(() => o.actions.filter((a) => !a.allowed || a.allowed()).map((a) => (waits(a) ? { ...a, name: a.label, label: t('batch.request', { action: a.label.charAt(0).toLowerCase() + a.label.slice(1) }) } : a)))
  const total = computed(() => list.meta?.value.total ?? list.rows.value.length)

  const B = reactive({
    on: false,
    all: false,
    ids: [] as string[],
    noun: o.noun,
    running: false,
    actions,
    total,
    count: computed((): number => (B.all ? total.value : B.ids.length)),
    usable: () => (o.usable ? o.usable() : true) && actions.value.length > 0,
    isTicked: (r: unknown) => B.all || B.ids.includes(keyOf(r)),
    start: (r?: unknown) => {
      B.on = true
      B.all = false
      B.ids = r ? [keyOf(r)] : []
    },
    stop: () => {
      B.on = false
      B.all = false
      B.ids = []
    },
    tick: (r: unknown) => {
      const k = keyOf(r)
      if (B.all) {
        // unticking one row of "all that match" leaves the rest of this page ticked
        B.all = false
        B.ids = list.rows.value.map(keyOf).filter((x) => x !== k)
        return
      }
      const i = B.ids.indexOf(k)
      if (i > -1) B.ids.splice(i, 1)
      else B.ids.push(k)
    },
    tickPage: () => {
      B.all = false
      B.ids = [...new Set([...B.ids, ...list.rows.value.map(keyOf)])]
    },
    selectAll: () => {
      B.all = true
      B.ids = []
    },
    clear: () => {
      B.all = false
      B.ids = []
    },
    run: async (a: BatchAction) => {
      const n = B.count
      if (!n || B.running) return
      const what = B.all ? t('batch.allWhat', { n: total.value, noun: B.noun }) : t('batch.someWhat', { n, noun: B.noun })
      const name = a.name ?? a.label
      if (!waits(a) && (a.danger || a.confirm || a.typeYes)) {
        const ok = await new Promise<boolean>((resolve) =>
          openModal(
            BatchConfirmDialog,
            {
              title: t('batch.confirmTitle', { action: a.label, what }),
              text: (typeof a.confirm === 'function' ? a.confirm({ count: n, all: B.all, rows: list.rows.value.filter((r) => B.isTicked(r)) }) : a.confirm) ?? (a.typeYes ? t('batch.confirmCantUndo', { what }) : t('batch.confirmText', { what })),
              action: a.label,
              danger: !!a.danger || !!a.typeYes,
              typeYes: !!a.typeYes,
              onConfirm: () => resolve(true),
            },
            { onClose: () => resolve(false) },
          ),
        )
        if (!ok) return
      }
      B.running = true
      try {
        const res = await send(B.all ? { action: a.key, mode: 'filter', filters: batchFilters(list), label: name } : { action: a.key, mode: 'ids', ids: [...B.ids], label: name })
        if (res.run) {
          const uuid = res.run.uuid
          toast(t('batch.started', { action: a.label }), {
            description: t('batch.startedBody'),
            icon: 'Hourglass',
            duration: 8000,
            actions: o.openRun ? [{ label: t('batch.openRun'), onClick: () => o.openRun!(uuid) }] : undefined,
          })
          B.stop()
          return
        }
        const done = res.done ?? 0
        const skipped = res.skipped ?? []
        if (skipped.length) openModal(BatchResultDialog, { title: t('batch.resultTitle', { action: a.label, done, skipped: skipped.length }), done, skipped })
        else toast(t('batch.done', { action: a.label, n: done }), { icon: a.icon ?? 'CircleCheck' })
        // what was done leaves the ticks; what was skipped stays ticked, so it can be looked at
        const left = new Set(skipped.map((s) => s.uuid))
        B.ids = B.all ? [] : B.ids.filter((k) => left.has(k))
        B.all = false
        list.refresh()
      } catch (e) {
        if (e instanceof NotSavedYet) {
          if (e.sent) B.stop() // it is a request now
          return
        }
        toast(t('batch.failed', { action: a.label }), { description: (e as Error)?.message, tone: 'danger', icon: 'CircleAlert' })
      } finally {
        B.running = false
      }
    },
  }) as unknown as BatchController

  // Changing the filters or the search clears the ticks, so nothing is acted on that the user no longer sees.
  watch(
    () => JSON.stringify([list.filters.value, list.search.value]),
    () => {
      if (!B.on || B.all || !B.ids.length) return
      B.ids = []
      toast(t('batch.cleared'), { description: t('batch.clearedBody'), icon: 'ListX' })
    },
  )

  // Esc ends batch mode, unless a dialog is open (Esc closes that first).
  const onKey = (e: KeyboardEvent) => {
    if (e.key === 'Escape' && B.on && !modalStack.some((m) => m.open)) B.stop()
  }
  onMounted(() => window.addEventListener('keydown', onKey))
  onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKey)
    B.stop()
  })

  list.batch = B
  return B
}
