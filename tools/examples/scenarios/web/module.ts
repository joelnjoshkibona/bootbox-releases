import { defineModule } from '@/app/modules'
import { extendModule } from '@/app/extensions'
import { toast } from '@/components/app/toast'
import { i18n } from '@/app/i18n'
import { scenariosApi } from './api'

type UserRow = { uuid: string; name: string; badge_number?: string | null }

/*
 * The example product's changes to the platform's screens, all from this file: Users gets a badge column, sort,
 * field, row action, tab and section; Locations a gate code; the sign-in form a Gate field and its own picture; the
 * shell an account menu item and a top-bar button; Settings a tab; Home a card; an approval request a summary of a
 * badge. Nothing in the platform is edited (tools/examples/scenarios.json lists each change and its check).
 */
const badge = { key: 'badge_number', label: 'scenarios.badge', view: (r: Record<string, unknown>) => r.badge_number as string | null, component: () => import('./pages/BadgeField.vue') }

export default defineModule({
  key: 'Scenarios',
  extends: [
    extendModule('Users', {
      list: {
        columns: { add: [{ key: 'badge', label: 'scenarios.badge', after: 'name', priority: 3, min: 90, fold: 'meta', sort: 'badge_number', text: (u: UserRow) => u.badge_number ?? '' }], hide: ['ids'] },
        sorts: { add: [{ value: 'badge_number', label: 'scenarios.sortByBadge' }] },
        actions: {
          add: [
            {
              key: 'idCard',
              label: 'scenarios.idCard.print',
              icon: 'IdCard',
              permission: 'Scenarios.printIdCard',
              shown: (u: UserRow) => !!u.badge_number,
              run: async (u: UserRow) => {
                const card = await scenariosApi.idCard(u.uuid)
                toast(i18n.global.t('scenarios.idCard.printed', { name: card.name, badge: card.badge_number ?? '' }), {}, 'IdCard')
              },
            },
          ],
        },
      },
      form: { fields: { add: [{ ...badge, after: 'contact' }] } },
      record: {
        tabs: { add: [{ key: 'idCard', label: 'scenarios.idCard.tab', permission: 'Scenarios.printIdCard', order: 50, component: () => import('./pages/IdCardTab.vue') }] },
        sections: { add: [{ key: 'badge', component: () => import('./pages/BadgeSection.vue'), after: 'profile' }], order: ['profile', 'badge', 'fields', 'access'] },
      },
    }),
    extendModule('Locations', {
      form: { fields: { add: [{ key: 'gate_code', label: 'scenarios.gateCode', after: 'phone', view: (r) => r.gate_code as string | null, component: () => import('./pages/GateCodeField.vue') }] } },
    }),
    extendModule('Auth', { signIn: { fields: { add: [{ key: 'gate', component: () => import('./pages/GateSignInField.vue') }] } } }),
    extendModule('Shell', {
      userMenu: { add: [{ key: 'myBadge', label: 'scenarios.myBadge', icon: 'IdCard', after: 'profile', to: '/settings?tab=scenarios' }] },
      header: { add: [{ key: 'gate', component: () => import('./pages/GateHeaderButton.vue') }] },
    }),
  ],
  slots: {
    'signIn.brand': () => import('./pages/SignInBrand.vue'),
    'approvals.subject': { component: () => import('./pages/BadgeRequestSummary.vue'), when: (p) => p.subject?.kind === 'Users' },
  },
  settingsTabs: [{ key: 'scenarios', label: 'scenarios.settingsTab', icon: 'IdCard', component: () => import('./pages/BadgeSettings.vue') }],
  dashboardWidgets: [{ key: 'scenarios.badges', order: 150, permission: 'Users.list', component: () => import('./pages/BadgesCard.vue') }],
})
