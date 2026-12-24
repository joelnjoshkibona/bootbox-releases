import { defineModule, type ModuleTab } from '@/app/modules'
import { routes } from './routes'

/** The task's tabs: a link can open any of them, in a record dialog, from any module. */
const tabs = [
  { key: 'overview', label: 'tasks.tabs.overview' },
  { key: 'history', label: 'tasks.tabs.history' },
] as const satisfies readonly ModuleTab[]

declare module '@/app/modules' {
  interface RecordTabMap {
    Tasks: (typeof tabs)[number]['key']
  }
}

export default defineModule({
  key: 'Tasks',
  routes,
  // a link to a task anywhere opens its details page in a record dialog.
  path: 'tasks',
  label: 'tasks.record',
  tabs,
  page: () => import('@/modules/tasks/pages/TasksDetailPage.vue'),
  // openForm('tasks.create', { prefill }) and ?form=tasks.create open the form from anywhere.
  forms: { create: { component: () => import('@/modules/tasks/pages/TasksFormDialog.vue'), title: 'tasks.form.newTitle' } },
  actions: [
    { key: 'close', label: 'tasks.actions.close.label', done: 'tasks.actions.close.done', effect: 'tasks.actions.close.effect', icon: 'CircleCheck', button: 'header', confirm: true, bulk: true, approval: true, from: { workflow: 'task', column: 'task_status_id', codes: ['open', 'doing', 'blocked'] } },
    { key: 'reopen', label: 'tasks.actions.reopen.label', done: 'tasks.actions.reopen.done', effect: 'tasks.actions.reopen.effect', icon: 'RotateCcw', button: 'more', confirm: true, from: { workflow: 'task', column: 'task_status_id', codes: ['done'] } },
    { key: 'reassign', label: 'tasks.actions.reassign.label', icon: 'UserRoundCog', button: 'more', component: () => import('@/modules/tasks/pages/TasksReassignDialog.vue') },
  ],
})
