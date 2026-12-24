import { api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'
import type { AvatarLike } from '@/components/ui/avatar'

/*
 * The organization's locations on the phone, on the kit's API (the website's locations module, as a phone needs it):
 * the whole tree in one read (GET /locations/list?params[tree]=1), a location's page (view, its users), the location form
 * (create, edit) and Delete with its check. Saving and deleting pass the approval gate as everywhere: api() asks when the
 * server holds a save, removeOrAsk when a delete waits.
 */

/** One row of the tree. */
export interface TreeRow {
  id: number
  uuid: string
  parent_id: number | null
  name: string
  code: string
  location_type_id: number
  type: string | null
  type_code: string | null
  status_id: number
  status: 'active' | 'inactive'
  is_root: boolean
  users_count: number
}

export interface Ref {
  id: number
  uuid?: string
  label: string
}

/** GET /locations/{uuid}/view, the parts the phone shows. */
export interface LocationView {
  id: number
  uuid: string
  name: string
  code: string
  is_root: boolean
  parent_id: number | null
  location_type_id: number
  status_id: number
  phone: string | null
  address: string | null
  location_type: (Ref & { code: string }) | null
  parent: Ref | null
  status: (Ref & { key: 'active' | 'inactive' }) | null
  /** This location and everything under it: a location never goes inside one of these. */
  subtree_ids: number[]
  children: { id: number; uuid: string; name: string; code: string; type_code: string | null; status: 'active' | 'inactive' }[]
  counts: { users_here: number; children: number }
}

/** One user assigned at a location (GET /locations/{uuid}/users). */
export interface LocationUser {
  uuid: string | null
  user: { uuid: string; name: string; email: string | null }
  main_role: { key: string; name: string } | null
  is_primary: boolean
}

export interface TypeOption {
  id: number
  /** The type's code, upper case (BRANCH, WH): its words and icon. */
  code: string
  name: string
}

/** The statuses a location has (the statuses table's Active and Inactive). */
export const STATUS_ACTIVE = 1
export const STATUS_INACTIVE = 3

/** A type's icon, by its code or its name (the website's TYPE_ICON). */
const TYPE_ICON: Record<string, string> = { ORG: 'Building2', ORGANIZATION: 'Building2', COMPANY: 'Building2', COMP: 'Building2', ZONE: 'Map', BRANCH: 'Store', BR: 'Store', WAREHOUSE: 'Warehouse', WH: 'Warehouse', OFFICE: 'Briefcase' }
export const typeIcon = (...codes: (string | null | undefined)[]): string => codes.map((c) => TYPE_ICON[(c ?? '').toUpperCase()]).find(Boolean) ?? 'MapPin'

/** A type in words: the app's own for a known one (locations.types.BRANCH), else the server's name, as a word. */
export function typeName(name: string | null | undefined, te: (key: string) => boolean, t: (key: string) => string): string {
  const key = `locations.types.${(name ?? '').toUpperCase()}`
  if (name && te(key)) return t(key)
  return name ? name.charAt(0).toUpperCase() + name.slice(1).toLowerCase() : ''
}

/** A row of the list: the location, how deep it sits (the list indents it) and nothing else. */
export interface Placed {
  row: TreeRow
  depth: number
}

/**
 * The list as the phone shows it: the top of the tree first, each location followed by the ones inside it, by name. A
 * location whose parent this user does not reach starts a tree of its own. While searching, the locations whose name or
 * code holds the words, by name, without indents.
 */
export function inTreeOrder(rows: readonly TreeRow[], search = ''): Placed[] {
  const byName = (a: TreeRow, b: TreeRow) => a.name.localeCompare(b.name)
  const words = search.trim().toLowerCase()
  if (words) return rows.filter((r) => `${r.name} ${r.code}`.toLowerCase().includes(words)).sort(byName).map((row) => ({ row, depth: 0 }))
  const ids = new Set(rows.map((r) => r.id))
  const kids = new Map<number | null, TreeRow[]>()
  for (const r of rows) {
    const parent = r.parent_id !== null && ids.has(r.parent_id) ? r.parent_id : null
    kids.set(parent, [...(kids.get(parent) ?? []), r])
  }
  const out: Placed[] = []
  const walk = (parent: number | null, depth: number) => {
    for (const row of [...(kids.get(parent) ?? [])].sort((a, b) => Number(b.is_root) - Number(a.is_root) || byName(a, b))) {
      out.push({ row, depth })
      walk(row.id, depth + 1)
    }
  }
  walk(null, 0)
  return out
}

/** The locations a location may go inside: any it reaches but itself and those inside it. */
export const insideOptions = (rows: readonly TreeRow[], loc: Pick<LocationView, 'subtree_ids'> | null): TreeRow[] => rows.filter((r) => !loc?.subtree_ids.includes(r.id))

/** A user's avatar: their initials in one of the five colors, chosen from the uuid (the same as on the Users page). */
export function avatarOf(u: { name: string; uuid: string }): AvatarLike {
  const parts = u.name.trim().split(/\s+/).filter(Boolean)
  const n = [...u.uuid].reduce((a, c) => a + c.charCodeAt(0), 0) % 5
  return { tint: n + 1, first_name: parts[0] ?? '?', last_name: parts.length > 1 ? parts[parts.length - 1] : null }
}

/** The location form as the sheet fills it in. */
export interface LocationForm {
  name: string
  code: string
  type: number | null
  parent: number | null
  status: number
  phone: string
  address: string
}

export const blankForm = (parent: number | null = null): LocationForm => ({ name: '', code: '', type: null, parent, status: STATUS_ACTIVE, phone: '', address: '' })
export const formOf = (l: LocationView): LocationForm => ({ name: l.name, code: l.code, type: l.location_type_id, parent: l.parent_id, status: l.status_id, phone: l.phone ?? '', address: l.address ?? '' })

/** What the form lacks before it is sent, by field (the server checks the rest: a code used twice, a parent out of reach). */
export function missing(f: LocationForm, isRoot: boolean): Partial<Record<'name' | 'code' | 'type' | 'parent', true>> {
  const out: Partial<Record<'name' | 'code' | 'type' | 'parent', true>> = {}
  if (!f.name.trim()) out.name = true
  if (!f.code.trim()) out.code = true
  if (!isRoot && !f.type) out.type = true
  if (!isRoot && !f.parent) out.parent = true
  return out
}

/**
 * The body a create or an edit sends: every field the endpoint requires, each time. The top of the tree is the
 * organization: it keeps its type and status and has no parent.
 */
export function bodyOf(f: LocationForm, current: LocationView | null): Record<string, unknown> {
  const root = !!current?.is_root
  const body: Record<string, unknown> = {
    name: f.name.trim(),
    code: f.code.trim(),
    location_type_id: root ? current!.location_type_id : f.type,
    status_id: root ? current!.status_id : current ? f.status : STATUS_ACTIVE,
    phone: f.phone.trim() || null,
    address: f.address.trim() || null,
  }
  if (!root) body.parent_id = f.parent
  return body
}

/** Whether the form changes anything on the location. */
export function changes(f: LocationForm, l: LocationView): boolean {
  const now = formOf(l)
  return (Object.keys(now) as (keyof LocationForm)[]).some((k) => String(now[k] ?? '').trim() !== String(f[k] ?? '').trim())
}

/** The delete check's answer: what stops the delete (each in the server's words) and what goes with it. */
export interface DeleteCheck {
  can_delete: boolean
  relationships: { name: string; message?: string; label?: string; count?: number; blocking?: boolean }[]
}
export function deleteVerdict(check: DeleteCheck): { blocked: string[]; goes: string[] } {
  const said = (r: DeleteCheck['relationships'][number]) => r.message ?? `${r.count ?? ''} ${r.label ?? r.name}`.trim()
  const blocked = check.relationships.filter((r) => r.blocking !== false).map(said)
  return { blocked: check.can_delete ? [] : blocked, goes: check.relationships.filter((r) => r.blocking === false).map(said) }
}

/* the kit API */
export const locationsApi = {
  tree: async (): Promise<TreeRow[]> => payload<{ data?: TreeRow[] }>(await api('/locations/list', { query: { params: { tree: true } } })).data ?? [],
  view: async (uuid: string): Promise<LocationView> => payload<LocationView>(await api(`/locations/${uuid}/view`)),
  users: async (uuid: string): Promise<LocationUser[]> => payload<{ data?: LocationUser[] }>(await api(`/locations/${uuid}/users`)).data ?? [],
  /** The types a user picks from: the organization's own type is the top of the tree's and is never offered. */
  types: async (): Promise<TypeOption[]> => {
    const res = payload<{ data?: { id: number; name: string; code: string }[] }>(await api('/location-types/list', { query: { params: { per_page: 100 } } }))
    return (res.data ?? []).filter((x) => !/^organi[sz]ation$/i.test(x.name) && x.code?.toUpperCase() !== 'ORG').map((x) => ({ id: x.id, code: (x.code ?? '').toUpperCase(), name: x.name }))
  },
  create: async (body: Record<string, unknown>): Promise<{ uuid: string }> => payload<{ uuid: string }>(await api('/locations/create', { method: 'POST', body })),
  edit: async (uuid: string, body: Record<string, unknown>): Promise<void> => void (await api(`/locations/${uuid}/edit`, { method: 'PUT', body })),
  deleteCheck: async (uuid: string): Promise<DeleteCheck> => payload<DeleteCheck>(await api(`/locations/${uuid}/delete/check`)),
  remove: async (uuid: string): Promise<void> => void (await api(`/locations/${uuid}/delete`, { method: 'DELETE' })),
}
