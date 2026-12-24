import type { RouteRecordRaw } from 'vue-router'

/** The TaskNotes module's pages, under /:org. The sidebar link comes from the API module's module.json "menu". */
export const routes: RouteRecordRaw[] = [
  {
    path: 'task-notes',
    name: 'task-notes',
    component: () => import('@/modules/task-notes/pages/TaskNotesRoute.vue'),
    meta: { label: 'taskNotes.title', search: { mode: 'list', placeholder: 'taskNotes.search.placeholder', label: 'taskNotes.search.label', noun: 'taskNotes.search.noun', nounOne: 'taskNotes.search.nounOne' } },
  },
  {
    path: 'task-notes/:uuid',
    name: 'task-notes-detail',
    component: () => import('@/modules/task-notes/pages/TaskNotesDetailRoute.vue'),
    meta: { label: 'taskNotes.title', search: { mode: 'parent', placeholder: 'taskNotes.search.placeholder', label: 'taskNotes.search.label', parent: 'task-notes', parentRoute: 'task-notes' } },
  },
]
