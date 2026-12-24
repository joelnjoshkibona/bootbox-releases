import { defineModule, type ModuleTab } from '@/app/modules'
import { routes } from './routes'

/** The location's tabs: a link can open any of them, in a record dialog, from any module. */
const tabs = [
  { key: 'overview', label: 'locations.tabs.overview' },
  { key: 'details', label: 'locations.tabs.details' },
  { key: 'users', label: 'locations.tabs.users' },
  { key: 'history', label: 'locations.tabs.history' },
] as const satisfies readonly ModuleTab[]

declare module '@/app/modules' {
  interface RecordTabMap {
    Locations: (typeof tabs)[number]['key']
  }
}

export default defineModule({
  key: 'Locations',
  routes,
  // a location link anywhere opens this details page in a record dialog.
  path: 'locations',
  label: 'locations.curtain.show',
  tabs,
  page: () => import('@/modules/locations/pages/LocationPage.vue'),
  // openForm('locations.create', { lock: { parent_id } }) and ?form=locations.create; the API names the fixable fields.
  forms: { create: { component: () => import('@/modules/locations/pages/NewLocationDialog.vue'), title: 'locations.new.title' } },
})
