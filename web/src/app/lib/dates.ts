import { intl } from '@/app/i18n'

/**
 * A moment with its time, for a datetime column or fact (contract 13): "25 Nov 2026, 10:39". A date column keeps the
 * module's own `day()` (the day only). Empty for no value.
 */
export function when(iso: string | null | undefined): string {
  if (!iso) return ''
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return ''
  return d.toLocaleString(intl(), { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false })
}
