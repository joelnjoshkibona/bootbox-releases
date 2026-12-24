import { defineModule } from '@/app/modules'
import { routes } from './routes'

const icon = 'StickyNote'

/** TaskNotes on the phone: a list and a form, through the data layer, so it works in every data mode. */
export default defineModule({
  key: 'TaskNotes',
  routes,
  menu: [{ key: 'taskNotes', title: 'taskNotes.title', icon, path: '/task-notes', perm: 'TaskNotes.list' }],
  // a place in the bottom bar (at most three across modules, by order); remove it if the module is not an everyday screen
  tabs: [],
  // what the round + in the bottom bar adds: the page opens its form on ?new=1
  quickAdd: [{ key: 'task-notes', title: 'taskNotes.new', icon: 'Plus', path: '/task-notes', perm: 'TaskNotes.create' }],
  // its record actions (module.json's keys), on its record page
  actions: {},
  // its form, opened with settings by any screen or a link: openForm('task-notes.create', { lock: { … } }); `fixable` names the
  // fields that may be locked or hidden and the module each one names (the API's form_context names the same)
  forms: { create: { component: () => import('./screens/TaskNotesSheet.vue'), title: 'taskNotes.new', fixable: {} } },
  // this module as a tab on a parent's record page
  tabOn: {
    Tasks: { key: 'notes', via: 'task_id', tab: 'Notes', tab_sw: 'Maelezo', labelColumn: 'title', path: '/task-notes', sheet: () => import('./screens/TaskNotesSheet.vue') },
  },
})
