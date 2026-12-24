import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter, type RouteLocationNormalized } from 'vue-router'
import { declaredList, declaredSections, shellHeader, shellPlace, signInFields, slotFillers } from '@/app/extensions'
import { i18n, languages, messages } from '@/app/i18n'
import { collectDashboardWidgets, collectExtraFields, collectSettingsTabs, loadModules, modules, withScreens, type ModuleDefinition } from '@/app/modules'
import { extraTabsOf } from '@/app/recordModules'
import { replacements } from '../replacements'

/*
 * The example product's changes to the web app's screens, one test for each change the audit of what products ask
 * for found (tools/examples/scenarios.json, "web NN"), made from this module alone. Its declarations are read here the
 * way the platform's screens read them.
 */
let methods: { key: string; label: string }[] = []
vi.mock('@/app/lib/api', async (orig) => {
  const real = await orig<typeof import('@/app/lib/api')>()
  return { ...real, api: vi.fn(async (path: string) => (path === '/auth/methods' ? { data: methods } : { data: {} })) }
})

const everyone = { can: () => true, feature: () => true }
const t = (key: string) => key
const keys = <T extends { key: string }>(list: readonly T[]) => list.map((x) => x.key)

beforeEach(() => {
  setActivePinia(createPinia())
  methods = []
  i18n.global.locale.value = 'en'
})

