import { backend } from '@/app/backend'
import { connection } from '@/app/lib/connection'
import { toListRequest, type ListQueryState, type ListResponse, type ListScope } from '@/app/composables/useListQuery'
import type { Filters, SortOrder } from '@/components/app/list-toolbar/types'
import { onBeforeUnmount, reactive, ref, shallowRef, watch } from 'vue'

/**
 * A server list for a phone (prototype lists: Refresh, one filter pill, cards, Show more). It speaks the API's list
 * contract (filters, params, search; the website's toListRequest) and keeps the rows loaded so far: `load()` reads the
 * first page, `more()` the next, `refresh()` starts again. Search and filters changes reload by themselves after a
 * short pause. Back from No connection reloads a list that never loaded. A failed read keeps what was shown.
 */
export interface PagedOptions<T> {
  perPage?: number
  sort: string
  order?: SortOrder
  /** A fixed parent filter (a task's notes: { task: [uuid] }). */
  scope?: () => ListScope | null
  /** Reads a page; the default is GET {endpoint}. Use it to keep an extra the list answers (tab counts). */
  fetcher?: (endpoint: string, query: Record<string, unknown>, signal: AbortSignal) => Promise<ListResponse<T> & { counts?: Record<string, number> }>
}

export function usePagedList<T>(endpoint: string, o: PagedOptions<T>) {
  const rows = shallowRef<T[]>([])
  const state = reactive<ListQueryState>({ page: 1, perPage: o.perPage ?? 20, sort: o.sort, order: o.order ?? 'desc', search: '', filters: {} as Filters })
  const loading = ref(true)
  const loadingMore = ref(false)
  const failed = ref(false)
  const total = ref(0)
  const lastPage = ref(1)
  const counts = ref<Record<string, number>>({})
  let ctl: AbortController | null = null
  let timer: ReturnType<typeof setTimeout> | undefined

  const fetchPage = (page: number, signal: AbortSignal) => {
    const query = toListRequest({ ...state, page }, o.scope?.() ?? {})
    return o.fetcher ? o.fetcher(endpoint, query, signal) : (backend().list<T>(endpoint, query, signal) as Promise<ListResponse<T> & { counts?: Record<string, number> }>)
  }

  async function load() {
    ctl?.abort()
    ctl = new AbortController()
    const mine = ctl
    loading.value = true
    failed.value = false
    try {
      const res = await fetchPage(1, mine.signal)
      if (mine.signal.aborted) return
      rows.value = res.data ?? []
      state.page = 1
      total.value = res.meta?.total ?? rows.value.length
      lastPage.value = res.meta?.last_page ?? 1
      counts.value = res.counts ?? counts.value
    } catch (e) {
      if ((e as { name?: string })?.name !== 'AbortError') failed.value = true
    } finally {
      if (ctl === mine) loading.value = false
    }
  }

  async function more() {
    if (loading.value || loadingMore.value || state.page >= lastPage.value) return
    loadingMore.value = true
    const next = state.page + 1
    try {
      const res = await fetchPage(next, (ctl ??= new AbortController()).signal)
      const seen = new Set(rows.value.map((r) => JSON.stringify(r)))
      rows.value = [...rows.value, ...(res.data ?? []).filter((r) => !seen.has(JSON.stringify(r)))]
      state.page = next
      lastPage.value = res.meta?.last_page ?? lastPage.value
    } catch {
      failed.value = true
    } finally {
      loadingMore.value = false
    }
  }

  const later = () => {
    clearTimeout(timer)
    timer = setTimeout(() => void load(), 300)
  }
  watch(() => [state.search, JSON.stringify(state.filters), state.sort, state.order], later)
  watch(() => connection.reloads, () => void load())
  onBeforeUnmount(() => {
    clearTimeout(timer)
    ctl?.abort()
  })

  return { rows, state, loading, loadingMore, failed, total, lastPage, counts, hasMore: () => state.page < lastPage.value, load, more, refresh: load }
}
