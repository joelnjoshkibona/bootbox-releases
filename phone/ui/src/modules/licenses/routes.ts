import type { RouteRecordRaw } from 'vue-router'

export const routes: RouteRecordRaw[] = [{ path: 'licenses', name: 'licenses', component: () => import('@/modules/licenses/screens/Licenses.vue') }]
