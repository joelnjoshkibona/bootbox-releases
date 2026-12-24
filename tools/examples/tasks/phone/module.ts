import { defineModule } from '@/app/modules'
import { routes } from './routes'

const icon = 'ListChecks'

/** Tasks on the phone: a list and a form, through the data layer, so it works in every data mode. */
export default defineModule({
  key: 'Tasks',
  routes,
  menu: [{ key: 'tasks', title: 'tasks.title', icon, path: '/tasks', perm: 'Tasks.list' }],
  // a place in the bottom bar (at most three across modules, by order); remove it if the module is not an everyday screen
  tabs: [{ key: 'tasks', title: 'tasks.title', icon, path: '/tasks', perm: 'Tasks.list', order: 1 }],
  // what the round + in the bottom bar adds: the page opens its form on ?new=1
  quickAdd: [{ key: 'tasks', title: 'tasks.new', icon: 'Plus', path: '/tasks', perm: 'Tasks.create' }],
  // its record actions (module.json's keys), on its record page
  actions: {
    close: { label: 'Close', label_sw: 'Funga', icon: 'CircleCheck', button: 'header', confirm: true, approval: true, status: 'done', from: ['open', 'doing', 'blocked'] },
    reopen: { label: 'Reopen', label_sw: 'Fungua tena', icon: 'RotateCcw', button: 'more', confirm: true, reverses: 'close', from: ['done'] },
    reassign: { label: 'Reassign', label_sw: 'Kabidhi upya', icon: 'UserRoundCog', button: 'more', fields: [{ key: 'assignee_id', kind: 'record', label: 'Assignee', label_sw: 'Mhusika', module: 'Users' }] },
  },
  // its form, opened with settings by any screen or a link: openForm('tasks.create', { lock: { … } }); `fixable` names the
  // fields that may be locked or hidden and the module each one names (the API's form_context names the same)
  forms: { create: { component: () => import('./screens/TasksSheet.vue'), title: 'tasks.new', fixable: { location_id: 'Locations', assignee_id: 'Users' } } },
  // this module as a tab on a parent's record page
  tabOn: {},
})
