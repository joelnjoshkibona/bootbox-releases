import type { RouteRecordRaw } from 'vue-router'

/** The Quotes module's pages under /:org. */
export const routes: RouteRecordRaw[] = [
  { path: 'quotes', name: 'quotes', component: () => import('@/modules/quotes/screens/QuotesPage.vue'), meta: { perm: 'Quotes.list', tab: true } },
  // one quote's page
  { path: 'quotes/:uuid', name: 'quotes-record', component: () => import('@/modules/quotes/screens/QuotesDetailPage.vue'), meta: { perm: 'Quotes.view' } },
]
