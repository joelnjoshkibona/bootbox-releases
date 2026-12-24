/** "Just now", "5 min ago", "Yesterday", "3 days ago" in the user's language (the website's dashboard.when.* words). */
type T = (key: string, named?: Record<string, unknown>) => string

export function whenText(t: T, iso: string, now = Date.now()): string {
  const s = Math.round((now - Date.parse(iso)) / 1000)
  if (!Number.isFinite(s) || s < 60) return t('dashboard.when.justNow')
  if (s < 3600) return t('dashboard.when.minutes', { n: Math.round(s / 60) })
  if (s < 86400) return t('dashboard.when.hours', { n: Math.round(s / 3600) })
  const d = Math.floor(s / 86400)
  if (d < 2) return t('dashboard.when.yesterday')
  if (d < 7) return t('dashboard.when.days', { n: d })
  if (d < 14) return t('dashboard.when.lastWeek')
  return t('dashboard.when.weeks', { n: Math.floor(d / 7) })
}
