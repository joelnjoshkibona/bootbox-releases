import { defineModule, type ModuleTab } from '@/app/modules'
import { routes } from './routes'

/** The task note's tabs: a link can open any of them, in a record dialog, from any module. */
const tabs = [
  { key: 'overview', label: 'taskNotes.tabs.overview' },
  { key: 'history', label: 'taskNotes.tabs.history' },
] as const satisfies readonly ModuleTab[]

declare module '@/app/modules' {
  interface RecordTabMap {
    TaskNotes: (typeof tabs)[number]['key']
  }
}
declare module '@/app/modules' {
  interface RecordExtraTabMap {
    'Tasks.notes': true
  }
}

export default defineModule({
  key: 'TaskNotes',
  routes,
  // a link to a task note anywhere opens its details page in a record dialog.
  path: 'task-notes',
  label: 'taskNotes.record',
  tabs,
  page: () => import('@/modules/task-notes/pages/TaskNotesDetailPage.vue'),
  // openForm('task-notes.create', { prefill }) and ?form=task-notes.create open the form from anywhere.
  forms: { create: { component: () => import('@/modules/task-notes/pages/TaskNotesFormDialog.vue'), title: 'taskNotes.form.newTitle' } },
  extraTabs: [
    { on: 'Tasks.notes', label: 'taskNotes.tabOn.notes', permission: 'TaskNotes.list', child: { via: 'task_id', column: 'task' }, component: () => import('@/modules/task-notes/pages/TaskNotesPage.vue') },
  ],
})
