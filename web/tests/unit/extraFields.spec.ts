import { describe, expect, it } from 'vitest'
import { collectExtraFields, defineModule } from '@/app/modules'

/* A module adds a field to another module's record by declaring it (extraFields): the record's page and form show
   what is declared, so they never name the module. */
describe('extraFields', () => {
  it('collects the fields declared for one record, from every module', () => {
    const field = { on: 'Locations', key: 'depot_code', label: 'depots.field', view: (r: Record<string, unknown>) => String(r.depot_code ?? ''), component: { render: () => null } }
    const mods = [defineModule({ key: 'Depots', extraFields: [field, { ...field, on: 'Users', key: 'badge' }] }), defineModule({ key: 'Calendar' })]

    const found = collectExtraFields('Locations', mods)
    expect(found.map((f) => f.key)).toEqual(['depot_code'])
    expect(found[0].view({ depot_code: 'D-7' })).toBe('D-7')
    expect(collectExtraFields('Roles', mods)).toEqual([])
  })

  it('wards adds the ward to a location, while its feature is on', () => {
    const ward = collectExtraFields('Locations').find((f) => f.key === 'ward_id')
    expect(ward?.feature).toBe('wards')
    expect(ward?.view({ ward: { id: 1, label: 'Kati' } })).toBe('Kati')
    expect(ward?.view({})).toBeUndefined()
  })
})
