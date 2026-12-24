import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { useRoute, useRouter, type LocationQueryRaw } from 'vue-router'
import { LIST_PARAMS } from '@/app/composables/useListQuery'

/*
 * Details-page tab state in ?tab= (FRONTEND_RULES "Tabs"): never nested routes, so switching a
 * tab does not refetch the header, and a link carries its tab. Unknown or missing tabs fall back
 * to the first (Overview). A tab change is a new history entry (FRONTEND_RULES "Tabs that show
 * records"): Back returns to the previous tab. The address then belongs to the new tab, so the old
 * tab's list state (page, per_page, sort, order, q, f[…]) is dropped; other params (?back=, ?search=) are kept.
 */
export function useTabQuery(keys: MaybeRefOrGetter<string[]>, param = 'tab') {
  const route = useRoute()
  const router = useRouter()
  return computed<string>({
    get: () => {
      const list = toValue(keys)
      const v = route.query[param]
      return typeof v === 'string' && list.includes(v) ? v : (list[0] ?? '')
    },
    set: (v) => {
      const list = toValue(keys)
      const cur = typeof route.query[param] === 'string' && list.includes(route.query[param] as string) ? route.query[param] : list[0]
      if ((v || list[0]) === cur) return
      const query: LocationQueryRaw = {}
      for (const [k, x] of Object.entries(route.query)) if (k !== param && !LIST_PARAMS.test(k)) query[k] = x
      if (v && v !== list[0]) query[param] = v
      void router.push({ query })
    },
  })
}

/** Back target for a details page: ?back= when present, else the module list (never browser history). */
export function backTarget(query: Record<string, unknown>, listRoute: string): string {
  const b = query.back
  return typeof b === 'string' && b.startsWith('/') && !b.startsWith('//') ? b : listRoute
}
