import { defineModule, type ModuleTab } from '@/app/modules'
import { routes } from './routes'

/** The product's tabs: a link can open any of them, in a record dialog, from any module. */
const tabs = [
  { key: 'overview', label: 'products.tabs.overview' },
  { key: 'history', label: 'products.tabs.history' },
] as const satisfies readonly ModuleTab[]

declare module '@/app/modules' {
  interface RecordTabMap {
    Products: (typeof tabs)[number]['key']
  }
}

export default defineModule({
  key: 'Products',
  routes,
  // a link to a product anywhere opens its details page in a record dialog.
  path: 'products',
  label: 'products.record',
  tabs,
  page: () => import('@/modules/products/pages/ProductsDetailPage.vue'),
  // openForm('products.create', { prefill }) and ?form=products.create open the form from anywhere.
  forms: { create: { component: () => import('@/modules/products/pages/ProductsFormDialog.vue'), title: 'products.form.newTitle' } },
})
