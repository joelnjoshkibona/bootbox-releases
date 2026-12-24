import { describe, expect, it } from 'vitest'
import { subjectLink } from '@/modules/approvals/pages/approvals'

describe('a request opens what was asked', () => {
  it('opens the record when the API gives its path', () => {
    expect(subjectLink({ kind: 'budget', path: 'budgets/1f2e' })).toBe('/budgets/1f2e')
    expect(subjectLink({ kind: 'quote', path: '/quotes/9a' })).toBe('/quotes/9a')
  })
  it('opens nowhere when the API gives no path, whatever the kind', () => {
    expect(subjectLink({ kind: 'note', path: null })).toBeNull()
    expect(subjectLink({ kind: 'product' })).toBeNull()
  })
})
