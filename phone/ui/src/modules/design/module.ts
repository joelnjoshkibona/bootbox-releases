import { defineModule } from '@/app/modules'

/**
 * The phone's Design page, the counterpart of the web's /design: the shell's pieces live, with the kit's demo data, so a
 * product sees what it can build with before it builds. Development and debug builds only (Profile › Design); a release
 * carries none of it.
 */
export default defineModule({
  key: 'Design',
  devOnly: true,
  routes: [{ path: 'design', name: 'design', component: () => import('@/modules/design/screens/DesignPage.vue') }],
})
