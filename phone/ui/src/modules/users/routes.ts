import type { RouteRecordRaw } from 'vue-router'

/** The phone's Users pages under /:org. `meta.tab` shows the bottom bar; `meta.perm` is the permission the page needs. */
export const routes: RouteRecordRaw[] = [
  { path: 'users', name: 'users', component: () => import('@/modules/users/screens/Users.vue'), meta: { perm: 'Users.list' } },
  { path: 'users/:uuid', name: 'user', component: () => import('@/modules/users/screens/UserPage.vue'), meta: { perm: 'Users.list' } },
]
