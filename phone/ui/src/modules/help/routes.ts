import type { RouteRecordRaw } from 'vue-router'

export const routes: RouteRecordRaw[] = [
  { path: 'help', name: 'help', component: () => import('@/modules/help/screens/HelpList.vue') },
  { path: 'help/:id', name: 'help-article', component: () => import('@/modules/help/screens/HelpArticle.vue') },
]
