import { computed, ref, toValue, type MaybeRefOrGetter } from 'vue'
import { matchOne } from '@/components/app/list-toolbar/operators'
import type { FilterField, Filters, ListController, SortOption, SortOrder } from '@/components/app/list-toolbar/types'

/*
 * In-memory ListController (the prototype's useList): filters, sort and search applied to rows
 * the page already holds. Used by the Design page demo and small fixed lists; server lists use
 * useListQuery. Refresh only replays the loading state.
 */
export interface ClientSort<T> extends SortOption {
  get: (row: T) => string | number
}
export interface ClientField<T> extends FilterField {
  get: (row: T) => unknown
}

export interface UseClientListOptions<T> {
  noun: string
  rows: MaybeRefOrGetter<T[]>
  sorts: ClientSort<T>[]
  fields: ClientField<T>[]
  search?: (row: T, q: string) => boolean
  /** The top-bar search text, when the page has one. */
  query?: MaybeRefOrGetter<string>
  sort?: string
  order?: SortOrder
}

export function useClientList<T>(o: UseClientListOptions<T>) {
  const filters = ref<Filters>({})
  const sort = ref(o.sort ?? o.sorts[0]?.value ?? '')
  const order = ref<SortOrder>(o.order ?? 'asc')
  const loading = ref(false)
  const updatedAt = ref(Date.now())
  const localSearch = ref<string | null>(null)
  const search = computed(() => localSearch.value ?? toValue(o.query) ?? '')

  const rows = computed(() => {
    const q = search.value.trim().toLowerCase()
    let r = toValue(o.rows).filter((x) => (!q || !o.search || o.search(x, q)) && Object.entries(filters.value).every(([k, f]) => {
      const fd = o.fields.find((x) => x.key === k)
      return !fd || matchOne(fd.get(x), f)
    }))
    const sd = o.sorts.find((s) => s.value === sort.value)
    if (sd) {
      const dir = order.value === 'asc' ? 1 : -1
      r = [...r].sort((a, b) => {
        const A = sd.get(a)
        const B = sd.get(b)
        return (A > B ? 1 : A < B ? -1 : 0) * dir
      })
    }
    return r
  })

  function refresh() {
    if (loading.value) return
    loading.value = true
    setTimeout(() => {
      loading.value = false
      updatedAt.value = Date.now()
    }, 700)
  }

  const controller: ListController = {
    noun: o.noun,
    fields: computed(() => o.fields),
    sorts: computed(() => o.sorts),
    filters,
    sort,
    order,
    search,
    loading,
    updatedAt,
    activeCount: computed(() => Object.keys(filters.value).length),
    refresh,
    setSort: (s, dir) => {
      sort.value = s
      if (dir) order.value = dir
      refresh()
    },
    setFilter: (k, f) => {
      const next = { ...filters.value }
      if (f) next[k] = f
      else delete next[k]
      filters.value = next
      refresh()
    },
    applyFilters: (f) => {
      filters.value = { ...f }
      refresh()
    },
    clearAll: () => {
      filters.value = {}
      refresh()
    },
    clearSearch: () => {
      localSearch.value = ''
    },
  }
  return { ...controller, rows }
}
