/**
 * "2h ago", "Yesterday", "3 days ago", "Last week" (prototype ACTIVITY.when). Returns the i18n key under dashboard.when.*
 * and its count; the page translates it. Days are calendar days in the viewer's time zone, so 23:50 yesterday reads
 * "Yesterday" at 00:10 and not "20 min ago".
 */
export type WhenParts = { key: 'justNow' | 'yesterday' | 'lastWeek' } | { key: 'minutes' | 'hours' | 'days' | 'weeks'; n: number }

const startOfDay = (ms: number) => {
  const d = new Date(ms)
  d.setHours(0, 0, 0, 0)
  return d.getTime()
}

export function whenParts(iso: string | number, now: number = Date.now()): WhenParts {
  const at = typeof iso === 'number' ? iso : Date.parse(iso)
  if (!Number.isFinite(at)) return { key: 'justNow' }
  const seconds = Math.max(0, Math.round((now - at) / 1000))
  if (seconds < 60) return { key: 'justNow' }
  const days = Math.round((startOfDay(now) - startOfDay(at)) / 86_400_000)
  if (days <= 0) {
    const minutes = Math.floor(seconds / 60)
    return minutes < 60 ? { key: 'minutes', n: minutes } : { key: 'hours', n: Math.floor(minutes / 60) }
  }
  if (days === 1) return { key: 'yesterday' }
  if (days < 7) return { key: 'days', n: days }
  if (days < 14) return { key: 'lastWeek' }
  return { key: 'weeks', n: Math.floor(days / 7) }
}
