import type { RouteRecordRaw } from 'vue-router'

/** The Dashboard module's pages, under /:org (the organization's frame). */
export const routes: RouteRecordRaw[] = [
  {
  path: '',
  name: 'dashboard',
  component: () => import('@/modules/dashboard/pages/DashboardPage.vue'),
  meta: { label: 'curtain.pages.dashboard', search: { mode: 'global', placeholder: 'headerSearch.scopes.dashboard.placeholder', label: 'headerSearch.scopes.dashboard.label' } },
  },
]
