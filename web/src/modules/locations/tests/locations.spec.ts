import { describe, expect, it } from 'vitest'

import { editBody } from '@/modules/locations/pages/lib'

describe('locations helpers', () => {
  it('builds the full edit body the endpoint needs, leaving the parent out for the root', () => {
    const base = { name: 'Arusha', code: 'ARU', location_type_id: 5, status_id: 1 }
    expect(editBody({ ...base, parent_id: 3 }, { status_id: 3 })).toEqual({ name: 'Arusha', code: 'ARU', location_type_id: 5, status_id: 3, parent_id: 3 })
    expect(editBody({ ...base, parent_id: null })).not.toHaveProperty('parent_id')
  })
})
