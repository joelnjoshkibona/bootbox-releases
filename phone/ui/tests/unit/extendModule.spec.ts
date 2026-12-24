import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { declaredColumns, extendModule, profileRows, signInFields, slotFillers, withScreens } from '@/app/extensions'
import { defineModule } from '@/app/modules'
import { kitBackend } from '@/app/backend'
import { useAuthStore } from '@/app/stores/auth'

/* A module changes another module's phone screens by declaring it, as on the website: Users' row, Profile's rows, the
   sign-in form, named places and one screen drawn instead. And a sign-in method finishes on the phone. */
const none = { render: () => null }
const yes = () => true

describe('extendModule on the phone', () => {
  it('adds and hides a list row’s columns, for users with the permission', () => {
    type U = { name: string; badge?: string }
    const own = [{ key: 'contact', place: 'line' as const, text: (u: U) => u.name }, { key: 'seen', place: 'line' as const, text: () => 'today' }]
    const mods = [defineModule({ key: 'Badges', extends: [extendModule('Users', { list: { columns: { add: [{ key: 'badge', place: 'pill', text: (u: U) => u.badge }, { key: 'secret', place: 'pill', text: () => 's', perm: 'Badges.secret' }], hide: ['seen'] } } })] })]
    expect(declaredColumns('Users', own, mods, (p) => p !== 'Badges.secret').map((c) => c.key)).toEqual(['contact', 'badge'])
    expect(() => declaredColumns('Users', own, [defineModule({ key: 'X', extends: [extendModule('Users', { list: { columns: { add: [{ key: 'seen', place: 'line', text: () => '' }] } } })] })], yes)).toThrow(/already a column/)
  })

  it('adds Profile rows to a section and hides the platform’s by key', () => {
    const mods = [defineModule({ key: 'Badges', extends: [extendModule('Profile', { rows: { add: [{ key: 'card', section: 'account', icon: 'IdCard', title: 'badges.card', to: '/badges/me' }], hide: ['log', 'updates'] } })] })]
    const rows = profileRows(mods, yes)
    expect(rows.add.map((r) => [r.key, r.section])).toEqual([['card', 'account']])
    expect([...rows.hide]).toEqual(['log', 'updates'])
  })

  it('adds sign-in fields and fills named places in module order', () => {
    const mods = [
      defineModule({ key: 'Tills', extends: [extendModule('Auth', { signIn: { fields: { add: [{ key: 'till', component: none }] } } })], slots: { 'approvals.subject': { component: none, when: (p) => p.subject.kind === 'till' } } }),
      defineModule({ key: 'Other', slots: { 'approvals.subject': none } }),
    ]
    expect(signInFields(mods).map((f) => f.key)).toEqual(['till'])
    const fillers = slotFillers('approvals.subject', mods)
    expect(fillers.map((f) => f.from)).toEqual(['Tills', 'Other'])
    expect(fillers[0].when?.({ subject: { kind: 'task' } })).toBe(false)
  })

  it('draws one screen of another module instead, by its route name', () => {
    const mine = { render: () => 'mine' }
    const routes = [{ path: '/:org', component: none, children: [{ path: 'users', name: 'users', component: none }] }]
    expect(withScreens(routes, [defineModule({ key: 'Badges', screens: { users: mine } })])[0].children?.[0].component).toBe(mine)
    expect(() => withScreens(routes, [defineModule({ key: 'Badges', screens: { staff: mine } })])).toThrow(/no screen is named "staff"/)
  })
})

describe('a sign-in method on the phone', () => {
  let calls: { url: string; method: string; body: unknown }[] = []
  beforeEach(() => {
    setActivePinia(createPinia())
    calls = []
    vi.stubGlobal('fetch', vi.fn(async (url: string, init: RequestInit = {}) => {
      calls.push({ url, method: init.method ?? 'GET', body: typeof init.body === 'string' ? JSON.parse(init.body) : null })
      const data = url.includes('/auth/methods') ? [{ key: 'google', label: 'Google' }] : { next: 'done', token: 'tok-9', user: { uuid: 'u1', name: 'Omari', username: 'omari', email: null, phone: null }, open_org: 'kilima-retail' }
      return new Response(JSON.stringify({ status: true, data }), { status: 200, headers: { 'Content-Type': 'application/json' } })
    }))
  })
  afterEach(() => vi.unstubAllGlobals())

  it('asks for the methods offered to the phone, and swaps the code it came back with for a session', async () => {
    expect(await kitBackend.signInMethods!()).toEqual([{ key: 'google', label: 'Google' }])
    expect(calls[0].url).toContain('/auth/methods?from=phone')

    const auth = useAuthStore()
    expect(await auth.signInWith('google', 'one-time')).toBe('kilima-retail')
    expect(calls[1]).toMatchObject({ method: 'POST', body: { code: 'one-time' } })
    expect(calls[1].url).toContain('/auth/google/exchange')
    expect(auth.signedIn).toBe(true)
  })
})
