import { defineModule } from '@/app/modules'

/*
 * The example product's larger changes, which take something of the platform away: drawing the Users list itself,
 * sending a signed-in user elsewhere, guarding a page, and leaving Media and Logs out. A product puts these in its
 * module.ts; here they are kept out of it so the example's other checks still see the whole platform, and its test
 * hands them to the loader as a module.ts would (tests/unit/exampleScenarios.spec.ts).
 */
export const replacements = defineModule({
  key: 'ScenariosReplacements',
  replaces: ['Media', 'Logs'],
  screens: { users: () => import('./pages/StaffListPage.vue') },
  // a user with no badge yet goes to their profile first
  afterSignIn: ({ user, openOrg }) => (user && openOrg && !(user as { badge_number?: string | null }).badge_number ? `/${openOrg}/profile` : null),
  // the old address of the gate list
  guards: [(to) => (to.params.org && to.path.endsWith('/gates') ? `/${String(to.params.org)}/locations` : undefined)],
})
