import type { RequestRow } from '@/modules/approvals/pages/approvals'

/** One thing that waits for the user, as Home's banner and the Waiting page draw it. */
export interface WaitingItem {
  key: string
  kind: string
  at: string
  label: string
  icon: string
  /** the workflow's name, shown as the pill */
  pill: string
  sub: string
  /** where tapping the card goes: the record when the request names one this app has a page for, else the request */
  to: string
  request: RequestRow | null
}

/**
 * The requests, oldest first: the record's label over the reason (or the workflow's name). `hasPage` says whether this app
 * has a page at a path: a record it has none for (a user, a location) opens the request, never "Not in the app yet".
 */
export function waitingItems(rows: RequestRow[], order = true, hasPage: (path: string) => boolean = () => true): WaitingItem[] {
  const items: WaitingItem[] = rows.map((r) => {
    const record = r.subject.path
    return { key: r.uuid, kind: r.subject.kind ?? '', at: r.created_at, label: r.subject.label, icon: r.type.icon, pill: r.type.name, sub: r.note ?? r.type.name, to: record && hasPage(`/${record}`) ? `/${record}` : `/approvals/${r.uuid}`, request: r }
  })
  return order ? items.sort((a, b) => (a.at < b.at ? -1 : a.at > b.at ? 1 : 0)) : items
}

/** "just now", "5 min ago", "3 h ago", "2 days ago" (the request page's words). */
export function agoText(at: string, t: (k: string, p?: Record<string, unknown>) => string, now = Date.now()): string {
  const s = Math.round((now - Date.parse(at)) / 1000)
  if (!Number.isFinite(s) || s < 60) return t('approvals.ago.justNow')
  if (s < 3600) return t('approvals.ago.minutes', { n: Math.round(s / 60) })
  if (s < 86400) return t('approvals.ago.hours', { n: Math.round(s / 3600) })
  return t('approvals.ago.days', { n: Math.round(s / 86400) })
}
