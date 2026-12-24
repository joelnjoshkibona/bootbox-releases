import type { RouteRecordRaw } from 'vue-router'

/** The Quotes module's pages, under /:org. The sidebar link comes from the API module's module.json "menu". */
export const routes: RouteRecordRaw[] = [
  {
    path: 'quotes',
    name: 'quotes',
    component: () => import('@/modules/quotes/pages/QuotesRoute.vue'),
    meta: { label: 'quotes.title', search: { mode: 'list', placeholder: 'quotes.search.placeholder', label: 'quotes.search.label', noun: 'quotes.search.noun', nounOne: 'quotes.search.nounOne' } },
  },
  {
    path: 'quotes/:uuid',
    name: 'quotes-detail',
    component: () => import('@/modules/quotes/pages/QuotesDetailRoute.vue'),
    meta: { label: 'quotes.title', search: { mode: 'parent', placeholder: 'quotes.search.placeholder', label: 'quotes.search.label', parent: 'quotes', parentRoute: 'quotes' } },
  },
]
