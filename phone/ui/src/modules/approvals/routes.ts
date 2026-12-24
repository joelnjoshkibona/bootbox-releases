import type { RouteRecordRaw } from 'vue-router'

/** The phone's Approvals pages under /:org. `meta.tab` shows the bottom bar; `meta.perm` is the permission the page needs. */
export const routes: RouteRecordRaw[] = [
  { path: 'approvals', name: 'approvals', component: () => import('@/modules/approvals/screens/WaitingPage.vue'), meta: { perm: 'Requests.list' } },
  // being asked needs no permission: the page shows what the user may do
  { path: 'delegations', name: 'delegations', component: () => import('@/modules/approvals/screens/DelegationsPage.vue') },
  { path: 'approvals/:uuid', name: 'request', component: () => import('@/modules/approvals/screens/RequestPage.vue'), meta: { perm: 'Requests.list' } },
]
