import type { RouteRecordRaw } from 'vue-router'

export const routes: RouteRecordRaw[] = [{ path: 'background-health', name: 'background-health', component: () => import('@/modules/health/screens/BackgroundHealth.vue') }]
