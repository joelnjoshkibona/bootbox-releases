/*
 * Organization Activity (not in the prototype): the shapes of /activity/* and the small helpers the
 * list and the entry page share (relative time, how a changed value is shown, when it needs the full-value block).
 */
import { intl } from '@/app/i18n'
import { whenParts } from '@/app/lib/relativeTime'

export interface ActivityUser {
  uuid: string
  name: string
}

/** A row of GET /activity/list. */
export interface ActivityRow {
  uuid: string
  module: string
  module_label: string
  action: string
  icon: string
  summary: string
  what: string | null
  message: string | null
  user: ActivityUser | null
  created_at: string
}

export interface ActivityChange {
  field: string
  old: unknown
  new: unknown
}

/** GET /activity/{uuid}/view: the row plus the stored data. `changes` is filled for updates only. */
export interface ActivityEntry extends ActivityRow {
  type?: string | null
  old_data: Record<string, unknown> | null
  new_data: Record<string, unknown> | null
  changes: ActivityChange[]
}

type Translate = (key: string, named?: Record<string, unknown>, plural?: number) => string

/** "Just now", "5 min ago", "Yesterday"…: keys activity.when.*. */
export function whenLabel(t: Translate, iso: string | null | undefined, now: number = Date.now()): string {
  if (!iso) return '–'
  const p = whenParts(iso, now)
  return t(`activity.when.${p.key}`, 'n' in p ? { n: p.n } : {})
}

/** The viewer's local date and time. */
export function stamp(iso: string | null | undefined, locale: string): string {
  if (!iso) return '–'
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return '–'
  return d.toLocaleString(intl(locale), { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })
}

/** "primary_email" and "primaryEmail" read as "Primary email". */
export function fieldLabel(field: string): string {
  const words = field
    .replace(/([a-z0-9])([A-Z])/g, '$1 $2')
    .replace(/[_.-]+/g, ' ')
    .trim()
    .toLowerCase()
  return words ? words.charAt(0).toUpperCase() + words.slice(1) : field
}

/** A stored value as text: null/undefined → null (shown as "empty"), strings as they are, everything else as JSON. */
export function valueText(value: unknown): string | null {
  if (value === null || value === undefined) return null
  if (typeof value === 'string') return value
  try {
    return JSON.stringify(value)
  } catch {
    return String(value)
  }
}

export const SHORT_VALUE = 80

/** A value that does not fit a table cell: long, or over several lines. It is cut in the cell and shown whole on expand. */
export function isLongValue(text: string | null): boolean {
  return !!text && (text.length > SHORT_VALUE || text.includes('\n'))
}

/** The first line, cut at SHORT_VALUE characters with an ellipsis when something was left out. */
export function shortValue(text: string): string {
  const firstLine = text.split('\n', 1)[0]
  return firstLine.length > SHORT_VALUE ? `${firstLine.slice(0, SHORT_VALUE).trimEnd()}…` : text.includes('\n') ? `${firstLine}…` : firstLine
}

/** A changed value as the full-value block wants it: parsed objects/arrays as JSON, text as text. */
export function fullValue(value: unknown): { value: unknown; language: 'json' | 'text' } {
  return value !== null && typeof value === 'object' ? { value, language: 'json' } : { value: valueText(value) ?? '', language: 'text' }
}
