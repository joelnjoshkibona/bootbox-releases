import { defineModule } from '@/app/modules'

/** The Design system page: a development tool, only in dev builds. */
export default defineModule({
  key: 'Design',
  devOnly: true,
  rootRoutes: [{ path: '/design', name: 'design', component: () => import('@/modules/design/pages/DesignLayout.vue'), meta: { public: true, label: 'curtain.pages.design' } }],
})
