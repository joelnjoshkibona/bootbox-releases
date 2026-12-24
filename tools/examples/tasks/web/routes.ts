import type { RouteRecordRaw } from 'vue-router'

/** The Tasks module's pages, under /:org. The sidebar link comes from the API module's module.json "menu". */
export const routes: RouteRecordRaw[] = [
  {
    path: 'tasks',
    name: 'tasks',
    component: () => import('@/modules/tasks/pages/TasksRoute.vue'),
    meta: { label: 'tasks.title', search: { mode: 'list', placeholder: 'tasks.search.placeholder', label: 'tasks.search.label', noun: 'tasks.search.noun', nounOne: 'tasks.search.nounOne' } },
  },
  {
    path: 'tasks/:uuid',
    name: 'tasks-detail',
    component: () => import('@/modules/tasks/pages/TasksDetailRoute.vue'),
    meta: { label: 'tasks.title', search: { mode: 'parent', placeholder: 'tasks.search.placeholder', label: 'tasks.search.label', parent: 'tasks', parentRoute: 'tasks' } },
  },
]
