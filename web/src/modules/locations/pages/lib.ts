import type { FilterField } from '@/components/app/list-toolbar'
import { registerStatusMap } from '@/components/app/status-pill'
import { apiSelectFetcher } from '@/app/composables/useSelectLabels'
import { backend } from '@/app/backend'
import type { ListResponse } from '@/app/composables/useListQuery'
import { i18n } from '@/app/i18n'
import { api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'

/** Location type icons by the location type's code (prototype LTYPES). */
export const TYPE_ICON: Record<string, string> = { ORG: 'Building2', ORGANIZATION: 'Building2', COMPANY: 'Building2', ZONE: 'Map', BRANCH: 'Store', WAREHOUSE: 'Warehouse', OFFICE: 'Briefcase' }
/** The translated name of a location type, or the server's own label for a type added by the organization. */
export function typeLabel(code?: string | null, label?: string | null): string {
  const key = `locations.types.${(code ?? '').toUpperCase()}`
  const g = i18n.global as unknown as { t: (k: string) => string; te: (k: string) => boolean }
  if (code && g.te(key)) return g.t(key)
  return label ? label.charAt(0).toUpperCase() + label.slice(1).toLowerCase() : '–'
}
export const typeIcon = (code?: string | null) => TYPE_ICON[(code ?? '').toUpperCase()] ?? 'MapPin'

/** Status ids of the statuses table (StatusesModel). */
export const STATUS_ACTIVE = '1'
export const STATUS_INACTIVE = '3'

/** Prototype LSTAT. */
registerStatusMap('locationStatus', {
  active: { label: 'locations.status.active', cls: 'bg-c1/15 text-foreground', dot: 'bg-c1' },
  inactive: { label: 'locations.status.inactive', cls: 'bg-muted text-muted-foreground', dot: 'bg-muted-foreground/60' },
})

export interface TreeRow {
  id: number
  uuid: string
  parent_id: number | null
  name: string
  code: string
  location_type_id: number
  type: string | null
  type_code: string | null
  region: string | null
  status_id: number
  status: 'active' | 'inactive'
  is_root: boolean
  users_count: number
  users: { uuid: string; name: string; initials: string }[]
  matched: boolean
}

export interface TreeResponse {
  data: TreeRow[]
  meta?: Record<string, number>
  filterFields?: FilterField[]
  counts?: { all: number; active: number; inactive: number }
  kpis?: { locations: number; active: number; branches: number; users_assigned: number }
}

export interface Ref {
  id: number | string
  uuid?: string
  label: string
  sub?: string | null
}

export interface LocationView {
  id: number
  uuid: string
  name: string
  code: string
  slug?: string | null
  is_root: boolean
  parent_id: number | null
  location_type_id: number
  status_id: number
  address: string | null
  district: string | null
  region: string | null
  phone: string | null
  email: string | null
  latitude: string | number | null
  longitude: string | number | null
  opening_hours: string | null
  directions: string | null
  created_at: string
  updated_at: string
  location_type: (Ref & { code: string }) | null
  parent: Ref | null
  status: (Ref & { key: 'active' | 'inactive' }) | null
  country: Ref | null
  photo: string | null
  ancestors: (Ref & { reachable: boolean })[]
  /** This location and everything under it: the parent picker leaves them out. */
  subtree_ids: number[]
  children: { id: number; uuid: string; name: string; code: string; type_code: string | null; status: 'active' | 'inactive'; users_count: number }[]
  counts: { users_here: number; users_total: number; descendants: number; children: number }
  team: { uuid: string; name: string; initials: string; is_primary: boolean; roles: string[]; main_role: string | null }[]
  created_by: { name: string; email: string | null } | null
  updated_by: { name: string; email: string | null } | null
}

export interface UserRow {
  /** The assignment (user_locations) uuid; null on an inherited row. */
  uuid: string | null
  user: { id: number; uuid: string; name: string; email: string | null; initials: string }
  main_role: { id: number; name: string; key: string } | null
  roles_here: { id: number; uuid: string; name: string }[]
  granted: string[]
  denied: string[]
  is_primary: boolean
  since: string | null
  source?: { uuid: string; name: string; reachable: boolean }
  sources?: { uuid: string; name: string; reachable: boolean }[]
  /** Where the assignment is: here, or at a location above (an inherited row). */
  assigned?: 'here' | 'above'
}

/** GET /locations/{uuid}/users with the list contract: a page of users, the counts of the quick tabs and the custom roles. */
export interface UsersResponse extends ListResponse<UserRow> {
  counts: { all: number; here: number; above: number }
  roles: { id: number; uuid: string; name: string; description: string | null; permissions_count: number }[]
  /** Everyone assigned here, whatever the page, search and filters show (the Assign dialog leaves them out). */
  here_user_ids: number[]
}

export interface PreviewRow {
  name: string
  label: string
  module: string
  allowed: boolean
  sources: unknown[]
  source_text: string[]
  denied_here: boolean
}

export interface TypeOption {
  value: string | number
  label: string
  icon: string
  code: string
}

let typesCache: Promise<TypeOption[]> | null = null
/** Location types a user can pick (the organization type is the root's and never offered). Cached per page load. */
export function locationTypeOptions(): Promise<TypeOption[]> {
  typesCache ??= apiSelectFetcher('LocationTypes', { per_page: 50 })
    .then((res) =>
      res.data
        .filter((o) => !/^organi[sz]ation$/i.test(o.label))
        .map((o) => ({ value: o.value, label: o.label.charAt(0).toUpperCase() + o.label.slice(1).toLowerCase(), icon: typeIcon(o.label), code: o.label.toUpperCase() })),
    )
    .catch(() => {
      typesCache = null
      return []
    })
  return typesCache
}

export const unwrap =<T>(res: unknown): T => payload<T>(res)

/** One page of a location's history: `data` rows (action, user, created_at, changed_fields_summary) and whether more follow. */
export interface LocationActivityPage {
  data?: Record<string, unknown>[]
  pagination?: { has_more?: boolean }
}

/** The assignment body: custom roles (keys) at the location, primary flag, and optional grant/deny overrides. */
export interface AssignmentBody {
  roles: string[]
  is_primary?: boolean
  granted_permissions?: string[]
  denied_permissions?: string[]
}

/**
 * where the Locations pages get their data. The kit's own API is the default; a backend adapter may replace any
 * part (`modules.Locations`) and answer in these shapes (`uuid` is the record's key in the backend's own terms).
 */
export interface LocationsClient {
  /** The whole tree in one page (the list contract plus counts and kpis). */
  tree(query: Record<string, unknown>, signal: AbortSignal): Promise<TreeResponse>
  view(key: string, signal?: AbortSignal): Promise<LocationView>
  /** The new location's key. */
  create(body: Record<string, unknown>): Promise<{ uuid: string }>
  edit(key: string, body: Record<string, unknown>): Promise<void>
  activity(key: string, page: number, perPage: number, signal?: AbortSignal): Promise<LocationActivityPage>
  /** The Users tab's scoped list. */
  users(key: string, query: Record<string, unknown>, signal?: AbortSignal): Promise<UsersResponse>
  assign(key: string, body: { user_id: string | number } & AssignmentBody): Promise<void>
  updateAssignment(assignmentKey: string, body: AssignmentBody | Record<string, unknown>): Promise<void>
  removeAssignment(assignmentKey: string): Promise<void>
  previewAssignment(assignmentKey: string, body: AssignmentBody, signal?: AbortSignal): Promise<PreviewRow[]>
}

export const kitLocationsClient: LocationsClient = {
  /** The API answers `{ status, data: { data, meta, filterFields } }`; the tree is asked for whole (params[tree]). */
  tree: async (query, signal) => {
    const params = { ...((query.params as Record<string, unknown>) ?? {}), tree: true }
    return unwrap<TreeResponse>(await api('/locations/list', { query: { ...query, params }, signal }))
  },
  view: async (key, signal) => unwrap<LocationView>(await api(`/locations/${key}/view`, { signal })),
  create: async (body) => unwrap<{ uuid: string }>(await api('/locations/create', { method: 'POST', body })),
  edit: async (key, body) => void (await api(`/locations/${key}/edit`, { method: 'PUT', body })),
  activity: async (key, page, perPage, signal) => api<LocationActivityPage>(`/locations/${key}/activity`, { query: { page, per_page: perPage }, signal }),
  users: async (key, query, signal) => unwrap<UsersResponse>(await api(`/locations/${key}/users`, { query, signal })),
  assign: async (key, body) => void (await api(`/locations/${key}/assignments`, { method: 'POST', body })),
  updateAssignment: async (assignmentKey, body) => void (await api(`/user-locations/${assignmentKey}`, { method: 'PUT', body })),
  removeAssignment: async (assignmentKey) => void (await api(`/user-locations/${assignmentKey}`, { method: 'DELETE' })),
  previewAssignment: async (assignmentKey, body, signal) => {
    // The list answers `{ data: [...] }`; payload() leaves an array `data` wrapped.
    const raw = await api<{ data?: PreviewRow[] } | PreviewRow[]>(`/user-locations/${assignmentKey}/permissions-preview`, { method: 'POST', quiet: true, body, signal })
    const rows = Array.isArray(raw) ? raw : raw?.data
    return Array.isArray(rows) ? rows : []
  },
}

/** The Locations client for the backend in use. */
export function locationsClient(): LocationsClient {
  return { ...kitLocationsClient, ...backend().modules?.Locations }
}

/** Kept for the pages: the tree as a list fetcher, the view and the users list. */
export const locationsApi = {
  tree: (_ep: string, query: Record<string, unknown>, signal: AbortSignal): Promise<TreeResponse> => locationsClient().tree(query, signal),
  view: (key: string, signal?: AbortSignal) => locationsClient().view(key, signal),
  users: (key: string, query: Record<string, unknown>, signal?: AbortSignal) => locationsClient().users(key, query, signal),
}

/** The full edit body the endpoint requires, from a tree row or a view, with overrides. */
export function editBody(l: { name: string; code: string; location_type_id: number; parent_id: number | null; status_id: number }, over: Record<string, unknown> = {}) {
  const body: Record<string, unknown> = { name: l.name, code: l.code, location_type_id: l.location_type_id, status_id: l.status_id, ...over }
  if (l.parent_id !== null) body.parent_id = l.parent_id
  return body
}
