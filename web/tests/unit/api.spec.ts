import { describe, expect, it } from 'vitest'
import { toQuery } from '@/app/lib/api'

describe('toQuery', () => {
  it('encodes filters, arrays and booleans the way Laravel reads them', () => {
    const qs = decodeURIComponent(toQuery({ search: 'aru', ids: [1, 2], filters: { loc: { operator: 'in', value: [3], below: true } }, empty: '' }))
    expect(qs).toBe('search=aru&ids[]=1&ids[]=2&filters[loc][operator]=in&filters[loc][value][]=3&filters[loc][below]=1')
  })
})
