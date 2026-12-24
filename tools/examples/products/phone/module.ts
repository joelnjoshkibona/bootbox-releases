import { defineModule } from '@/app/modules'
import { routes } from './routes'

const icon = 'Package'

/** Products on the phone: a list and a form, through the data layer, so it works in every data mode. */
export default defineModule({
  key: 'Products',
  routes,
  menu: [{ key: 'products', title: 'products.title', icon, path: '/products', perm: 'Products.list' }],
  // a place in the bottom bar (at most three across modules, by order); remove it if the module is not an everyday screen
  tabs: [{ key: 'products', title: 'products.title', icon, path: '/products', perm: 'Products.list', order: 3 }],
  // what the round + in the bottom bar adds: the page opens its form on ?new=1
  quickAdd: [{ key: 'products', title: 'products.new', icon: 'Plus', path: '/products', perm: 'Products.create' }],
  // its record actions (module.json's keys), on its record page
  actions: {},
  // its form, opened with settings by any screen or a link: openForm('products.create', { lock: { … } }); `fixable` names the
  // fields that may be locked or hidden and the module each one names (the API's form_context names the same)
  forms: { create: { component: () => import('./screens/ProductsSheet.vue'), title: 'products.new', fixable: {} } },
  // this module as a tab on a parent's record page
  tabOn: {},
})
