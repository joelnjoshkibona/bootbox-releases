import type { RouteRecordRaw } from 'vue-router'

/** The ScheduledTasks module's pages, under /:org (the organization's frame). */
export const routes: RouteRecordRaw[] = [
  // ── end Queue (platform) ──
  // ── Scheduled tasks (platform): the scheduler's health, what runs next, and the run history; developer account only ──
  {
  path: 'scheduled-tasks',
  name: 'scheduled-tasks',
  component: () => import('@/modules/scheduled-tasks/pages/ScheduledTasksRoute.vue'),
  meta: { label: 'scheduledTasks.title', search: { mode: 'list', placeholder: 'scheduledTasks.search.placeholder', label: 'scheduledTasks.search.label', noun: 'scheduledTasks.search.noun', nounOne: 'scheduledTasks.search.nounOne' } },
  },
  {
  path: 'scheduled-tasks/:id',
  name: 'scheduled-run',
  component: () => import('@/modules/scheduled-tasks/pages/ScheduledRunRoute.vue'),
  meta: { label: 'scheduledTasks.details.title', search: { mode: 'parent', placeholder: 'scheduledTasks.search.placeholder', label: 'scheduledTasks.search.label', parent: 'scheduled-tasks', parentRoute: 'scheduled-tasks' } },
  },
]
