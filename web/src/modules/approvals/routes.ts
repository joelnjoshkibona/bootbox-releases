import type { RouteRecordRaw } from 'vue-router'

/** The Approvals module's pages, under /:org (the organization's frame). */
export const routes: RouteRecordRaw[] = [
  // approvals: the inbox, one request, the workflows and delegations; each wrapped in AccessGate.
  {
  path: 'approvals',
  name: 'approvals',
  component: () => import('@/modules/approvals/pages/ApprovalsRoute.vue'),
  meta: { label: 'requests.title', search: { mode: 'list', placeholder: 'requests.search.placeholder', label: 'requests.search.label', noun: 'requests.search.noun', nounOne: 'requests.search.nounOne' } },
  },
  {
  path: 'approvals/:uuid',
  name: 'request',
  component: () => import('@/modules/approvals/pages/RequestRoute.vue'),
  meta: { label: 'requests.title', search: { mode: 'parent', placeholder: 'requests.search.placeholder', label: 'requests.search.label', parent: 'approvals', parentRoute: 'approvals' } },
  },
  { path: 'approval-workflows', name: 'approval-workflows', component: () => import('@/modules/approvals/pages/RequestTypesRoute.vue'), meta: { label: 'workflows.title', search: { mode: 'list', placeholder: 'workflows.search.placeholder', label: 'workflows.search.label', noun: 'workflows.search.noun', nounOne: 'workflows.search.nounOne' } } },
  {
  path: 'delegations',
  name: 'delegations',
  component: () => import('@/modules/approvals/pages/DelegationsRoute.vue'),
  meta: { label: 'delegations.title', search: { mode: 'list', placeholder: 'delegations.search.placeholder', label: 'delegations.search.label', noun: 'delegations.search.noun', nounOne: 'delegations.search.nounOne' } },
  },
]
