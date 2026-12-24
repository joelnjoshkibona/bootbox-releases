import { describe, expect, it } from 'vitest'
import { arrange, declaredList, declaredSections, extendModule, fieldsByPlace, hiddenFields, type DeclaredRowAction } from '@/app/extensions'
import { collectExtraFields, defineModule } from '@/app/modules'
import type { ListColumn } from '@/components/app/list-card'

/* A module changes another module's list, form and record page by declaring it (extendModule): the screens read the
   declarations by key, so they never name the module that made them. */
type Row = { name: string; badge?: string }
const everyone = { can: () => true, feature: () => true }
const t = (k: string) => `«${k}»`
const col = (key: string, priority = 2): ListColumn<Row> => ({ key, label: key, priority, text: (r) => r.name })
const own = { columns: [col('name', 1), col('ids'), col('role')], sorts: [{ value: 'name', label: 'Name' }], defaultSort: 'name' }

describe('extendModule', () => {
  it('places an added entry after the one it names, hides by key, and moves keys first', () => {
    const e = (key: string, after?: string) => ({ key, after })
    expect(arrange([e('a'), e('b'), e('c')], [e('x', 'a'), e('y')], [], []).map((x) => x.key)).toEqual(['a', 'x', 'b', 'c', 'y'])
    expect(arrange([e('a'), e('b'), e('c')], [e('x', 'nowhere')], ['b'], ['c']).map((x) => x.key)).toEqual(['c', 'a', 'x'])
    expect(() => arrange([e('a')], [e('a')], [], [])).toThrow(/already there/)
  })

  it('adds, hides and reorders a list’s columns, adds sorts and sets the default sort', () => {
    const mods = [
      defineModule({ key: 'Badges', extends: [extendModule('Users', { list: { columns: { add: [{ key: 'badge', label: 'badges.badge', priority: 3, text: (r: Row) => r.badge, after: 'name' }], hide: ['ids'] }, sorts: { add: [{ value: 'badge', label: 'badges.sortBadge' }] }, sort: 'badge' } })] }),
      defineModule({ key: 'Other', extends: [extendModule('Roles', { list: { columns: { hide: ['name'] } } })] }),
    ]
    const list = declaredList('Users', own, mods, everyone, t)
    expect(list.columns.map((c) => c.key)).toEqual(['name', 'badge', 'role'])
    expect(list.columns[1].label).toBe('«badges.badge»')
    expect(list.sorts.map((s) => s.value)).toEqual(['name', 'badge'])
    expect(list.defaultSort).toBe('badge')
    // another module's list is left as it was
    expect(declaredList('Locations', own, mods, everyone, t).columns.map((c) => c.key)).toEqual(['name', 'ids', 'role'])
  })

  it('shows an added column or action only to users with its permission, while its feature is on', () => {
    const action: DeclaredRowAction<Row> = { key: 'print', label: 'badges.print', icon: 'Printer', permission: 'Badges.print', run: () => {} }
    const mods = [defineModule({ key: 'Badges', extends: [extendModule('Users', { list: { columns: { add: [{ key: 'badge', label: 'b', priority: 3, text: () => '', feature: 'badges' }] }, actions: { add: [action], hide: ['viewAs'] } } })] })]
    const viewAs: DeclaredRowAction<Row> = { key: 'viewAs', label: 'users.viewAs', icon: 'Eye', run: () => {} }
    const plain = declaredList('Users', { ...own, actions: [viewAs] }, mods, { can: () => false, feature: () => false }, t)
    expect(plain.columns.map((c) => c.key)).not.toContain('badge')
    expect(plain.actions.map((a) => a.key)).toEqual([])
    const allowed = declaredList('Users', { ...own, actions: [viewAs] }, mods, everyone, t)
    expect(allowed.columns.map((c) => c.key)).toContain('badge')
    expect(allowed.actions.map((a) => a.key)).toEqual(['print'])
  })

  it('turns declared fields and tabs into the fields and tabs the forms and record pages read', () => {
    const field = { key: 'badge', label: 'badges.badge', after: 'phone', view: () => '', component: { render: () => null } }
    const mods = [defineModule({ key: 'Badges', extends: [extendModule('Users', { form: { fields: { add: [field], hide: ['phone'] } }, record: { tabs: { add: [{ key: 'leave', label: 'badges.leave', component: { render: () => null } }] } } })] })]
    expect(collectExtraFields('Users', mods).map((f) => f.key)).toEqual(['badge'])
    expect(mods[0].extraTabs?.map((x) => x.on)).toEqual(['Users.leave'])
    expect([...hiddenFields('Users', mods)]).toEqual(['phone'])
  })

  it('places a declared field after the form field it names, else after the fallback', () => {
    const f = (key: string, after?: string) => ({ key, after })
    const placed = fieldsByPlace([f('ward', 'district'), f('badge'), f('code', 'phone'), f('gone')], ['phone', 'street', 'district'], 'street', new Set(['phone', 'gone']))
    expect(placed.get('district')?.map((x) => x.key)).toEqual(['ward'])
    expect(placed.get('street')?.map((x) => x.key)).toEqual(['badge', 'code'])
    expect(placed.get('phone')).toBeUndefined()
  })

  it('arranges a record page’s Overview sections by key', () => {
    const section = { key: 'card', component: { render: () => null }, after: 'profile' }
    const mods = [defineModule({ key: 'Badges', extends: [extendModule('Users', { record: { sections: { add: [section, { ...section, key: 'secret', permission: 'Badges.secret' }], hide: ['access'], order: ['fields'] } } })] })]
    const sections = declaredSections('Users', ['profile', 'access', 'fields'], mods, { can: (p) => p !== 'Badges.secret', feature: () => true })
    expect(sections.map((s) => s.key)).toEqual(['fields', 'profile', 'card'])
    expect(sections[2].component).toBe(section.component)
  })
})
