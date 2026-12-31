import { backend } from '@/app/backend'
import type { ListResponse } from '@/app/composables/useListQuery'
import { i18n } from '@/app/i18n'
import { api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'
import type { ContextBody } from '@/app/forms'
import { MAIN_ROLES, type InviteResult, type UserRow } from '@/modules/users/pages/types'
import { ref } from 'vue'

/** A main role a user can hold: the platform's four and the product's own, or the backend's own. */
export interface MainRoleOption {
  key: string
  label: string
  /** What the role is for, as its module describes it. */
  description?: string
  /** Only an owner may give it (the kit's owner role). */
  ownerOnly?: boolean
  /** View as may preview it (every main role but the owner). */
  previewable?: boolean
  /** False: the product leaves it out of the pickers; a user who holds it keeps it. */
  offered?: boolean
  /** An invitation starts with it. */
  invite?: boolean
}

/** GET /roles/main row. */
interface MainRoleRow {
  key: string
  name: string
  description: string
  owner_only: boolean
  previewable: boolean
  offered?: boolean
  invite?: boolean
}

/**
 * where the Users pages get their data. The kit's own API is the default; a backend adapter may replace any part
 * (`modules.Users`) and answer in these shapes (`uuid` is the user's key in the backend's own terms).
 */
export interface UsersClient {
  list(query: Record<string, unknown>, signal: AbortSignal): Promise<ListResponse<UserRow>>
  /** One user by key, or null. */
  get(key: string, signal?: AbortSignal): Promise<UserRow | null>
  setMainRole(key: string, mainRole: string): Promise<void>
  invite(input: { contact: string; main_role: string; locations: string[] } & ContextBody): Promise<InviteResult>
  mainRoles(): Promise<MainRoleOption[]>
  /** One user's whole record, with the fields other modules add to a user (the record page; left out, it shows the row). */
  details?(key: string, signal?: AbortSignal): Promise<Record<string, unknown>>
  /** Saves the record page's form: the user's own fields it was given and the fields other modules add. */
  edit?(key: string, body: Record<string, unknown>): Promise<void>
  /** Takes a user out of the organization; their account stays (left out: the user's page offers no Remove). */
  remove?(key: string): Promise<void>
  /**
   * Sends the user a link to set a new password: they are signed out and wait for a new password (left out: the user's
   * page offers no Send a reset link). Fails with 409 while it waits for approval.
   */
  sendResetLink?(key: string): Promise<void>
  /** The locations a user belongs to, with the role at each (the record page's Locations tab). */
  locations?(key: string, signal?: AbortSignal): Promise<UserLocation[]>
}

/** One location a user belongs to. */
export interface UserLocation {
  uuid: string
  name: string
  role: string | null
  primary: boolean
}

/** GET /users/{uuid}/locations row. */
interface UserLocationRow {
  is_primary: boolean
  role?: { name: string } | null
  location: { uuid: string; name: string } | null
}

const g = i18n.global as unknown as { t: (key: string) => string; te: (key: string) => boolean }
const t = (k: string) => g.t(k)
/** The platform's roles keep their translated names; a product's role is named as its module declares it. */
const roleLabel = (key: string, name: string) => (g.te(`users.roles.${key}`) ? g.t(`users.roles.${key}`) : name)

export const kitUsersClient: UsersClient = {
  list: async (query, signal) => payload<ListResponse<UserRow>>(await api('/users/list', { query, signal })),
  get: async (key, signal) => {
    const field = /^\d+$/.test(key) ? 'id' : 'uuid'
    const res = payload<ListResponse<UserRow>>(await api('/users/list', { query: { filters: { [field]: { operator: 'eq', value: key } }, params: { per_page: 1 } }, signal }))
    return res.data?.[0] ?? null
  },
  setMainRole: async (key, mainRole) => void (await api(`/users/${key}/main-role`, { method: 'PUT', body: { main_role: mainRole } })),
  invite: async (input) => payload<InviteResult>(await api('/users/invite', { method: 'POST', body: input })),
  details: async (key, signal) => payload<Record<string, unknown>>(await api(`/users/${key}/view`, { signal })),
  edit: async (key, body) => void (await api(`/users/${key}/edit`, { method: 'PUT', body })),
  remove: async (key) => void (await api(`/users/${key}/remove-from-organization`, { method: 'POST' })),
  sendResetLink: async (key) => void (await api(`/users/${key}/force-reset-password`, { method: 'POST' })),
  locations: async (key, signal) => {
    const res = (await api(`/users/${key}/locations`, { signal })) as UserLocationRow[] | { data?: UserLocationRow[] }
    return (Array.isArray(res) ? res : (res.data ?? [])) // an array answer stays wrapped in { data }
      .filter((r) => r.location)
      .map((r) => ({ uuid: r.location!.uuid, name: r.location!.name, role: r.role?.name ?? null, primary: r.is_primary }))
  },
  mainRoles: async () => {
    try {
      const res = (await api('/roles/main')) as MainRoleRow[] | { data?: MainRoleRow[] }
      const rows = Array.isArray(res) ? res : (res.data ?? []) // an array answer stays wrapped in { data }
      return rows.map((r) => ({ key: r.key, label: roleLabel(r.key, r.name), description: r.description, ownerOnly: r.owner_only, previewable: r.previewable, offered: r.offered, invite: r.invite }))
    } catch {
      return MAIN_ROLES.map((key) => ({ key, label: t(`users.roles.${key}`), ownerOnly: key === 'owner', previewable: key !== 'owner' }))
    }
  },
}

/** The Users client for the backend in use. */
export function usersClient(): UsersClient {
  return { ...kitUsersClient, ...backend().modules?.Users }
}

const roles = ref<MainRoleOption[]>([])
let loading: Promise<MainRoleOption[]> | null = null

/** The main roles a user may be given; `held` is the role they have now, which stays a choice. */
export const offeredRoles = (all: MainRoleOption[], held?: string) => all.filter((r) => r.offered !== false || r.key === held)

/** The main roles, loaded once per page load; `label(key)` names one (the key itself until they arrive). */
export function useMainRoles() {
  loading ??= usersClient()
    .mainRoles()
    .then((r) => (roles.value = r))
    .catch(() => {
      loading = null
      return []
    })
  const label = (key: string | null | undefined) => roles.value.find((r) => r.key === key)?.label ?? key ?? ''
  return { roles, label, ready: loading }
}
