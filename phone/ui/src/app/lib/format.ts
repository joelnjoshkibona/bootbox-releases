import { intl } from '@/app/i18n'
/** A day or a moment as a calendar day: "8 Oct 2026". A bare YYYY-MM-DD is that day, wherever the phone is. */
export function fmtDay(iso: string | null | undefined, locale = 'en'): string {
  if (!iso) return ''
  const d = /^\d{4}-\d{2}-\d{2}$/.test(iso) ? new Date(`${iso}T12:00:00`) : new Date(iso)
  return d.toLocaleDateString(intl(locale), { day: 'numeric', month: 'short', year: 'numeric' })
}
