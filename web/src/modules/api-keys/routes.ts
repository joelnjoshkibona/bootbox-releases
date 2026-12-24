import type { RouteRecordRaw } from 'vue-router'

/** the API keys page, under /:org (the avatar menu opens it). */
export const routes: RouteRecordRaw[] = [
  {
    path: 'api-keys',
    name: 'api-keys',
    component: () => import('@/modules/api-keys/pages/ApiKeysPage.vue'),
    meta: { label: 'apiKeys.title' },
  },
]
