import { describe, expect, it } from 'vitest'
import { collectHomeCards, defineModule, loadModules, type ModuleDefinition } from '@/app/modules'

/* A module's Home cards (a product's "my work"): collected in order, a repeated key fails loudly. */
describe('collectHomeCards', () => {
  const A = { template: '<i />' }
  const B = { template: '<b />' }
  it('sorts by order and keeps the permission', () => {
    const mods: ModuleDefinition[] = [{ key: 'Tasks', homeCards: [{ key: 'mywork', component: A, order: 20, perm: 'Tasks.list' }] }, { key: 'Tickets', homeCards: [{ key: 'triage', component: B, order: 10 }] }, { key: 'Plain' }]
    expect(collectHomeCards(mods).map((c) => [c.key, c.perm])).toEqual([['triage', undefined], ['mywork', 'Tasks.list']])
  })
  it('refuses a repeated key', () => {
    expect(() => collectHomeCards([{ key: 'A', homeCards: [{ key: 'x', component: A }] }, { key: 'B', homeCards: [{ key: 'x', component: B }] }])).toThrow(/declared twice/)
  })
})

/* On the phone: a product module stands in for a kit module (its own Home for the kit's Dashboard). */
describe('a module that replaces another', () => {
  const home = { template: '<main />' }
  it('leaves the replaced module out, its routes and cards with it', () => {
    const found = {
      '../modules/home/module.ts': { default: defineModule({ key: 'Dashboard', routes: [{ path: '', name: 'home', component: home }], homeCards: [{ key: 'kit', component: home }] }) },
      '../modules/field-home/module.ts': { default: defineModule({ key: 'FieldHome', replaces: ['Dashboard'], routes: [{ path: '', name: 'home', component: home }] }) },
      '../modules/tasks/module.ts': { default: defineModule({ key: 'Tasks' }) },
    }
    const mods = loadModules(found, 'connected')
    expect(mods.map((m) => m.key)).toEqual(['FieldHome', 'Tasks'])
    expect(mods.flatMap((m) => m.routes ?? []).filter((r) => r.name === 'home')).toHaveLength(1)
    expect(collectHomeCards(mods)).toEqual([])
  })
  it('replacing a module the app does not have changes nothing', () => {
    const found = { a: { default: defineModule({ key: 'Tasks', replaces: ['Nope'] }) } }
    expect(loadModules(found, 'connected').map((m) => m.key)).toEqual(['Tasks'])
  })
})
