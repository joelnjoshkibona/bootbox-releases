import type { RouteRecordRaw } from 'vue-router'

/** The Locations module's pages, under /:org (the organization's frame). */
export const routes: RouteRecordRaw[] = [
  // locations
  {
  path: 'locations',
  name: 'locations',
  component: () => import('@/modules/locations/pages/LocationsIndex.vue'),
  meta: { label: 'locations.curtain.list', search: { mode: 'list', placeholder: 'locations.search.placeholder', label: 'locations.search.label', noun: 'locations.search.noun', nounOne: 'locations.search.nounOne' } },
  },
  {
  path: 'locations/:uuid',
  name: 'location',
  component: () => import('@/modules/locations/pages/LocationShow.vue'),
  meta: { label: 'locations.curtain.show', search: { mode: 'parent', placeholder: 'locations.search.placeholder', label: 'locations.search.label', noun: 'locations.search.noun', nounOne: 'locations.search.nounOne', parent: 'locations', parentRoute: 'locations' } },
  },
]
