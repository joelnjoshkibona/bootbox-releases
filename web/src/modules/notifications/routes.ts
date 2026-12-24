import type { RouteRecordRaw } from 'vue-router'

/** The Notifications module's pages, under /:org. Everyone reads their own notifications; no permission. */
export const routes: RouteRecordRaw[] = [
  { path: 'notifications', name: 'notifications', component: () => import('@/modules/notifications/pages/NotificationsRoute.vue'), meta: { label: 'notifications.title' } },
]
