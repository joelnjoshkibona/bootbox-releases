import type { RouteRecordRaw } from 'vue-router'

/** The Menus module's pages, under /:org (the organization's frame). */
export const routes: RouteRecordRaw[] = [
  { path: 'menus', name: 'menus', component: () => import('@/modules/menus/pages/MenusPage.vue'), meta: { label: 'menusPage.title' } },
]
