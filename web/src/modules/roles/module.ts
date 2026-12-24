import { defineModule, type ModuleTab } from '@/app/modules'
import { routes } from './routes'

/** The role's tabs: a link can open any of them, in a record dialog, from any module. */
const tabs = [
  { key: 'overview', label: 'roles.tabsDetail.overview' },
  { key: 'perms', label: 'roles.tabsDetail.perms' },
  { key: 'menus', label: 'roles.tabsDetail.menus' },
  { key: 'users', label: 'roles.tabsDetail.users' },
  { key: 'history', label: 'roles.tabsDetail.history' },
] as const satisfies readonly ModuleTab[]

declare module '@/app/modules' {
  interface RecordTabMap {
    Roles: (typeof tabs)[number]['key']
  }
}

export default defineModule({
  key: 'Roles',
  routes,
  // a role link anywhere opens this details page in a record dialog.
  path: 'roles',
  label: 'roles.record',
  tabs,
  page: () => import('@/modules/roles/pages/RolePage.vue'),
  // openForm('roles.create', { prefill: { name } }) and ?form=roles.create.
  forms: { create: { component: () => import('@/modules/roles/pages/NewRoleDialog.vue'), title: 'roles.new_dialog.title' } },
})
