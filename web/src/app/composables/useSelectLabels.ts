import { backend } from '@/app/backend'
import { inject, provide, reactive, type InjectionKey } from 'vue'
import { api } from '@/app/lib/api'

/**
 * API select data layer (FRONTEND_RULES → "API select").
 *
 * GET /select/{module}?search=&page=|after=&per_page=&filter[k]=&exclude[]=&ids[]=
 *   → { data, selected, meta: { has_more, next_cursor? } }
 *
 * Selected labels come from three layers:
 *   a) the record already carried them (`selected-options`) → remember(), no request;
 *   b) anything still missing → resolve(): one batched ids[] lookup per module per tick,
 *      across every picker on the page;
 *   c) every label lands in this shared store.
 * Result pages for the same module + filters + search are cached for 60 seconds.
 */

export type SelectId = string | number
export type SelectStatus = 'active' | 'archived' | 'restricted' | 'missing' | 'loading' | 'unknown'

export interface SelectOption {
  value: SelectId
  /** The record's uuid, when the server sent one beside its id: the value of a picker with value-key="uuid". */
  uuid?: string
  label: string
  sub?: string
  status?: SelectStatus
}

export interface SelectQuery {
  search?: string
  page?: number
  after?: string | null
  per_page?: number
  filter?: Record<string, unknown>
  exclude?: SelectId[]
  ids?: SelectId[]
}

export interface SelectResponse {
  data: SelectOption[]
  selected: SelectOption[]
  meta: { has_more: boolean; next_cursor?: string | null }
}

export type SelectFetcher = (module: string, query: SelectQuery, signal?: AbortSignal) => Promise<SelectResponse>

export interface LabelEntry {
  label: string
  sub?: string
  status: SelectStatus
}

export interface CachedSelectResult {
  rows: SelectOption[]
  pinned: SelectOption[]
  hasMore: boolean
  cursor: string | null
  cursorMode: boolean
  at: number
}

type RawOption = { value?: SelectId; id?: SelectId; uuid?: string | null; label?: string; name?: string; sub?: string | null; status?: string | null }

const STATUSES: SelectStatus[] = ['active', 'archived', 'restricted', 'missing', 'loading', 'unknown']

/** Accepts `{ value, label }` (select endpoint) or `{ id, label }` (view endpoints' foreign keys). */
export function normalizeOption(raw: RawOption): SelectOption | null {
  const value = raw.value ?? raw.id
  if (value === undefined || value === null) return null
  const status = (STATUSES as string[]).includes(raw.status ?? '') ? (raw.status as SelectStatus) : 'active'
  return { value, uuid: raw.uuid ?? undefined, label: raw.label ?? raw.name ?? '', sub: raw.sub ?? undefined, status }
}

/** Unwraps the API's `{ status, data: {...} }` envelope when present and normalizes the rows. */
export function normalizeSelectResponse(json: unknown): SelectResponse {
  let body = (json ?? {}) as Record<string, unknown>
  if (body.data && !Array.isArray(body.data) && typeof body.data === 'object') body = body.data as Record<string, unknown>
  const rows = (list: unknown) => (Array.isArray(list) ? list : []).map((r) => normalizeOption(r as RawOption)).filter((r): r is SelectOption => !!r)
  const meta = (body.meta ?? {}) as { has_more?: boolean; next_cursor?: string | null }
  const out: SelectResponse = { data: rows(body.data), selected: rows(body.selected), meta: { has_more: !!meta.has_more } }
  if ('next_cursor' in meta) out.meta.next_cursor = meta.next_cursor ?? null
  return out
}

export const kitSelectFetcher: SelectFetcher = async (module, query, signal) => {
  const json = await api<unknown>(`/select/${encodeURIComponent(module)}`, { query: { ...query }, signal })
  return normalizeSelectResponse(json)
}

