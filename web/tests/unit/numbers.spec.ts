import { describe, expect, it } from 'vitest'
import { formatAmount, formatQuantity } from '../../src/app/lib/numbers'

/** Numbers as users read them (found rebuilding the V1 demo: a cost price read 2500.00). */
describe('formatAmount', () => {
  it('separates thousands; a whole amount drops its zeros, a fraction keeps the column\'s places', () => {
    expect(formatAmount('2500.00', 2)).toBe('2,500')
    expect(formatAmount('2500.5', 2)).toBe('2,500.50')
    expect(formatAmount(17700)).toBe('17,700')
    expect(formatAmount('3.5', 2)).toBe('3.50')
  })
  it('leaves nothing as nothing', () => {
    expect(formatAmount(null)).toBe('')
    expect(formatAmount(undefined, 2)).toBe('')
    expect(formatAmount('')).toBe('')
  })
})

describe('formatQuantity', () => {
  it('drops trailing zeros (a line read 1.000 and VAT 18.00)', () => {
    expect(formatQuantity('1.000')).toBe('1')
    expect(formatQuantity('18.00')).toBe('18')
    expect(formatQuantity('2.500')).toBe('2.5')
    expect(formatQuantity(1250)).toBe('1,250')
    expect(formatQuantity(null)).toBe('')
  })
})

