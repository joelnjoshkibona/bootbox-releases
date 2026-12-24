import { describe, expect, it } from 'vitest'
import { filterFromQuick, quickFromFilter } from '@/app/lib/queue'

describe('queue: quick status tabs', () => {
  it('reads the tab from the status filter', () => {
    expect(quickFromFilter(undefined)).toBe('all')
    expect(quickFromFilter({ operator: 'in', value: ['FAILED'] })).toBe('FAILED')
    expect(quickFromFilter({ operator: 'eq', value: 'RUNNING' })).toBe('RUNNING')
  })

  it('shows no tab when the filter is something the tabs cannot say', () => {
    expect(quickFromFilter({ operator: 'in', value: ['FAILED', 'PENDING'] })).toBe('')
    expect(quickFromFilter({ operator: 'nin', value: ['FAILED'] })).toBe('')
  })

  it('sets the filter for a tab, and clears it for All', () => {
    expect(filterFromQuick('PENDING')).toEqual({ operator: 'in', value: ['PENDING'] })
    expect(filterFromQuick('all')).toBeNull()
  })
})
