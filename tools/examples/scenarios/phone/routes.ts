import type { RouteRecordRaw } from 'vue-router'

/** The Scenarios module's page under /:org: the user's own badge, opened from Profile. */
export const routes: RouteRecordRaw[] = [{ path: 'badge', name: 'scenarios-badge', component: () => import('@/modules/scenarios/screens/MyBadge.vue') }]
