/*
 * The calendar's date maths, on plain YYYY-MM-DD days (no time zones: a record's day is the day it says).
 * Weeks start on Monday. A record is on a day when the day is between its start and its end (or is its start).
 */
export interface CalendarItem {
  module: string
  uuid: string
  title: string
  start: string
  end: string | null
}
export interface CalendarSource {
  module: string
  label: string
  color: string
}
export type CalendarMode = 'month' | 'week' | 'agenda'

const pad = (n: number) => String(n).padStart(2, '0')
/** A Date (read in UTC) as YYYY-MM-DD. */
export const iso = (d: Date): string => `${d.getUTCFullYear()}-${pad(d.getUTCMonth() + 1)}-${pad(d.getUTCDate())}`
/** YYYY-MM-DD as a UTC Date. */
export const day = (s: string): Date => new Date(`${s}T00:00:00Z`)
export const addDays = (s: string, n: number): string => {
  const d = day(s)
  d.setUTCDate(d.getUTCDate() + n)
  return iso(d)
}
/** The Monday on or before the day. */
export const monday = (s: string): string => addDays(s, -((day(s).getUTCDay() + 6) % 7))
export const firstOfMonth = (s: string): string => `${s.slice(0, 7)}-01`

/** The month's grid: six weeks of seven days from the Monday on or before the 1st. */
export function monthGrid(anyDay: string): string[][] {
  const start = monday(firstOfMonth(anyDay))
  return Array.from({ length: 6 }, (_, w) => Array.from({ length: 7 }, (_, d) => addDays(start, w * 7 + d)))
}
export const weekDays = (anyDay: string): string[] => Array.from({ length: 7 }, (_, d) => addDays(monday(anyDay), d))

/** The days a view shows, as the range to ask the API for. */
export function rangeOf(view: CalendarMode, anyDay: string): { start: string; end: string } {
  if (view === 'month') {
    const g = monthGrid(anyDay)
    return { start: g[0][0], end: g[5][6] }
  }
  if (view === 'week') return { start: monday(anyDay), end: addDays(monday(anyDay), 6) }
  return { start: anyDay, end: addDays(anyDay, 29) }
}
/** Previous / Next: a month, a week, or the agenda's 30 days. */
export function step(view: CalendarMode, anyDay: string, by: 1 | -1): string {
  if (view === 'week') return addDays(anyDay, 7 * by)
  if (view === 'agenda') return addDays(anyDay, 30 * by)
  const d = day(firstOfMonth(anyDay))
  d.setUTCMonth(d.getUTCMonth() + by)
  return iso(d)
}

export const isOn = (item: CalendarItem, d: string): boolean => item.start <= d && d <= (item.end ?? item.start)

/** The day's records, the longest first, then by title. */
export function itemsOn(items: CalendarItem[], d: string): CalendarItem[] {
  return items.filter((i) => isOn(i, d)).sort((a, b) => (b.end ?? b.start).localeCompare(a.end ?? a.start) || a.title.localeCompare(b.title))
}

/** A record's bar across a week: the first and last column it covers (0–6), and whether it goes on past either side. */
export function segment(item: CalendarItem, week: string[]): { from: number; to: number; before: boolean; after: boolean } | null {
  const end = item.end ?? item.start
  if (end < week[0] || item.start > week[6]) return null
  const from = Math.max(0, week.indexOf(item.start < week[0] ? week[0] : item.start))
  const to = end > week[6] ? 6 : week.indexOf(end)
  return { from, to, before: item.start < week[0], after: end > week[6] }
}

/** The agenda: each day of the range with its records, days without any left out. */
export function agenda(items: CalendarItem[], start: string, days = 30): { day: string; items: CalendarItem[] }[] {
  return Array.from({ length: days }, (_, n) => addDays(start, n))
    .map((d) => ({ day: d, items: itemsOn(items, d) }))
    .filter((d) => d.items.length > 0)
}
