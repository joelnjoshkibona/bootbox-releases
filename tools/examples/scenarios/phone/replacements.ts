import { defineModule } from '@/app/modules'

/*
 * The example product's larger changes on the phone, which take something of the platform away: its own Users
 * screen, no Approvals, and no updates. A product puts these in its module.ts; here they are kept out of it so the
 * example's other checks still see the whole platform, and its test hands them to the loader as a module.ts would.
 */
export const replacements = defineModule({
  key: 'ScenariosReplacements',
  replaces: ['Approvals', 'PhoneReleases'],
  screens: { users: () => import('./screens/StaffScreen.vue') },
})
