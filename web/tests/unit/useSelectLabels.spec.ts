import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createSelectLabels, normalizeSelectResponse, type SelectFetcher, type SelectQuery } from '@/app/composables/useSelectLabels'

const flush = async () => {
  await vi.runAllTimersAsync()
}

describe('useSelectLabels', () => {
  beforeEach(() => vi.useFakeTimers())
  afterEach(() => vi.useRealTimers())

  it('batches ids[] lookups per module per tick, across pickers', async () => {
    const calls: Array<[string, SelectQuery]> = []
    const fetcher: SelectFetcher = async (module, q) => {
      calls.push([module, q])
      return { data: [], selected: (q.ids ?? []).filter((id) => id !== 'gone').map((id) => ({ value: id, label: `L-${id}`, status: 'active' as const })), meta: { has_more: false } }
    }
    const store = createSelectLabels({ fetcher })
    store.resolve('locations', ['a', 'b'])
    store.resolve('locations', ['b', 'c', 'gone'])
    store.resolve('wards', ['w1'])
    expect(calls).toHaveLength(0)
    expect(store.get('locations', 'a')).toBeUndefined()

    await flush()
    expect(calls).toHaveLength(2)
    expect(calls[0]).toEqual(['locations', { ids: ['a', 'b', 'c', 'gone'], per_page: 0 }])
    expect(calls[1]).toEqual(['wards', { ids: ['w1'], per_page: 0 }])
    expect(store.get('locations', 'c')).toEqual({ label: 'L-c', sub: undefined, status: 'active' })
    expect(store.get('locations', 'gone')?.status).toBe('missing')
  })

  it('never looks up labels the record already carried (layer a) or already known (layer c)', async () => {
    const fetcher = vi.fn<SelectFetcher>(async () => ({ data: [], selected: [], meta: { has_more: false } }))
    const store = createSelectLabels({ fetcher })
    store.remember('locations', [{ value: 'nz', label: 'Northern Zone', sub: 'Zone · NZ' }])
    store.resolve('locations', ['nz'])
    await flush()
    expect(fetcher).not.toHaveBeenCalled()
    expect(store.get('locations', 'nz')?.label).toBe('Northern Zone')
  })

  it('keeps archived and restricted values flagged, and marks failed lookups unknown', async () => {
    let fail = false
    const fetcher: SelectFetcher = async () => {
      if (fail) throw new Error('offline')
      return { data: [], selected: [{ value: 'x', label: 'Old branch', status: 'archived' }, { value: 'y', label: 'Restricted record', status: 'restricted' }], meta: { has_more: false } }
    }
    const store = createSelectLabels({ fetcher })
    store.resolve('locations', ['x', 'y'])
    await flush()
    expect(store.get('locations', 'x')?.status).toBe('archived')
    expect(store.get('locations', 'y')?.status).toBe('restricted')

    fail = true
    store.resolve('locations', ['z'])
    await flush()
    expect(store.get('locations', 'z')).toEqual({ label: 'z', status: 'unknown' })
  })

  it('normalizes { id, label } rows and the API envelope', () => {
    const r = normalizeSelectResponse({ status: true, data: { data: [{ id: 3, label: 'Ward 3' }], selected: [], meta: { has_more: true, next_cursor: 'abc' } } })
    expect(r).toEqual({ data: [{ value: 3, label: 'Ward 3', sub: undefined, status: 'active' }], selected: [], meta: { has_more: true, next_cursor: 'abc' } })
  })
})
