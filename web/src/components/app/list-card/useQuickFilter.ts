import { computed, type WritableComputedRef } from 'vue'
import type { ListController } from '@/components/app/list-toolbar/types'

/**
 * Quick tabs kept in sync with the Filters dialog (FRONTEND_RULES "Toolbar"): the active tab is the `key` filter when
 * it is `in` one value, `all` when there is no `key` filter, and '' (no tab) when the filter says something else.
 * Picking a tab sets or removes only that filter (other filters stay), back to page 1, replacing the URL (a filter
 * change is not a history entry). Use with `<ListCard :tabs v-model:quick="quick">`.
 */
export function useQuickFilter(list: ListController, key: string, all = 'all'): WritableComputedRef<string> {
  return computed({
    get: () => {
      const f = list.filters.value[key]
      if (!f) return all
      return f.operator === 'in' && Array.isArray(f.value) && f.value.length === 1 ? String(f.value[0]) : ''
    },
    set: (v) => {
      const next = { ...list.filters.value }
      if (v === all || !v) delete next[key]
      else next[key] = { operator: 'in', value: [v] }
      list.applyFilters(next)
    },
  })
}
