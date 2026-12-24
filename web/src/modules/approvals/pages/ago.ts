import { intl } from '@/app/i18n'
import { agoLong } from '@/components/app/approvals'

type T = (key: string, named?: Record<string, unknown>) => string

/** "3 hours ago", "1 days ago" (prototype agoLong), from the shared approvals strings. */
export function agoText(t: T, at: string | number): string {
  const p = agoLong(at)
  return p.key === 'justNow' ? t('approvals.ago.justNow') : t(`approvals.ago.${p.key}`, { n: p.n })
}

/** "9 Oct 2026" (prototype fmtDay), in the user's language. */
export const fmtDay = (iso: string, locale: string) => new Date(`${iso.slice(0, 10)}T12:00:00`).toLocaleDateString(intl(locale), { day: 'numeric', month: 'short', year: 'numeric' })
