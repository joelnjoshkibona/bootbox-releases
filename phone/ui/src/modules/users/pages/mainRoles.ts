import { api } from '@/app/lib/api'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { MainRoleKey, UserRow } from './types'

/** A row of GET /roles/main: a main role, and whether this product offers it. */
export interface MainRole {
  key: MainRoleKey
  name: string
  description?: string
  owner_only?: boolean
  /** False: the product leaves it out of the pickers; a user who holds it keeps it. */
  offered?: boolean
  /** An invitation starts with it. */
  invite?: boolean
}

/** The platform's own, for as long as the server's list cannot be read. */
const PLATFORM: MainRole[] = ['owner', 'admin', 'editor', 'viewer'].map((key) => ({ key, name: key, owner_only: key === 'owner', invite: key === 'editor' }))

/**
 * The main roles a user may be given, from the server: the platform's and the product's, without those the product leaves
 * out. `load` when a form opens; `offered` for its choices; `starting` is the role an invitation starts with.
 */
export function useMainRoles() {
  const { t, te } = useI18n()
  const roles = ref<MainRole[]>(PLATFORM)
  async function load() {
    try {
      const res = (await api('/roles/main')) as MainRole[] | { data?: MainRole[] }
      const rows = Array.isArray(res) ? res : (res.data ?? [])
      if (rows.length) roles.value = rows
    } catch {
      /* the last list stays; the server checks the choice again */
    }
  }
  /** `held`: the role the user has now, which stays a choice. Only an owner can make an owner. */
  const offered = (isOwner: boolean, held?: MainRoleKey) => roles.value.filter((r) => (r.offered !== false || r.key === held) && (!r.owner_only || isOwner))
  const starting = computed(() => (roles.value.find((r) => r.invite) ?? roles.value.find((r) => r.offered !== false && !r.owner_only))?.key ?? 'viewer')
  /** The platform's roles by their translated names, a product's as it is declared. */
  const nameOf = (r: { key: MainRoleKey; name: string }) => (te(`users.roles.${r.key}`) ? t(`users.roles.${r.key}`) : r.name)
  const saysOf = (r: MainRole) => (te(`phone.usersAndApprovals.roleSays.${r.key}`) ? t(`phone.usersAndApprovals.roleSays.${r.key}`) : (r.description ?? ''))
  /** A user's own role, or null. */
  const roleOf = (u: Pick<UserRow, 'main_role'> | null | undefined) => (u?.main_role ? nameOf({ key: u.main_role.key, name: u.main_role.label }) : null)
  return { roles, load, offered, starting, nameOf, saysOf, roleOf }
}
