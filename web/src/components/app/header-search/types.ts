import { ref } from 'vue'
import type { RouteLocationRaw } from 'vue-router'

/*
 * Contextual search scope, registered per route as `meta.search` (the prototype's
 * SEARCH_SCOPE map):
 *   { path: '/forms', meta: { search: { mode: 'list', placeholder: 'headerSearch.scopes.forms.placeholder', label: '…', noun: '…' } } }
 * list   = filters this list in place through ?search= (the module's search filter)
 * parent = details pages: top matches of the parent module, Enter opens the filtered list
 * global = Dashboard only: GET /search?q= grouped results with See all
 * Strings may be i18n keys or plain text. A route without meta.search hides the box.
 */
export interface SearchScope {
  mode: 'list' | 'parent' | 'global'
  placeholder: string
  /** Chip on the right of the box: Forms, Users, Everything. */
  label: string
  /** Plural noun for the match count: forms, users. */
  noun?: string
  /** Singular noun (form, user); defaults to the plural without its trailing s. */
  nounOne?: string
  /** parent mode: the module key (as /search groups name it) and its list route. */
  parent?: string
  parentRoute?: string
}

export interface SearchItem {
  id: string | number
  title: string
  sub?: string
  /** Where the result opens. */
  to?: RouteLocationRaw
}

/** One module's group in GET /search?q= (top 5 each, permission- and location-scoped). */
export interface SearchGroup {
  key: string
  label: string
  icon: string
  /** The module's list route, for "See all in X". */
  route: string
  total: number
  items: SearchItem[]
}

export type SearchFetcher = (q: string, module: string | undefined, signal: AbortSignal) => Promise<SearchGroup[]>

/** List pages report how many rows match the search, for the dropdown summary (null = still filtering). */
export const searchListCount = ref<number | null>(null)
