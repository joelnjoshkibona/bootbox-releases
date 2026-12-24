import type { RouteRecordRaw } from 'vue-router'

/** The phone's Notifications pages under /:org. `meta.tab` shows the bottom bar; `meta.perm` is the permission the page needs. */
export const routes: RouteRecordRaw[] = [
  { path: 'notifications', name: 'notifications', component: () => import('@/modules/notifications/screens/NotificationsFeed.vue'), meta: { tab: true } },
  { path: 'notification-settings', name: 'notification-settings', component: () => import('@/modules/notifications/screens/NotificationSettings.vue') },
]
