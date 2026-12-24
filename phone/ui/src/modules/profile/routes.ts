import type { RouteRecordRaw } from 'vue-router'

/** The phone's Profile pages under /:org. `meta.tab` shows the bottom bar; `meta.perm` is the permission the page needs. */
export const routes: RouteRecordRaw[] = [
  { path: 'profile', name: 'profile', component: () => import('@/modules/profile/screens/Profile.vue') },
]
