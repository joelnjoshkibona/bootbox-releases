import type { ComputedRef, Ref } from 'vue'

/*
 * The list contract ListToolbar and FiltersDialog consume: one object that is the server table,
 * its filters and its sort together (components_api.json "List toolbar · Filters": `list` is the
 * whole composable object, not decomposed props). useListQuery (server, URL-synced) and
 * useClientList (in-memory) both return it.
 */
export type FilterType = 'text' | 'number' | 'date' | 'boolean' | 'select' | 'select_paginated'
export type FilterOperator = 'contains' | 'eq' | 'neq' | 'begins' | 'ends' | 'gt' | 'gte' | 'lt' | 'lte' | 'between' | 'in' | 'nin' | 'null' | 'not_null'
export type FilterScalar = string | number
export type FilterValue = FilterScalar | FilterScalar[]

/** A filter option: `{ value, label }`, or the API's `{ id, name }` straight from filterFields. */
export interface FilterOption {
  value?: FilterScalar
  label?: string
  id?: FilterScalar
  name?: string
}

/** One entry of the list endpoint's `filterFields` (select ≤ 10 fixed values, else select_paginated). */
export interface FilterField {
  key: string
  label: string
  type: FilterType
  options?: FilterOption[]
  /** select_paginated: the module its API select searches (locations, users, forms…). */
  module?: string
  /** select_paginated: known labels for chips, keyed by value. */
  labels?: Record<string, string>
}

export interface ActiveFilter {
  operator: FilterOperator
  value: FilterValue
  /** Location filters: include the locations under the chosen ones. */
  below?: boolean
}

export type Filters = Record<string, ActiveFilter>

export interface SortOption {
  value: string
  label: string
}

export type SortOrder = 'asc' | 'desc'

export interface ListController {
  /** What the user's view and columns of this list are remembered by; left out, the noun. */
  key?: string
  /** The view a wider screen starts on (the fit table when left out); a phone starts on cards. */
  view?: 'full' | 'fit' | 'cards'
  /** A list of plain rows starts on compact rows, until the user chooses. */
  compact?: boolean
  /** Plural noun for copy: "Show only forms that match…". */
  noun: string
  fields: Readonly<Ref<FilterField[]>>
  sorts: Readonly<Ref<SortOption[]>>
  /** Applied filters (not the dialog draft). */
  filters: Readonly<Ref<Filters>>
  sort: Readonly<Ref<string>>
  order: Readonly<Ref<SortOrder>>
  /** The top-bar search for this module; shown as a removable chip. */
  search: Readonly<Ref<string>>
  loading: Readonly<Ref<boolean>>
  /** ms timestamp of the last successful load (Refresh tooltip). */
  updatedAt: Readonly<Ref<number>>
  activeCount: ComputedRef<number>
  refresh(): void
  setSort(sort: string, order?: SortOrder): void
  setFilter(key: string, filter: ActiveFilter | null): void
  /** Replace every filter at once: one request, back to page 1. */
  applyFilters(filters: Filters): void
  clearAll(): void
  clearSearch(): void
  /** Optional label lookup for select_paginated chips (falls back to field.labels, then the raw value). */
  labelFor?(field: FilterField, value: FilterScalar): string | undefined
}
