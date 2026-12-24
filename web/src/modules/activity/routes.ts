import type { RouteRecordRaw } from 'vue-router'

/** The Activity module's pages, under /:org (the organization's frame). */
export const routes: RouteRecordRaw[] = [
  // ── end Scheduled tasks ──
  // ── Activity (organization): this organization's own activity log; Owner and Admin (ActivityLogs.list) ──
  {
  path: 'activity',
  name: 'activity',
  component: () => import('@/modules/activity/pages/ActivityRoute.vue'),
  meta: { label: 'activity.title', search: { mode: 'list', placeholder: 'activity.search.placeholder', label: 'activity.search.label', noun: 'activity.search.noun', nounOne: 'activity.search.nounOne' } },
  },
  {
  path: 'activity/:uuid',
  name: 'activity-entry',
  component: () => import('@/modules/activity/pages/ActivityEntryRoute.vue'),
  meta: { label: 'activity.details.breadcrumb', search: { mode: 'parent', placeholder: 'activity.search.placeholder', label: 'activity.search.label', parent: 'activity', parentRoute: 'activity' } },
  },
]
