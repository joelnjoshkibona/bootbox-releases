import type { RouteRecordRaw } from 'vue-router'

/** The Users module's pages, under /:org (the organization's frame). */
export const routes: RouteRecordRaw[] = [
  // users
  {
  path: 'users',
  name: 'users',
  component: () => import('@/modules/users/pages/UsersPage.vue'),
  meta: { label: 'users.title', search: { mode: 'list', placeholder: 'users.search.placeholder', label: 'users.search.label', noun: 'users.search.noun', nounOne: 'users.search.nounOne' } },
  },
  {
  path: 'users/:uuid',
  name: 'user',
  component: () => import('@/modules/users/pages/UserRoute.vue'),
  meta: { label: 'users.title', search: { mode: 'parent', placeholder: 'users.search.placeholder', label: 'users.search.label', parent: 'users', parentRoute: 'users' } },
  },
]
