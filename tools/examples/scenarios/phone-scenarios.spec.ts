import { readFileSync } from 'node:fs'
import path from 'node:path'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { declaredColumns, profileRows, signInFields, withScreens } from '@/app/extensions'
import { i18n, languages, messages } from '@/app/i18n'
import { collectHomeCards, collectTabs, loadModules, modules, type ModuleDefinition } from '@/app/modules'
import { defineBackend, setBackend } from '@/app/backend'
import { replacements } from '@/modules/scenarios/replacements'

/*
 * The example product's changes to the phone app, one test for each change the audit of what products ask for found
 * (tools/examples/scenarios.json, "phone NN"), made from its own module alone. Installed by tools/examples/check.sh as
 * tests/unit/example-scenarios.spec.ts, beside the module (src/modules/scenarios).
 */
let tapped = ''
vi.mock('@/app/lib/native', async (orig) => {
  const real = await orig<typeof import('@/app/lib/native')>()
  return { ...real, nativeCall: vi.fn(async (method: string) => (method === 'Push.TakeLaunchLink' ? { link: tapped } : null)) }
})

const everyone = () => true
const keys = <T extends { key: string }>(list: readonly T[]) => list.map((x) => x.key)
const withReplacements = (): ModuleDefinition[] => loadModules(Object.fromEntries([...modules, replacements].map((m) => [`../modules/${m.key}/module.ts`, { default: m }])))

beforeEach(() => {
  setActivePinia(createPinia())
  i18n.global.locale.value = 'en'
})
afterEach(() => setBackend(null))

describe('the example product changes the phone app without editing it', () => {
  it('phone 01: its own sign-in method shows under the form and opens the system browser', async () => {
    const startSignIn = vi.fn(async () => undefined)
    setBackend(defineBackend({ signInMethods: async () => [{ key: 'example-id', label: 'Continue with the staff ID' }], startSignIn }))
    const SignInMethods = (await import('@/modules/auth/components/SignInMethods.vue')).default
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/login', component: { render: () => null } }] })
    await router.push('/login?redirect=/kilima-retail/users')
    const w = mount(SignInMethods, { global: { plugins: [i18n, router] } })
    await flushPromises()
    const button = w.find('button[data-method="example-id"]')
    expect(button.text()).toContain('Continue with the staff ID')
    await button.trigger('click')
    expect(startSignIn).toHaveBeenCalledWith('example-id', '/kilima-retail/users')
  })

  it('phone 02: a field on the sign-in form', () => {
    expect(keys(signInFields(modules))).toEqual(['gate'])
  })

  it("phone 03: records from a server that is not Bootbox's, in its own paths and page shape", async () => {
    const asked: string[] = []
    vi.stubGlobal('fetch', vi.fn(async (url: string, init: RequestInit = {}) => {
      asked.push(`${init.method ?? 'GET'} ${url}`)
      const body = url.includes('?page=') ? { items: [{ uuid: 'd-1', name: 'Arusha delivery' }], page: 1, pages: 3, size: 25, count: 61 } : { uuid: 'd-2', name: 'Moshi delivery' }
      return new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } })
    }))
    const { otherServer } = await import('@/modules/scenarios/otherServer')
    const { connected } = await import('@/app/data')
    setBackend(otherServer)
    const page = await connected.list<{ name: string }>('Deliveries')
    expect(page.data[0].name).toBe('Arusha delivery')
    expect(page.meta).toEqual({ current_page: 1, last_page: 3, per_page: 25, total: 61 })
    expect((await connected.save<{ uuid: string }>('Deliveries', { name: 'Moshi delivery' })).uuid).toBe('d-2')
    await connected.action('Deliveries', 'dispatch', 'd-2')
    expect(asked).toEqual(['GET https://erp.example/api/v2/deliveries?page=1&size=25', 'POST https://erp.example/api/v2/deliveries', 'POST https://erp.example/api/v2/deliveries/d-2:dispatch'])
    vi.unstubAllGlobals()
  })

  it('phone 04: a module of its own in the bottom bar', () => {
    expect(keys(collectTabs(modules))).toContain('tasks')
  })

  it('phone 05: a card on Home', () => {
    expect(keys(collectHomeCards())).toContain('scenarios.badge')
  })

  it('phone 06: Approvals left out, and nothing else', () => {
    const loaded = keys(withReplacements())
    expect(loaded).not.toContain('Approvals')
    expect(loaded.length).toBe(modules.length + 1 - 2)
  })

  it('phone 12: a notification tapped opens the page it names, and nothing outside the app', async () => {
    const { takeTappedLink } = await import('@/app/lib/push')
    tapped = '/kilima-retail/tasks/9b1d6f0e'
    expect(await takeTappedLink()).toBe('/kilima-retail/tasks/9b1d6f0e')
    tapped = 'https://elsewhere.test/'
    expect(await takeTappedLink()).toBe('')
  })

  it('phone 14: one English message in its own words, and a language the platform does not have', () => {
    expect(messages.en.users.subtitle).toBe('Everyone who signs in to {org}, with their badge and main role.')
    expect(languages.find((l) => l.code === 'pt')).toEqual({ code: 'pt', name: 'Português', intl: 'pt' })
    i18n.global.locale.value = 'pt'
    expect([i18n.global.t('users.title'), i18n.global.t('users.empty')]).toEqual(['Utilizadores', 'No users match.'])
  })

  it('phone 15: a Profile row of its own, and one of the platform’s hidden', () => {
    const rows = profileRows(modules, everyone)
    expect(rows.add.map((r) => [r.key, r.section, r.to])).toEqual([['myBadge', 'account', '/badge']])
    expect([...rows.hide]).toEqual(['log'])
  })

  it('phone 16: the Users row shows the badge as a pill and leaves out when the user was last seen', () => {
    const own = [
      { key: 'contact', place: 'line' as const, text: () => 'omari@kilima.test' },
      { key: 'seen', place: 'line' as const, text: () => 'Active today' },
      { key: 'role', place: 'pill' as const, text: () => 'Viewer' },
    ]
    const columns = declaredColumns('Users', own, modules, everyone)
    expect(columns.map((c) => [c.key, c.place])).toEqual([['contact', 'line'], ['role', 'pill'], ['badge', 'pill']])
    expect(columns[2].text({ badge_number: 'B-12' })).toBe('B-12')
  })

  it('phone 17: the Users screen drawn by the product, the rest kept', () => {
    const users = modules.find((m) => m.key === 'Users')!.routes!
    const swapped = withScreens(users, withReplacements())
    expect(swapped.find((r) => r.name === 'users')?.component).not.toBe(users.find((r) => r.name === 'users')?.component)
    expect(swapped.filter((r) => r.name !== 'users').map((r) => r.component)).toEqual(users.filter((r) => r.name !== 'users').map((r) => r.component))
  })

  it('phone 18: no updates when PhoneReleases is replaced', () => {
    expect(keys(modules)).toContain('PhoneReleases')
    expect(keys(withReplacements())).not.toContain('PhoneReleases')
  })

  it('phone 19: a release goes to its own server, signed with its own key, from settings alone', () => {
    const release = readFileSync(path.resolve(__dirname, '../../../scripts/release.sh'), 'utf8')
    for (const setting of ['.env.release', 'DEPLOY_TARGET', 'BOOTBOX_API_URL', 'BOOTBOX_SIGNING']) expect(release, setting).toContain(setting)
  })
})
