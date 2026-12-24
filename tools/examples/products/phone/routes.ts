import type { RouteRecordRaw } from 'vue-router'

/** The Products module's pages under /:org. */
export const routes: RouteRecordRaw[] = [
  { path: 'products', name: 'products', component: () => import('@/modules/products/screens/ProductsPage.vue'), meta: { perm: 'Products.list', tab: true } },
  // one product's page
  { path: 'products/:uuid', name: 'products-record', component: () => import('@/modules/products/screens/ProductsDetailPage.vue'), meta: { perm: 'Products.view' } },
]
