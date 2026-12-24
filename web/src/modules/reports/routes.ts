import type { RouteRecordRaw } from 'vue-router'

/** The Reports module's pages, under /:org (the organization's frame). */
export const routes: RouteRecordRaw[] = [
  {
    path: 'reports',
    name: 'reports',
    component: () => import('@/modules/reports/pages/ReportsRoute.vue'),
    meta: { label: 'reports.title', search: { mode: 'list', placeholder: 'reports.search.placeholder', label: 'reports.search.label', noun: 'reports.search.noun', nounOne: 'reports.search.nounOne' } },
  },
  {
    // My exports and reports (the avatar menu), the user's own runs.
    path: 'my-jobs',
    name: 'my-jobs',
    component: () => import('@/modules/reports/pages/MyRunsRoute.vue'),
    meta: { label: 'reports.mine.title' },
  },
  {
    // an export's page (a notification opens it). Before reports/:key so "runs" is never read as a report.
    path: 'reports/runs/:uuid',
    name: 'report-run',
    component: () => import('@/modules/reports/pages/ReportRunRoute.vue'),
    meta: { label: 'reports.title', search: { mode: 'parent', placeholder: 'reports.search.placeholder', label: 'reports.search.label', parent: 'reports', parentRoute: 'reports' } },
  },
  {
    path: 'reports/:key',
    name: 'report',
    component: () => import('@/modules/reports/pages/ReportRoute.vue'),
    meta: { label: 'reports.title', search: { mode: 'parent', placeholder: 'reports.search.placeholder', label: 'reports.search.label', parent: 'reports', parentRoute: 'reports' } },
  },
]
