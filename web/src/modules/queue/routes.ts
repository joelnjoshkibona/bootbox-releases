import type { RouteRecordRaw } from 'vue-router'

/** The Queue module's pages, under /:org (the organization's frame). */
export const routes: RouteRecordRaw[] = [
  // Queue (platform): the background jobs of the whole platform and one run's page (behind QueueManager.list through the menu leaf)
  {
  path: 'queue',
  name: 'queue',
  component: () => import('@/modules/queue/pages/QueueRoute.vue'),
  meta: { label: 'queue.title', search: { mode: 'list', placeholder: 'queue.search.placeholder', label: 'queue.search.label', noun: 'queue.search.noun', nounOne: 'queue.search.nounOne' } },
  },
  {
  path: 'queue/:uuid',
  name: 'queue-run',
  component: () => import('@/modules/queue/pages/QueueRunRoute.vue'),
  meta: { label: 'queue.details.title', search: { mode: 'parent', placeholder: 'queue.search.placeholder', label: 'queue.search.label', parent: 'queue', parentRoute: 'queue' } },
  },
]
