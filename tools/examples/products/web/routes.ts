import type { RouteRecordRaw } from 'vue-router'

/** The Products module's pages, under /:org. The sidebar link comes from the API module's module.json "menu". */
export const routes: RouteRecordRaw[] = [
  {
    path: 'products',
    name: 'products',
    component: () => import('@/modules/products/pages/ProductsRoute.vue'),
    meta: { label: 'products.title', search: { mode: 'list', placeholder: 'products.search.placeholder', label: 'products.search.label', noun: 'products.search.noun', nounOne: 'products.search.nounOne' } },
  },
  {
    path: 'products/:uuid',
    name: 'products-detail',
    component: () => import('@/modules/products/pages/ProductsDetailRoute.vue'),
    meta: { label: 'products.title', search: { mode: 'parent', placeholder: 'products.search.placeholder', label: 'products.search.label', parent: 'products', parentRoute: 'products' } },
  },
]
