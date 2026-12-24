import { defineAsyncComponent } from 'vue'
import { registerRelatedPanel } from '@/components/app/record-link'
import { defineModule, type ModuleTab } from '@/app/modules'
import { routes } from './routes'

/** A user's tabs: a link can open any of them, in a record dialog, from any module. */
const tabs = [
  { key: 'overview', label: 'users.tabs.overview' },
  { key: 'locations', label: 'users.tabs.locations' },
  { key: 'history', label: 'users.tabs.history' },
] as const satisfies readonly ModuleTab[]

declare module '@/app/modules' {
  interface RecordTabMap {
    Users: (typeof tabs)[number]['key']
  }
}

export default defineModule({
  key: 'Users',
  routes,
  // the Users preview for RecordLink
  setup: () => registerRelatedPanel('Users', defineAsyncComponent(() => import('@/modules/users/pages/UserPanel.vue'))),
  // a user link anywhere opens this record page in a record dialog.
  path: 'users',
  label: 'users.record',
  tabs,
  page: () => import('@/modules/users/pages/UserPage.vue'),
})
