import type { RouteRecordRaw } from 'vue-router'

/** The Permissions module's page, under /:org (Users and access > Permissions). */
export const routes: RouteRecordRaw[] = [
  {
    path: 'permissions',
    name: 'permissions',
    component: () => import('@/modules/permissions/pages/PermissionsRoute.vue'),
    meta: { label: 'permissions.title', search: { mode: 'list', placeholder: 'permissions.search.placeholder', label: 'permissions.search.label', noun: 'permissions.search.noun', nounOne: 'permissions.search.nounOne' } },
  },
]