describe('the example product changes the web app without editing it', () => {
  it('web 01: its own sign-in method shows under the form and starts at the API', async () => {
    const SignInMethods = (await import('@/modules/auth/pages/SignInMethods.vue')).default
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/login', component: { render: () => null } }] })
    await router.push('/login')
    methods = [{ key: 'example-id', label: 'Continue with the staff ID' }]
    const assign = vi.fn()
    vi.stubGlobal('location', { ...window.location, assign })
    const w = mount(SignInMethods, { global: { plugins: [i18n, router] } })
    await flushPromises()
    const button = w.find('button[data-method="example-id"]')
    expect(button.text()).toContain('Continue with the staff ID')
    await button.trigger('click')
    expect(assign).toHaveBeenCalledWith(expect.stringContaining('/api/auth/example-id/redirect'))
    vi.unstubAllGlobals()
  })

  it('web 02: a field on the sign-in form', () => {
    expect(keys(signInFields(modules))).toContain('gate')
  })

  it('web 03: the sign-in screen’s picture side is its own', () => {
    expect(slotFillers('signIn.brand', modules).map((f) => f.from)).toEqual(['Scenarios'])
  })

  it('web 04: a field on the user forms, after the contact', () => {
    const badge = collectExtraFields('Users').find((f) => f.key === 'badge_number')
    expect(badge?.after).toBe('contact')
    expect(badge?.view({ badge_number: 'B-104' })).toBe('B-104')
  })

  const users = () =>
    declaredList(
      'Users',
      {
        columns: ['name', 'ids', 'twofa', 'loc', 'active', 'role'].map((key, i) => ({ key, label: key, priority: i + 1, text: () => '' })),
        sorts: [{ value: 'name', label: 'Name' }],
        actions: [{ key: 'viewAs', label: 'users.viewAs', icon: 'Eye', run: () => undefined }],
      },
      modules,
      { can: (p) => p !== 'Scenarios.printIdCard' || allowed, feature: () => true },
      t,
    )
  let allowed = true

  it('web 05: a column on the Users list, after the name', () => {
    expect(keys(users().columns).slice(0, 2)).toEqual(['name', 'badge'])
  })

  it('web 06: a row action on the Users list, for users with its permission', () => {
    allowed = true
    expect(keys(users().actions)).toEqual(['viewAs', 'idCard'])
    allowed = false
    expect(keys(users().actions)).toEqual(['viewAs'])
    allowed = true
    const idCard = users().actions.find((a) => a.key === 'idCard')!
    expect([idCard.shown?.({ badge_number: 'B-1' }), idCard.shown?.({ badge_number: null })]).toEqual([true, false])
  })

  it('web 07: a tab on a user’s page', () => {
    expect(extraTabsOf('Users').map((x) => x.key)).toContain('idCard')
  })

  it('web 08: the Users list sorts by its field', () => {
    expect(users().sorts.map((s) => s.value)).toEqual(['name', 'badge_number'])
  })

  it('web 10: a field on the location form, after the phone', () => {
    expect(collectExtraFields('Locations').find((f) => f.key === 'gate_code')?.after).toBe('phone')
  })

  it('web 11: a Settings tab', () => {
    expect(collectSettingsTabs().map((x) => x.key)).toContain('scenarios')
  })

  it('web 13: a summary on an approval request about a user, and on no other', () => {
    const [summary] = slotFillers('approvals.subject', modules).filter((f) => f.from === 'Scenarios')
    expect(summary.when?.({ subject: { kind: 'Users', label: 'Omari' } })).toBe(true)
    expect(summary.when?.({ subject: { kind: 'Tasks', label: 'Count the stock' } })).toBe(false)
  })

  it('web 14: a card on Home', () => {
    expect(collectDashboardWidgets().map((w) => w.key)).toContain('scenarios.badges')
  })

  it('web 18: an account menu item and a top-bar button', () => {
    expect(keys(shellPlace('userMenu', modules, everyone).add)).toEqual(['myBadge'])
    expect(keys(shellHeader(modules, everyone))).toEqual(['gate'])
  })

  it('web 20: one English message in its own words, and a language the platform does not have', () => {
    expect(messages.en.users.subtitle).toBe('Everyone who signs in to {org}, with their badge and main role.')
    expect(languages.map((l) => l.code)).toContain('pt')
    expect(messages.pt.users.title).toBe('Utilizadores')
    expect(messages.pt.users.invite).toBe('Convidar')
    i18n.global.locale.value = 'pt'
    expect([i18n.global.t('users.title'), i18n.global.t('users.empty')]).toEqual(['Utilizadores', 'No users match.']) // what it leaves out shows in English
  })

  it('web 21: a column of the Users list hidden', () => {
    expect(keys(users().columns)).not.toContain('ids')
  })

  it('web 22: a user’s page sections in its own order, with one of its own', () => {
    expect(keys(declaredSections('Users', ['profile', 'access', 'fields'], modules, everyone))).toEqual(['profile', 'badge', 'fields', 'access'])
  })

  const withReplacements = (): ModuleDefinition[] => loadModules(Object.fromEntries([...modules, replacements].map((m) => [`../modules/${m.key}/module.ts`, { default: m }])))

  it('web 23: the Users list drawn by the product, the rest of Users kept', () => {
    const userRoutes = modules.find((m) => m.key === 'Users')!.routes!
    const swapped = withScreens(userRoutes, withReplacements())
    expect(swapped.find((r) => r.name === 'users')?.component).not.toBe(userRoutes.find((r) => r.name === 'users')?.component)
    expect(swapped.find((r) => r.name === 'user')?.component).toBe(userRoutes.find((r) => r.name === 'user')?.component)
  })

  it('web 24: a user sent elsewhere after signing in, and a guard on an address', () => {
    expect(replacements.afterSignIn?.({ user: { badge_number: null } as never, openOrg: 'kilima-retail' })).toBe('/kilima-retail/profile')
    expect(replacements.afterSignIn?.({ user: { badge_number: 'B-1' } as never, openOrg: 'kilima-retail' })).toBeNull()
    const guard = replacements.guards![0] as (to: RouteLocationNormalized) => unknown
    expect(guard({ params: { org: 'kilima-retail' }, path: '/kilima-retail/gates' } as unknown as RouteLocationNormalized)).toBe('/kilima-retail/locations')
    expect(guard({ params: { org: 'kilima-retail' }, path: '/kilima-retail/users' } as unknown as RouteLocationNormalized)).toBeUndefined()
  })

  it('web 25: Media and Logs left out, and nothing else', () => {
    const loaded = keys(withReplacements())
    expect(loaded).not.toContain('Media')
    expect(loaded).not.toContain('Logs')
    expect(loaded.length).toBe(modules.length + 1 - 2)
  })
})
