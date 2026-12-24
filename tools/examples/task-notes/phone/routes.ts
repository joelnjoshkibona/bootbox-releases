import type { RouteRecordRaw } from 'vue-router'

/** The TaskNotes module's pages under /:org. */
export const routes: RouteRecordRaw[] = [
  { path: 'task-notes', name: 'task-notes', component: () => import('@/modules/task-notes/screens/TaskNotesPage.vue'), meta: { perm: 'TaskNotes.list', tab: true } },
  // one task note's page
  { path: 'task-notes/:uuid', name: 'task-notes-record', component: () => import('@/modules/task-notes/screens/TaskNotesDetailPage.vue'), meta: { perm: 'TaskNotes.view' } },
]
