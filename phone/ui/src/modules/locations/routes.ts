import type { RouteRecordRaw } from 'vue-router'

/** The phone's Locations pages under /:org. `meta.perm` is the permission the page needs. */
export const routes: RouteRecordRaw[] = [
  { path: 'locations', name: 'locations', component: () => import('@/modules/locations/screens/LocationsPage.vue'), meta: { perm: 'Locations.list' } },
  { path: 'locations/:uuid', name: 'location', component: () => import('@/modules/locations/screens/LocationPage.vue'), meta: { perm: 'Locations.view' } },
]
