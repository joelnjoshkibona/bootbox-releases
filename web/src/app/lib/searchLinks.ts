import type { RouteLocationRaw, Router } from 'vue-router'

/**
 * Where a global search result goes: its record page when the module has one (`<list>/<id>` resolves to a page of its
 * own), otherwise the module's list, searched for the result's title. Nothing lists which modules have record pages:
 * the router knows.
 */
export function searchResultTo(router: Router, listPath: string, item: { id: string | number; title: string }): RouteLocationRaw {
  const record = router.resolve(`${listPath}/${encodeURIComponent(String(item.id))}`)
  return record.matched.length && record.name !== 'not-found' ? record.fullPath : { path: listPath, query: { search: item.title } }
}
