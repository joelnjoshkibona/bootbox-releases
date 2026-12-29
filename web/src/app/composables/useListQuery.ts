import { moduleOfPath, onChange } from '@/app/dialogs/changes'
import type { ActiveFilter, FilterField, FilterOperator, Filters, FilterScalar, ListController, SortOption, SortOrder } from '@/components/app/list-toolbar/types'
import { backend } from '@/app/backend'
import { computed, inject, onBeforeUnmount, ref, shallowRef, watch, type InjectionKey, type Ref } from 'vue'
import { useRoute, useRouter, type LocationQuery, type LocationQueryRaw, type LocationQueryValue } from 'vue-router'

/*
 * Server list state kept in the URL (FRONTEND_RULES "State and loading"):
 *   ?page=2&per_page=25&sort=name&order=desc&search=kilima
 *    &f[status][operator]=in&f[status][value][]=live&f[loc][operator]=in&f[loc][value][]=7&f[loc][below]=1
 * Other query params (?tab=, ?back=) are kept untouched. The request follows the API's
 * ListServiceTrait contract: GET {endpoint}?filters[k][operator]=…&filters[k][value]…&params[page]=…
 * → { data, meta, filterFields }. The top-bar search travels as the module's `search` filter.
 *
 * Scoped lists: a details tab that shows records is the module's own list with a fixed parent filter,
 * `useListQuery(endpoint, { scope: () => ({ location_id: id }) })`. The scope goes into every request but never
 * into the URL, the chips, the active count or the Filters dialog (its field is removed), and a URL filter on the
 * same key is ignored. A scoped list has its own search box, kept in ?q= (searchParam), so the top bar keeps
 * searching the parent module. Tab changes are history entries (useTabQuery); list changes replace.
 */
export interface ListQueryState {
  page: number
  perPage: number
  sort: string
  order: SortOrder
  search: string
  filters: Filters
}

export interface ListQueryDefaults {
  perPage: number
  sort: string
  order: SortOrder
  /** The URL param of the list's search text: 'search' (the top bar, default) or 'q' (a list's own search box). */
  searchParam?: string
}

/** A scope value: a scalar (eq), a list (in) or a full filter. */
export type ListScopeValue = FilterScalar | FilterScalar[] | ActiveFilter
/** The fixed parent filter of a scoped list, keyed by the module's filter field. */
export type ListScope = Record<string, ListScopeValue>

