import type { RouteRecordRaw } from 'vue-router'

/** The Roles module's pages, under /:org (the organization's frame). */
export const routes: RouteRecordRaw[] = [
  // roles: the list and the details page; each is wrapped in AccessGate so No access still applies.
  {
  path: 'roles',
  name: 'roles',
  component: () => import('@/modules/roles/pages/RolesRoute.vue'),
  meta: { label: 'roles.title', search: { mode: 'list', placeholder: 'roles.search.placeholder', label: 'roles.search.label', noun: 'roles.search.noun', nounOne: 'roles.search.nounOne' } },
  },
  {
  path: 'roles/:uuid',
  name: 'role',
  component: () => import('@/modules/roles/pages/RoleRoute.vue'),
  meta: { label: 'roles.title', search: { mode: 'parent', placeholder: 'roles.search.placeholder', label: 'roles.search.label', parent: 'roles', parentRoute: 'roles' } },
  },
]
