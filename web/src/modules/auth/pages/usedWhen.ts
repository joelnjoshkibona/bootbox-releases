type T = (key: string, count?: number) => string

/** "today", "yesterday", "3 days ago", "3 weeks ago", "2 months ago"; empty when the organization was never opened. */
export function usedWhen(iso: string | null | undefined, t: T, now: Date = new Date()): string {
  if (!iso) return ''
  const then = new Date(iso)
  if (Number.isNaN(then.getTime())) return ''
  const startOfDay = (d: Date) => new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime()
  const days = Math.max(0, Math.round((startOfDay(now) - startOfDay(then)) / 86_400_000))
  if (days === 0) return t('auth.orgpick.when.today')
  if (days === 1) return t('auth.orgpick.when.yesterday')
  if (days < 7) return t('auth.orgpick.when.days', days)
  if (days < 30) return t('auth.orgpick.when.weeks', Math.floor(days / 7))
  return t('auth.orgpick.when.months', Math.floor(days / 30))
}
