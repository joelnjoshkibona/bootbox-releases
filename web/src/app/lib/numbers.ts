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

/** A file size in words. */
export function fileSize(bytes: number, locale = 'en'): string {
  const units = ['B', 'KB', 'MB', 'GB']
  let n = bytes
  let i = 0
  while (n >= 1024 && i < units.length - 1) {
    n /= 1024
    i++
  }
  return `${(i ? Math.round(n * 10) / 10 : n).toLocaleString(intl(locale))} ${units[i]}`
}