/** the pickers' options; a backend adapter may answer them itself (`select`), else GET /select/{module}. */
export const apiSelectFetcher: SelectFetcher = (module, query, signal) => (backend().select ?? kitSelectFetcher)(module, query, signal)

export const SELECT_CACHE_TTL = 60_000

export function createSelectLabels(options: { fetcher?: SelectFetcher; ttl?: number; now?: () => number } = {}) {
  const fetcher = options.fetcher ?? apiSelectFetcher
  const ttl = options.ttl ?? SELECT_CACHE_TTL
  const now = options.now ?? (() => Date.now())

  const labels = reactive<Record<string, LabelEntry>>({})
  const key = (module: string, id: SelectId) => `${module}:${id}`
  const pending = new Map<string, Set<SelectId>>()
  let flushTimer: ReturnType<typeof setTimeout> | null = null
  const cache = new Map<string, CachedSelectResult>()

  function get(module: string, id: SelectId): LabelEntry | undefined {
    return labels[key(module, id)]
  }

  function remember(module: string, list: Array<SelectOption | RawOption> | null | undefined) {
    for (const raw of list ?? []) {
      const o = raw && normalizeOption(raw as RawOption)
      if (!o) continue
      const entry: LabelEntry = { label: o.label, sub: o.sub, status: o.status ?? 'active' }
      labels[key(module, o.value)] = entry
      if (o.uuid) labels[key(module, o.uuid)] = entry // a form that keeps uuids finds it too
    }
  }

  function flush() {
    flushTimer = null
    const batches = [...pending.entries()]
    pending.clear()
    for (const [module, set] of batches) {
      const ids = [...set]
      ids.forEach((id) => (labels[key(module, id)] = { label: '', status: 'loading' }))
      fetcher(module, { ids, per_page: 0 })
        .then((r) => {
          remember(module, r.selected)
          // Anything the server did not describe is gone.
          ids.forEach((id) => {
            if (labels[key(module, id)]?.status === 'loading') labels[key(module, id)] = { label: '', status: 'missing' }
          })
        })
        .catch(() => ids.forEach((id) => (labels[key(module, id)] = { label: String(id), status: 'unknown' })))
    }
  }

  /** Queues the ids that have no label yet; one request per module goes out on the next tick. */
  function resolve(module: string, ids: SelectId[]) {
    const missing = ids.filter((id) => id !== '' && id !== null && id !== undefined && !labels[key(module, id)])
    if (!missing.length) return
    const set = pending.get(module) ?? new Set<SelectId>()
    missing.forEach((id) => set.add(id))
    pending.set(module, set)
    if (!flushTimer) flushTimer = setTimeout(flush, 0)
  }

  function cacheGet(cacheKey: string): CachedSelectResult | null {
    const hit = cache.get(cacheKey)
    if (!hit) return null
    if (now() - hit.at >= ttl) {
      cache.delete(cacheKey)
      return null
    }
    return hit
  }

  function cacheSet(cacheKey: string, value: Omit<CachedSelectResult, 'at'>) {
    cache.set(cacheKey, { ...value, at: now() })
  }

  /** A module's records changed: its cached result pages go. */
  function forget(module: string) {
    for (const k of [...cache.keys()]) if (k.startsWith(`${module}|`)) cache.delete(k)
  }

  return { labels, get, remember, resolve, forget, fetch: fetcher, cacheGet, cacheSet }
}

export type SelectLabelStore = ReturnType<typeof createSelectLabels>

export const selectLabelsKey: InjectionKey<SelectLabelStore> = Symbol('selectLabels')

let globalStore: SelectLabelStore | null = null

/** The page-wide label store. Pickers under provideSelectLabels() share that store instead (demos, tests). */
export function useSelectLabels(): SelectLabelStore {
  const injected = inject(selectLabelsKey, null)
  if (injected) return injected
  globalStore ??= createSelectLabels()
  return globalStore
}

export function provideSelectLabels(store: SelectLabelStore) {
  provide(selectLabelsKey, store)
  return store
}
