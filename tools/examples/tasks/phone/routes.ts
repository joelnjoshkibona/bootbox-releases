import type { RouteRecordRaw } from 'vue-router'

/** The Tasks module's pages under /:org. */
export const routes: RouteRecordRaw[] = [
  { path: 'tasks', name: 'tasks', component: () => import('@/modules/tasks/screens/TasksPage.vue'), meta: { perm: 'Tasks.list', tab: true } },
  // one task's page
  { path: 'tasks/:uuid', name: 'tasks-record', component: () => import('@/modules/tasks/screens/TasksDetailPage.vue'), meta: { perm: 'Tasks.view' } },
]
