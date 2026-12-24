import { describe, expect, it } from 'vitest'
import { extendModule, shellHeader, shellPlace, signInFields, slotFillers } from '@/app/extensions'
import { afterSignIn, defineModule, withScreens } from '@/app/modules'
import { withProductWords } from '@/app/i18n/words'

/* What a module changes in the shell without editing it: menu and footer items, top-bar items, named places, sign-in
   fields, one page drawn instead, where a sign-in goes, and a language of its own. */
const none = { render: () => null }
const everyone = { can: () => true, feature: () => true }

describe('the shell, by declaration', () => {
  it('adds and hides account menu and footer items, for the users who may see them', () => {
    const mods = [
      defineModule({ key: 'Badges', extends: [extendModule('Shell', { userMenu: { add: [{ key: 'card', label: 'badges.card', icon: 'IdCard', to: '/badges/me' }, { key: 'secret', label: 's', icon: 'Lock', permission: 'Badges.secret' }], hide: ['drafts'] }, footer: { hide: ['help'] }, header: { add: [{ key: 'clock', component: none }] } })] }),
    ]
    const menu = shellPlace('userMenu', mods, { can: () => false, feature: () => true })
    expect(menu.add.map((i) => i.key)).toEqual(['card'])
    expect(menu.hide).toEqual(['drafts'])
    expect(shellPlace('footer', mods, everyone).hide).toEqual(['help'])
    expect(shellHeader(mods, everyone).map((h) => h.key)).toEqual(['clock'])
  })

  it('fills a named place from every module, in module order, with an optional condition', () => {
    const when = (p: Record<string, unknown>) => p.kind === 'task'
    const mods = [defineModule({ key: 'A', slots: { 'approvals.subject': { component: none, when } } }), defineModule({ key: 'B', slots: { 'approvals.subject': [none], 'signIn.brand': none } })]
    const fillers = slotFillers('approvals.subject', mods)
    expect(fillers.map((f) => f.from)).toEqual(['A', 'B'])
    expect(fillers[0].when?.({ kind: 'task' })).toBe(true)
    expect(slotFillers('record.header', mods)).toEqual([])
  })

  it('adds fields to the sign-in form', () => {
    const mods = [defineModule({ key: 'Tills', extends: [extendModule('Auth', { signIn: { fields: { add: [{ key: 'till', component: none }] } } })] })]
    expect(signInFields(mods).map((f) => f.key)).toEqual(['till'])
  })

  it('draws one page of another module instead, by its route name, and fails on a name no route has', () => {
    const mine = { render: () => 'mine' }
    const routes = [{ path: '/:org', component: none, children: [{ path: 'users', name: 'users', component: none }, { path: 'roles', name: 'roles', component: none }] }]
    const out = withScreens(routes, [defineModule({ key: 'Badges', screens: { users: mine } })])
    expect(out[0].children?.[0].component).toBe(mine)
    expect(out[0].children?.[1].component).toBe(none)
    expect(() => withScreens(routes, [defineModule({ key: 'Badges', screens: { members: mine } })])).toThrow(/no page is named "members"/)
    expect(() => withScreens(routes, [defineModule({ key: 'A', screens: { users: mine } }), defineModule({ key: 'B', screens: { users: mine } })])).toThrow(/already drawn by A/)
  })

  it('sends a finished sign-in where the first module says, else nowhere', () => {
    const mods = [defineModule({ key: 'A', afterSignIn: () => null }), defineModule({ key: 'B', afterSignIn: ({ openOrg }) => (openOrg ? `/${openOrg}/tills` : null) })]
    expect(afterSignIn({ user: null, openOrg: 'kilima-retail' }, mods)).toBe('/kilima-retail/tills')
    expect(afterSignIn({ user: null, openOrg: null }, mods)).toBeNull()
  })

  it('a product’s words may name a language of their own', () => {
    const fr = withProductWords({}, { language: { name: 'Français', intl: 'fr-FR' }, messages: { 'shell.help': 'Aide' } })
    expect(fr.language).toEqual({ name: 'Français', intl: 'fr-FR' })
    expect(fr.shell.help).toBe('Aide')
  })
})
