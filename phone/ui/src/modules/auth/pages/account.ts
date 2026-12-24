import { ApiError } from '@/app/lib/api'
import type { TrustedDevice } from '@/app/backend'
import { whenParts } from '@/app/lib/relativeTime'

/*
 * The rules of the user's own account on the phone (Profile › Your details, Password, Two-step verification, Trusted
 * devices), apart from the screens so they can be tested. The server checks them all again; these only say what the
 * screen asks for before it sends.
 */

export interface Details {
  name: string
  username: string
  email: string
  phone: string
}

/** What changed in Your details, and what that asks for: a new username, email or phone asks for the password. */
export interface DetailsChanges {
  name: boolean
  username: boolean
  email: boolean
  phone: boolean
  any: boolean
  needsPassword: boolean
  /** The address that gets a code before it changes: the server confirms one at a time. */
  contact: 'email' | 'phone' | null
}

const same = (a: string | null | undefined, b: string | null | undefined) => (a ?? '').trim() === (b ?? '').trim()

export function detailsChanges(was: Details, now: Details): DetailsChanges {
  const c = { name: !same(was.name, now.name), username: !same(was.username, now.username), email: !same(was.email.toLowerCase(), now.email.toLowerCase()), phone: !same(was.phone, now.phone) }
  return { ...c, any: c.name || c.username || c.email || c.phone, needsPassword: c.username || c.email || c.phone, contact: c.email ? 'email' : c.phone ? 'phone' : null }
}

/** The words (keys under account.details) for what is not right yet, by field; empty when it may be sent. */
export function detailsErrors(now: Details, c: DetailsChanges, password: string): Partial<Record<keyof Details | 'password' | 'form', string>> {
  const e: Partial<Record<keyof Details | 'password' | 'form', string>> = {}
  if (!now.name.trim()) e.name = 'nameNeeded'
  if (c.username && !/^[A-Za-z0-9._-]{3,}$/.test(now.username.trim())) e.username = 'usernameRule'
  if (c.email && !/^\S+@\S+\.\S+$/.test(now.email.trim())) e.email = 'emailNeeded'
  if (c.phone && !/^\+?[\d\s()-]{7,}$/.test(now.phone.trim())) e.phone = 'phoneNeeded'
  if (c.email && c.phone) e.form = 'oneAtATime'
  if (c.needsPassword && !password) e.password = 'passwordNeeded'
  return e
}

/** The server's rules for a new password (its length is the organization's), each kept or not. */
export function passwordRules(password: string, min: number) {
  const r = { long: password.length >= min, cases: /[a-z]/.test(password) && /[A-Z]/.test(password), number: /\d/.test(password), symbol: /[^A-Za-z0-9]/.test(password) }
  return { ...r, ok: r.long && r.cases && r.number && r.symbol }
}

/** The setup key in groups of four, as an authenticator app shows it, so it is easy to read and type. */
export const keyGroups = (secret: string) => secret.replace(/\s+/g, '').replace(/(.{4})(?=.)/g, '$1 ')

/** The recovery codes as one text to copy or share, one a line. */
export const codesText = (codes: string[], title: string) => [title, '', ...codes].join('\n')

export interface DeviceRow extends TrustedDevice {
  /** this phone (the device it remembered at sign-in) */
  mine: boolean
}

/** The trusted devices with this phone marked and first, then the most recently used. */
export function deviceRows(devices: TrustedDevice[], mine: number | null): DeviceRow[] {
  const rows = devices.map((d) => ({ ...d, mine: mine !== null && d.id === mine }))
  return rows.sort((a, b) => Number(b.mine) - Number(a.mine) || (b.last_used_at ?? '').localeCompare(a.last_used_at ?? ''))
}

/** Forget all others: the devices to forget, which never include this phone. */
export const othersOf = (rows: DeviceRow[]) => rows.filter((d) => !d.mine).map((d) => d.id)

/** The server's message for a field (a 422), else its message, else the screen's own words. */
export function serverError(e: unknown, fields: string[], fallback: string): { field: string; message: string } {
  if (e instanceof ApiError) {
    for (const f of fields) {
      const m = e.errors?.[f]
      if (m) return { field: f, message: Array.isArray(m) ? String(m[0]) : String(m) }
    }
    if (e.status < 500 && e.message) return { field: 'form', message: e.message }
  }
  return { field: 'form', message: fallback }
}

/** "2h ago", "Yesterday": when a device was last used, in the words Home's activity uses. */
export function usedWhen(iso: string | null, t: (k: string, p?: Record<string, unknown>) => string): string {
  if (!iso) return t('users.never')
  const p = whenParts(iso)
  return p.key === 'justNow' ? t('users.now') : t(`dashboard.when.${p.key}`, 'n' in p ? { n: p.n } : {})
}
