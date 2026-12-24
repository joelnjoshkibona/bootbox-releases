import type { RouteRecordRaw } from 'vue-router'

/** The phone's Settings pages under /:org. `meta.tab` shows the bottom bar; `meta.perm` is the permission the page needs. */
export const routes: RouteRecordRaw[] = [
  { path: 'settings', name: 'settings', component: () => import('@/modules/settings/screens/Settings.vue'), meta: { perm: 'Settings.list' } },
  { path: 'settings/notification-rules', name: 'notification-rules', component: () => import('@/modules/settings/screens/NotificationRules.vue'), meta: { perm: 'Notifications.manage' } },
  { path: 'settings/statuses', name: 'statuses', component: () => import('@/modules/settings/screens/Statuses.vue'), meta: { perm: 'Settings.list' } },
]
