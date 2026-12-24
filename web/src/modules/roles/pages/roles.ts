import type { MenuNode } from '@/components/app/sidebar'
import type { ListResponse } from '@/app/composables/useListQuery'
import { backend } from '@/app/backend'
import { api, ApiError } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'
import type { ContextBody } from '@/app/forms'

/** One row of GET /roles/list, or GET /roles/{uuid}/view: the role with its counts. */
export interface RoleRow {
  id: number
  uuid: string
  name: string
  description: string | null
  /** 'system' = a main role, 'custom' = given at a location. */
  role_type: string
  permissions?: string[]
  perms_count: number
  perms_total: number
  holders_count: number
  /** First holders' names, for the AvatarStack (list rows only). */
  holders_preview?: string[]
  menus_visible: number
  menus_total: number
  /** The Owner role (always every permission). */
  locked: boolean
  is_main: boolean
  /** A main role's key (the platform's or a product's); null for a custom role. */
  main_key?: string | null
  created_at?: string
  updated_at?: string
  creator?: { name?: string } | null
  updater?: { name?: string } | null
}

export interface RoleKpis {
  roles: number
  main: number
  custom: number
  users: number
  with_custom_role: number
  direct_grants: number
}

/** GET /roles/{uuid}/holders. */
export interface RoleHolder {
  uuid: string
  name: string
  initials: string
  email: string | null
  phone: string | null
  main_role: string | null
  locations: { uuid: string; name: string }[]
  /** The user's direct grants (permission names) at their primary location. */
  direct: string[]
  direct_count: number
}

/** GET /roles/catalog: the permissions an organization role may hold and the global menu tree. */
export interface RoleCatalog {
  permissions: { name: string; label: string; module: string; menu?: string; menu_icon?: string }[]
  menus: MenuNode[]
}

/** Activity entry as /roles/{uuid}/activity sends it (RolesActivityListService). */
export interface RoleActivityEntry {
  id: number
  action: string
  user: { name?: string }
  created_at: string
  permissions?: { added: string[]; removed: string[] }
  fields?: string[]
}

export const isLocked = (r: Pick<RoleRow, 'locked'>) => r.locked
export const isMain = (r: Pick<RoleRow, 'role_type'>) => r.role_type === 'system'

/** One page of a role's history: entries and whether more follow. */
export interface RoleActivityPage {
  data?: RoleActivityEntry[]
  pagination?: { has_more?: boolean }
}

/**
 * where the Roles pages get their data. The kit's own API is the default; a backend adapter may replace any part
 * (`modules.Roles`) and answer in these shapes (`uuid` is the role's key in the backend's own terms).
 */
export interface RolesClient {
  /** A page of roles, with the KPI figures beside the rows. */
  list(query: Record<string, unknown>, signal: AbortSignal): Promise<ListResponse<RoleRow> & { kpis?: RoleKpis }>
  /** Every role with its permissions (the Start from and Copy from pickers). */
  all(signal?: AbortSignal): Promise<RoleRow[]>
  view(key: string, signal?: AbortSignal): Promise<RoleRow>
  holders(key: string, signal?: AbortSignal): Promise<RoleHolder[]>
  holdersPage(key: string, query: Record<string, unknown>, signal?: AbortSignal): Promise<HoldersPage>
  catalog(): Promise<RoleCatalog>
  savePermissions(key: string, permissions: string[]): Promise<RoleRow>
  duplicate(key: string): Promise<RoleRow>
  create(body: { name: string; description?: string; start_from?: string; permissions?: string[] } & ContextBody): Promise<RoleRow>
  edit(key: string, body: { name: string; description: string } & ContextBody): Promise<RoleRow>
  activity(key: string, page: number, perPage: number, signal?: AbortSignal): Promise<RoleActivityPage>
}

export const kitRolesClient: RolesClient = {
  list: async (query, signal) => payload(await api('/roles/list', { query, signal })),
  all: async (signal) => (await api<{ data: { data: RoleRow[] } }>('/roles/list', { query: { params: { paginate: 'false' } }, signal })).data.data,
  view: async (key, signal) => payload<RoleRow>(await api(`/roles/${key}/view`, { signal })),
  holders: async (key, signal) => (await api<{ data: RoleHolder[] }>(`/roles/${key}/holders`, { signal })).data,
  holdersPage: async (key, query, signal) => payload<HoldersPage>(await api(`/roles/${key}/holders`, { query, signal })),
  catalog: async () => (await api<{ data: RoleCatalog }>('/roles/catalog')).data,
  savePermissions: async (key, permissions) => payload<RoleRow>(await api(`/roles/${key}/permissions`, { method: 'PUT', body: { permissions } })),
  duplicate: async (key) => payload<RoleRow>(await api(`/roles/${key}/duplicate`, { method: 'POST' })),
  create: async (body) => payload<RoleRow>(await api('/roles/create', { method: 'POST', body })),
  edit: async (key, body) => payload<RoleRow>(await api(`/roles/${key}/edit`, { method: 'PUT', body })),
  activity: async (key, page, perPage, signal) => api<RoleActivityPage>(`/roles/${key}/activity`, { query: { page, per_page: perPage }, signal }),
}

/** The Roles client for the backend in use. */
export function rolesClient(): RolesClient {
  return { ...kitRolesClient, ...backend().modules?.Roles }
}

export const roleView = (key: string, signal?: AbortSignal) => rolesClient().view(key, signal)
export const roleHolders = (key: string, signal?: AbortSignal) => rolesClient().holders(key, signal)
/** The Users tab's page of holders: the list contract with search, the direct filter, sort and pages. */
export const roleHoldersPage = (key: string, query: Record<string, unknown>, signal?: AbortSignal) => rolesClient().holdersPage(key, query, signal)
export interface HoldersPage extends ListResponse<RoleHolder> {
  counts: { all: number }
}
let catalog: Promise<RoleCatalog> | null = null
/** The catalog changes only with a release, so one load per page visit is enough. */
export const roleCatalog = (fresh = false): Promise<RoleCatalog> => {
  if (!catalog || fresh) catalog = rolesClient().catalog().catch((e) => ((catalog = null), Promise.reject(e)))
  return catalog
}
export const saveRolePermissions = (key: string, permissions: string[]) => rolesClient().savePermissions(key, permissions)
export const duplicateRole = (key: string) => rolesClient().duplicate(key)
export const createRole = (body: { name: string; description?: string; start_from?: string; permissions?: string[] } & ContextBody) => rolesClient().create(body)
export const editRole = (key: string, body: { name: string; description: string } & ContextBody) => rolesClient().edit(key, body)

/** Every role of the organization with its permissions (the Start from and Copy from pickers). */
export const loadAllRoles = (signal?: AbortSignal): Promise<RoleRow[]> => rolesClient().all(signal)

/** First validation message of a field (the API sends `errors: { field: [msg] }`). */
export function fieldError(e: unknown, field: string): string | undefined {
  return e instanceof ApiError ? e.errors?.[field]?.[0] : undefined
}
