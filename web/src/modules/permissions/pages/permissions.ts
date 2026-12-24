import { api } from '@/app/lib/api'

/** One row of GET /permissions/list: the permission in words, with how many roles grant it and users hold it. */
export interface PermissionRow {
  uuid: string
  name: string
  title: string
  module: string
  description: string | null
  roles_count: number
  users_count: number
}

/** A role that grants a permission (a row of GET /permissions/{uuid}/roles). */
export interface GrantingRole {
  uuid: string
  name: string
  holders_count: number
}

/** A user who holds a permission through a role or a grant, once however many of their locations give it. */
export interface Holder {
  uuid: string
  name: string
}

const ALL = { params: { paginate: false } }
const rows = <T>(r: unknown): T[] => {
  const d = (r as { data?: unknown })?.data
  if (Array.isArray(d)) return d as T[]
  const inner = (d as { data?: unknown })?.data
  return Array.isArray(inner) ? (inner as T[]) : []
}

export async function grantingRoles(uuid: string, signal?: AbortSignal): Promise<GrantingRole[]> {
  return rows<GrantingRole>(await api(`/permissions/${uuid}/roles`, { query: ALL, signal }))
}

export async function holders(uuid: string, signal?: AbortSignal): Promise<Holder[]> {
  const list = rows<{ user?: { uuid?: string; name?: string } | null }>(await api(`/permissions/${uuid}/user-locations`, { query: ALL, signal }))
  const seen = new Map<string, Holder>()
  for (const r of list) if (r.user?.uuid && !seen.has(r.user.uuid)) seen.set(r.user.uuid, { uuid: r.user.uuid, name: r.user.name ?? '' })
  return [...seen.values()].sort((a, b) => a.name.localeCompare(b.name))
}
