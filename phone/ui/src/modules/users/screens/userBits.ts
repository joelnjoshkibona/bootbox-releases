import { avatarOf, type AvatarLike } from '@/components/ui/avatar'
import { whenParts } from '@/app/lib/relativeTime'
import type { UserRow } from '@/modules/users/pages/types'

/** A user's avatar: their initials in one of the five colors, chosen from the uuid (so it stays the same). */
export const userLike = (u: Pick<UserRow, 'name' | 'uuid'>): AvatarLike => avatarOf(u)

/** "Now", "3 days ago": the website's words for when someone was last active (users.now, dashboard.when.*). */
export function whenText(iso: string | null, t: (k: string, p?: Record<string, unknown>) => string): string {
  if (!iso) return t('users.never')
  const p = whenParts(iso)
  if (p.key === 'justNow') return t('users.now')
  return t(`dashboard.when.${p.key}`, 'n' in p ? { n: p.n } : {})
}

/**
 * Why the foot of a user's page offers no Remove from the organization: the Owner is never removed here, and nobody
 * removes themselves. Null when it may be offered (the server still checks).
 */
export function cannotRemove(u: Pick<UserRow, 'uuid' | 'main_role'>, me: string | null | undefined): 'owner' | 'self' | null {
  if (u.main_role?.key === 'owner') return 'owner'
  if (me && u.uuid === me) return 'self'
  return null
}

/** One line of GET /users/{uuid}/activity (the platform's record history). */
export interface ActivityRow {
  id: number
  action: string
  user?: { name?: string | null } | null
  created_at: string
  changed_fields_summary?: string[]
  /** the same fields by the names the form gives them, in the reader's language */
  changed_fields_labels?: string[]
}
const ACTIVITY_ICON: Record<string, string> = { create: 'CirclePlus', update: 'Pencil', delete: 'Trash2', restore: 'RotateCcw' }
const field = (k: string) => k.replace(/_id$/, '').replace(/_/g, ' ')

/** What happened to the user's record, in words: "Changed Email, Phone", "Created". */
export function activityLine(r: ActivityRow, t: (k: string, p?: Record<string, unknown>) => string): { icon: string; text: string } {
  const fields = r.changed_fields_labels ?? (r.changed_fields_summary ?? []).map(field)
  const text = r.action === 'update' && fields.length ? t('phone.usersAndApprovals.activity.changed', { fields: fields.join(', ') }) : ACTIVITY_ICON[r.action] ? t(`phone.usersAndApprovals.activity.${r.action}`) : r.action
  return { icon: ACTIVITY_ICON[r.action] ?? 'History', text }
}

/** One location a user works at, from GET /users/{uuid}/locations. */
export interface UserPlace {
  uuid: string
  name: string
  role: string | null
  primary: boolean
}
interface PlaceRow {
  is_primary?: boolean
  role?: { name?: string | null } | null
  location?: { uuid: string; name: string } | null
}
/** The answer's rows (an array, or wrapped in `data`), primary first. */
export function userPlaces(res: unknown): UserPlace[] {
  const rows = (Array.isArray(res) ? res : Array.isArray((res as { data?: unknown } | null)?.data) ? (res as { data: unknown[] }).data : []) as PlaceRow[]
  return rows
    .filter((r) => r.location)
    .map((r) => ({ uuid: r.location!.uuid, name: r.location!.name, role: r.role?.name ?? null, primary: !!r.is_primary }))
    .sort((a, b) => Number(b.primary) - Number(a.primary))
}
