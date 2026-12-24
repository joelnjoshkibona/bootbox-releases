import { intl } from '@/app/i18n'
import { fmtDay } from '@/app/lib/format'

/** "Today", "Yesterday", else the day ("12 Oct 2026"), for the day headings in lists. */
export function dayLabel(iso: string, t: (k: string) => string, locale: string, now = new Date()): string {
  const d = new Date(iso)
  const key = (x: Date) => `${x.getFullYear()}-${x.getMonth()}-${x.getDate()}`
  if (key(d) === key(now)) return t('phone.common.today')
  const y = new Date(now)
  y.setDate(y.getDate() - 1)
  if (key(d) === key(y)) return t('phone.common.yesterday')
  return fmtDay(iso, locale)
}

/** Rows in order grouped by day: [{ day: 'Today', rows }, ...]. */
export function byDay<T>(rows: T[], at: (r: T) => string, t: (k: string) => string, locale: string): { day: string; rows: T[] }[] {
  const out: { day: string; rows: T[] }[] = []
  for (const r of rows) {
    const day = dayLabel(at(r), t, locale)
    const last = out[out.length - 1]
    if (last && last.day === day) last.rows.push(r)
    else out.push({ day, rows: [r] })
  }
  return out
}

/** The time of day ("10:37") in the organization's clock. */
export const hhmm = (iso: string) => new Date(iso).toLocaleTimeString(intl(), { hour: '2-digit', minute: '2-digit' })