/** Query params a list owns (and drops when it rewrites the URL); everything else is kept. */
export function ownsParam(key: string, searchParam = 'search'): boolean {
  return key === searchParam || /^(page|per_page|sort|order|f\[.*)$/.test(key)
}
/** Params any list may own: used when a tab change hands the address to another list (useTabQuery). */
export const LIST_PARAMS = /^(page|per_page|sort|order|q|f\[.*)$/
const F_KEY = /^f\[([^\]]+)\]\[(operator|value|below)\](\[\])?$/

const first = (v: LocationQueryValue | LocationQueryValue[] | undefined): string | undefined => {
  const x = Array.isArray(v) ? v[0] : v
  return x == null ? undefined : String(x)
}
const list = (v: LocationQueryValue | LocationQueryValue[] | undefined): string[] => (v == null ? [] : (Array.isArray(v) ? v : [v]).filter((x): x is string => x != null))

/** Reads the list state from a route query, falling back to the defaults. */
export function parseListQuery(query: LocationQuery, defaults: ListQueryDefaults): ListQueryState {
  const page = Math.max(1, parseInt(first(query.page) ?? '', 10) || 1)
  const perPage = Math.max(1, parseInt(first(query.per_page) ?? '', 10) || defaults.perPage)
  const order = first(query.order) === 'desc' ? 'desc' : first(query.order) === 'asc' ? 'asc' : defaults.order
  const filters: Filters = {}
  const draft: Record<string, { operator?: string; value?: string[] | string; below?: string; isList?: boolean }> = {}
  for (const [k, v] of Object.entries(query)) {
    const m = k.match(F_KEY)
    if (!m) continue
    const [, key, part, brackets] = m
    const d = (draft[key] ??= {})
    if (part === 'operator') d.operator = first(v)
    else if (part === 'below') d.below = first(v)
    else if (brackets) {
      d.value = list(v)
      d.isList = true
    } else d.value = first(v)
  }
  for (const [key, d] of Object.entries(draft)) {
    if (!d.operator) continue
    const f: ActiveFilter = { operator: d.operator as FilterOperator, value: d.isList ? (d.value as string[]) : ((d.value as string | undefined) ?? '') }
    if (d.below !== undefined) f.below = d.below === '1'
    filters[key] = f
  }
  return { page, perPage, sort: first(query.sort) ?? defaults.sort, order, search: first(query[defaults.searchParam ?? 'search']) ?? '', filters }
}

/** Writes the list state into a route query, keeping params the list does not own and omitting defaults. */
export function buildListQuery(state: ListQueryState, current: LocationQuery, defaults: ListQueryDefaults): LocationQueryRaw {
  const out: LocationQueryRaw = {}
  const sp = defaults.searchParam ?? 'search'
  for (const [k, v] of Object.entries(current)) if (!ownsParam(k, sp)) out[k] = v
  if (state.page > 1) out.page = String(state.page)
  if (state.perPage !== defaults.perPage) out.per_page = String(state.perPage)
  if (state.sort && state.sort !== defaults.sort) out.sort = state.sort
  if (state.order !== defaults.order) out.order = state.order
  if (state.search.trim()) out[sp] = state.search
  for (const [key, f] of Object.entries(state.filters)) {
    out[`f[${key}][operator]`] = f.operator
    if (Array.isArray(f.value)) out[`f[${key}][value][]`] = f.value.map(String)
    else if (f.value !== '' && f.value != null) out[`f[${key}][value]`] = String(f.value)
    if (f.below !== undefined) out[`f[${key}][below]`] = f.below ? '1' : '0'
  }
  return out
}

/** A scope value as a filter: a list is `in`, a scalar `eq`, a full filter passes through. */
export function scopeFilter(v: ListScopeValue): ActiveFilter {
  if (Array.isArray(v)) return { operator: 'in', value: v }
  if (typeof v === 'object' && v !== null) return v
  return { operator: 'eq', value: v }
}

/** The list endpoint's request: filters (the scope, then the user's, then the search filter) and params. */
export function toListRequest(state: ListQueryState, scope: ListScope = {}): Record<string, unknown> {
  const filters: Record<string, unknown> = {}
  for (const [k, f] of Object.entries(state.filters)) if (!(k in scope)) filters[k] = { operator: f.operator, value: f.value, ...(f.below !== undefined ? { below: f.below } : {}) }
  for (const [k, v] of Object.entries(scope)) {
    const f = scopeFilter(v)
    filters[k] = { operator: f.operator, value: f.value, ...(f.below !== undefined ? { below: f.below } : {}) }
  }
  if (state.search.trim()) filters.search = { operator: 'contains', value: state.search.trim() }
  return { filters, params: { page: state.page, per_page: state.perPage, sort: state.sort, order: state.order } }
}

export interface ListMeta {
  current_page?: number
  last_page?: number
  per_page?: number
  total?: number
  from?: number | null
  to?: number | null
}

export interface ListResponse<T> {
  data: T[]
  meta?: ListMeta
  filterFields?: FilterField[]
}

/**
 * The default fetcher: GET {endpoint}?query and unwrap the API envelope
 * `{ status, code, message, data: { data, meta, filterFields } }`; an already unwrapped
 * `{ data: [...], meta }` passes through.
 */
export async function defaultListFetcher<T>(endpoint: string, query: Record<string, unknown>, signal: AbortSignal): Promise<ListResponse<T>> {
  return backend().list<T>(endpoint, query, signal)
}

/** A list is known by its address, whichever record it belongs to; a details tab's list apart from the module's own. */
export function listKey(endpoint: string, scoped = false): string {
  return endpoint.replace(/[0-9a-f]{8}-[0-9a-f-]{27}/gi, ':id').replace(/\/list$/, '') + (scoped ? '#tab' : '')
}

export interface UseListQueryOptions<T> {
  noun: string
  /** The view a wider screen starts on until the user chooses one: 'full', 'fit' (default) or 'cards'. */
  view?: ListController['view']
  /** Starts on compact rows until the user chooses: for a list of plain rows, with no picture or line under the name. */
  compact?: boolean
  sorts: SortOption[]
  defaultSort?: string
  defaultOrder?: SortOrder
  perPage?: number
  /** Injectable fetcher (tests, demos, pages that keep more than rows); defaults to defaultListFetcher (unwraps the API envelope). */
  fetcher?: (endpoint: string, query: Record<string, unknown>, signal: AbortSignal) => Promise<ListResponse<T>>
  /** select_paginated chip labels the page already knows. */
  labelFor?: ListController['labelFor']
  /** the fixed parent filter of a details tab, e.g. `() => ({ location_id: id })`; reactive, never in the URL. */
  scope?: () => ListScope | null | undefined
  /** URL param of the search text; defaults to 'q' for a scoped list (its own search box), else 'search' (the top bar). */
  searchParam?: string
  /**
   * Keep the state in the component instead of the URL. Defaults to true inside a record dialog (the dialog's
   * list keeps its own search, filters and page, and the address belongs to the page underneath).
   */
  local?: boolean
}

/** Provided by a record dialog's body: the lists inside it keep their state locally. */
export const LIST_STATE_LOCAL: InjectionKey<boolean> = Symbol('list-state-local')

export function useListQuery<T = Record<string, unknown>>(endpoint: string, options: UseListQueryOptions<T>) {
  const route = useRoute()
  const router = useRouter()
  const defaults: ListQueryDefaults = {
    perPage: options.perPage ?? 10,
    sort: options.defaultSort ?? options.sorts[0]?.value ?? '',
    order: options.defaultOrder ?? 'asc',
    searchParam: options.searchParam ?? (options.scope ? 'q' : 'search'),
  }
  const fetcher = options.fetcher ?? defaultListFetcher<T>

  const local = options.local ?? inject(LIST_STATE_LOCAL, false)
  const localQuery = ref<LocationQuery>({})
  const source = () => (local ? localQuery.value : route.query)

  const scope = computed<ListScope>(() => options.scope?.() ?? {})
  const state = computed(() => {
    const s = parseListQuery(source(), defaults)
    for (const k of Object.keys(scope.value)) delete s.filters[k] // the scope is fixed: a URL filter cannot widen it
    return s
  })
  const rows = shallowRef<T[]>([]) as Ref<T[]>
  const meta = ref<ListMeta>({})
  const serverFields = ref<FilterField[]>([])
  const loading = ref(false)
  const firstLoad = ref(true)
  const error = ref<unknown>(null)
  const updatedAt = ref(Date.now())
  let ctrl: AbortController | null = null

  async function load() {
    ctrl?.abort()
    const c = (ctrl = new AbortController())
    loading.value = true
    error.value = null
    try {
      const res = await fetcher(endpoint, toListRequest(state.value, scope.value), c.signal)
      if (c.signal.aborted) return
      rows.value = res.data ?? []
      meta.value = res.meta ?? {}
      if (res.filterFields) serverFields.value = res.filterFields
      updatedAt.value = Date.now()
    } catch (e) {
      if (!c.signal.aborted) error.value = e
    } finally {
      if (ctrl === c) {
        loading.value = false
        firstLoad.value = false
      }
    }
  }
  watch(() => JSON.stringify([state.value, scope.value]), load, { immediate: true })
  onBeforeUnmount(() => ctrl?.abort())
  // a change to the module's records (a form on top saved, another tab) loads the same view again, rows kept meanwhile
  const module = moduleOfPath(endpoint)
  if (module)
    onChange(module, (c) => {
      if (!c.repeat) void load()
    })

  function commit(patch: Partial<ListQueryState>) {
    const next = { ...state.value, ...patch }
    if (local) {
      localQuery.value = buildListQuery(next, localQuery.value, defaults) as LocationQuery
      return Promise.resolve()
    }
    return router.replace({ query: buildListQuery(next, route.query, defaults) })
  }

  const filters = computed(() => state.value.filters)
  const controller: ListController = {
    key: listKey(endpoint, !!options.scope),
    view: options.view,
    compact: options.compact,
    noun: options.noun,
    fields: computed(() => serverFields.value.filter((f) => f.key !== 'search' && !(f.key in scope.value))),
    sorts: computed(() => options.sorts),
    filters,
    sort: computed(() => state.value.sort),
    order: computed(() => state.value.order),
    search: computed(() => state.value.search),
    loading,
    updatedAt,
    activeCount: computed(() => Object.keys(filters.value).length),
    refresh: () => {
      if (!loading.value) void load()
    },
    setSort: (sort, order) => void commit({ sort, order: order ?? state.value.order, page: 1 }),
    setFilter: (key, f) => {
      const next = { ...filters.value }
      if (f) next[key] = f
      else delete next[key]
      void commit({ filters: next, page: 1 })
    },
    applyFilters: (f) => void commit({ filters: f, page: 1 }),
    clearAll: () => void commit({ filters: {}, page: 1 }),
    clearSearch: () => void commit({ search: '', page: 1 }),
    labelFor: options.labelFor,
  }

  return {
    ...controller,
    rows,
    meta,
    error,
    firstLoad,
    /** The fixed parent filter and whether there is one. */
    scope,
    scoped: computed(() => Object.keys(scope.value).length > 0),
    /** The URL param this list's search lives in ('search' or 'q'). */
    searchParam: defaults.searchParam!,
    page: computed(() => state.value.page),
    perPage: computed(() => state.value.perPage),
    goToPage: (page: number) => commit({ page }),
    setPerPage: (perPage: number) => commit({ perPage, page: 1 }),
    setSearch: (search: string) => commit({ search, page: 1 }),
    /** Search and every filter cleared in one step ("Clear search and filters"); two calls would race on the same URL. */
    reset: () => commit({ search: '', filters: {}, page: 1 }),
    /** A saved view's filters, search and sort in one step (one URL change, one request), back to page 1. */
    setView: (v: { filters: Filters; search: string; sort: string; order: SortOrder }) => commit({ filters: v.filters, search: v.search, sort: v.sort, order: v.order, page: 1 }),
    load,
  }
}

