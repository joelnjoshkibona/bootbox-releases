import type { RouteRecordRaw } from 'vue-router'

/** The Media module's pages, under /:org (the organization's frame). */
export const routes: RouteRecordRaw[] = [
  // platform: Media, Settings, Menu Management
  { path: 'media', name: 'media', component: () => import('@/modules/media/pages/MediaPage.vue'), meta: { label: 'mediaPage.title', search: { mode: 'list', placeholder: 'mediaPage.searchPlaceholder', label: 'mediaPage.searchLabel', noun: 'files', nounOne: 'file' } } },
]
