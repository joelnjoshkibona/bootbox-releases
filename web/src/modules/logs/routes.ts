import type { RouteRecordRaw } from 'vue-router'

/** The Logs module's pages, under /:org (the organization's frame). */
export const routes: RouteRecordRaw[] = [
  // ── end Activity ──
  // Logs (platform): the developer account's Logs menu leaf (Logs.list) and the details of one error, request or activity entry.
  {
  path: 'logs',
  name: 'logs',
  component: () => import('@/modules/logs/pages/LogsRoute.vue'),
  meta: { label: 'logs.title', search: { mode: 'list', placeholder: 'logs.search.placeholder', label: 'logs.search.label', noun: 'logs.search.noun', nounOne: 'logs.search.nounOne' } },
  },
  {
  path: 'logs/errors/:uuid',
  name: 'log-error',
  component: () => import('@/modules/logs/pages/ErrorLogRoute.vue'),
  meta: { label: 'logs.details.label.error', search: { mode: 'parent', placeholder: 'logs.search.placeholder', label: 'logs.search.label', parent: 'logs', parentRoute: 'logs' } },
  },
  {
  path: 'logs/requests/:uuid',
  name: 'log-request',
  component: () => import('@/modules/logs/pages/RequestLogRoute.vue'),
  meta: { label: 'logs.details.label.request', search: { mode: 'parent', placeholder: 'logs.search.placeholder', label: 'logs.search.label', parent: 'logs', parentRoute: 'logs' } },
  },
  {
  path: 'logs/activity/:uuid',
  name: 'log-activity',
  component: () => import('@/modules/logs/pages/ActivityLogRoute.vue'),
  meta: { label: 'logs.details.label.activity', search: { mode: 'parent', placeholder: 'logs.search.placeholder', label: 'logs.search.label', parent: 'logs', parentRoute: 'logs' } },
  },
]
