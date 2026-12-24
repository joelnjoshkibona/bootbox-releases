import type { RouteRecordRaw } from 'vue-router'

/** The Sync module's pages under /:org. */
export const routes: RouteRecordRaw[] = [
  { path: 'sync', name: 'sync', component: () => import('@/modules/sync/screens/SyncPage.vue') },
  { path: 'sync/conflict/:ulid', name: 'sync-conflict', component: () => import('@/modules/sync/screens/ConflictPage.vue') },
]
