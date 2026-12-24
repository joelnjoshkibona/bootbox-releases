import type { RouteRecordRaw } from 'vue-router'

/** The Settings module's pages, under /:org (the organization's frame). */
export const routes: RouteRecordRaw[] = [
  { path: 'settings', name: 'settings', component: () => import('@/modules/settings/pages/SettingsPage.vue'), meta: { label: 'settingsPage.menu' } },
]
