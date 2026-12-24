import type { RouteRecordRaw } from 'vue-router'

/** The phone's PhoneReleases pages under /:org. `meta.tab` shows the bottom bar; `meta.perm` is the permission the page needs. */
export const routes: RouteRecordRaw[] = [
  { path: 'update', name: 'app-update', component: () => import('@/modules/updates/screens/AppUpdate.vue') },
]
