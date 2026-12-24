import { defineModule } from '@/app/modules'
import { extendModule } from '@/app/extensions'
import { routes } from './routes'

/*
 * The example product's changes to the phone app's screens, all from this file: the Users row shows a badge and drops
 * when the user was last seen, Profile gets a My badge row, the sign-in form a Gate field, and Home a card.
 * Nothing in the platform is edited (tools/examples/scenarios.json).
 */
export default defineModule({
  key: 'Scenarios',
  routes,
  extends: [
    extendModule('Users', { list: { columns: { add: [{ key: 'badge', place: 'pill', tone: 'primary', text: (u) => u.badge_number }], hide: ['seen'] } } }),
    extendModule('Profile', { rows: { add: [{ key: 'myBadge', section: 'account', icon: 'IdCard', title: 'scenarios.myBadge', to: '/badge' }], hide: ['log'] } }),
    extendModule('Auth', { signIn: { fields: { add: [{ key: 'gate', component: () => import('./screens/GateField.vue') }] } } }),
  ],
  homeCards: [{ key: 'scenarios.badge', order: 150, component: () => import('./screens/BadgeCard.vue') }],
})
