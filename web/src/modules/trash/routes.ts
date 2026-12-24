import type { RouteRecordRaw } from 'vue-router'

/** The Trash module's page, under /:org (System > Content > Trash). */
export const routes: RouteRecordRaw[] = [
  {
    path: 'trash',
    name: 'trash',
    component: () => import('@/modules/trash/pages/TrashRoute.vue'),
    meta: { label: 'trash.title', search: { mode: 'list', placeholder: 'trash.search.placeholder', label: 'trash.search.label', noun: 'trash.search.noun', nounOne: 'trash.search.nounOne' } },
  },
]
