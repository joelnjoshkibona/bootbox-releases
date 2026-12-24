import { intl } from '@/app/i18n'
/**
 * A number as users read it: thousands separated, a whole amount without zeros (2,500), a fraction with the column's
 * places (2,500.50), and '' for none. Read
 * the way money() reads a document's total, so amounts and totals look alike. Generated pages use it for integer and
 * decimal columns (the list, the Overview, the phone's record page).
 */
export function formatAmount(value: unknown, scale = 0): string {
  if (value === null || value === undefined || value === '') return ''
  const n = Number(value)
  if (!Number.isFinite(n)) return String(value)
  // One money format everywhere: a whole amount reads without its zeros (2,500, as a
  // document's total does); a real fraction keeps the column's places (2,500.50)
  return n.toLocaleString(intl(), { minimumFractionDigits: Number.isInteger(n) ? 0 : scale, maximumFractionDigits: scale })
}

/** A quantity or a rate as users read it: no trailing zeros ("1", "2.5", "18"), up to three places, '' for none. */
export function formatQuantity(value: unknown): string {
  if (value === null || value === undefined || value === '') return ''
  const n = Number(value)
  if (!Number.isFinite(n)) return String(value)
  return n.toLocaleString(intl(), { maximumFractionDigits: 3 })
}

/** The amount pad's next value after a key: digits append, `del` drops the last one; whole amounts, no leading zero, at most twelve digits. */
export function nextAmount(value: number | null | undefined, key: string): number {
  const s = value ? String(Math.trunc(value)) : ''
  const n = (key === 'del' ? s.slice(0, -1) : s + key).replace(/^0+/, '').slice(0, 12)
  return Number(n || 0)
}
