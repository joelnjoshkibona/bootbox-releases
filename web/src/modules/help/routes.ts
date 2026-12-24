import type { RouteRecordRaw } from 'vue-router'

/** Help and guides, under /:org: every signed-in user reads it (no permission). */
export const routes: RouteRecordRaw[] = [
  { path: 'help', name: 'help', component: () => import('@/modules/help/pages/HelpPage.vue'), meta: { label: 'help.title' } },
  { path: 'help/:id', name: 'help-article', component: () => import('@/modules/help/pages/HelpArticlePage.vue'), meta: { label: 'help.title' } },
]
