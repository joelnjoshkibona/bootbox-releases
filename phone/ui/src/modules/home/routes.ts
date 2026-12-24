import type { RouteRecordRaw } from 'vue-router'

/** The phone's Dashboard pages under /:org. `meta.tab` shows the bottom bar; `meta.perm` is the permission the page needs. */
export const routes: RouteRecordRaw[] = [
  { path: '', name: 'home', component: () => import('@/modules/home/screens/HomePage.vue'), meta: { tab: true } },
]
