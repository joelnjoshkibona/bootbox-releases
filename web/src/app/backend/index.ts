import { api, apiHooks } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'
import type { ApiMenu } from '@/app/lib/menus'
import type { ListResponse } from '@/app/composables/useListQuery'
import type { MyOrg } from '@/app/stores/org'
import type { Backend, BackendOverrides, ConfirmInput, LoginInput, LoginResponse, PendingStep, ProfileAnswer, SessionResponse, AuthUser, ViewAsCurrent, ActingAsCurrent } from './types'

export type * from './types'

/*
 * the web app reaches its backend only through this adapter. The default is the kit's own API, so a product
 * that keeps api/ changes nothing. A product whose API already exists adds src/backend/index.ts (product code):
 *
 *   export default defineBackend({ login, confirm, profile, organizations, menus, contextHeaders, capabilities: { … } })
 *
 * Every part it leaves out stays the kit's own.
 */

/** The kit's own API (Bootbox api/). */
export const kitBackend: Backend = {
  async login(input: LoginInput) {
    return payload<LoginResponse>(await api('/auth/login', { method: 'POST', body: input }))
  },
  async confirm(step: PendingStep, input: ConfirmInput) {
    return payload<SessionResponse>(await api('/auth/otp/confirm', { method: 'POST', body: { login_token: step.login_token, ...input } }))
  },
  async resend(step: PendingStep) {
    await api('/auth/otp/resend', { method: 'POST', body: { login_token: step.login_token } })
  },
  async logout() {
    await api('/auth/logout', { method: 'POST', quiet: true })
  },
  async profile(): Promise<ProfileAnswer> {
    const res = payload<{ user?: AuthUser; permissions?: string[]; view_as?: ViewAsCurrent | null; acting_as?: ActingAsCurrent[] } & Partial<AuthUser>>(await api('/profile'))
    const user = (res.user ?? res) as AuthUser
    const list = res.permissions ?? (user.permissions as string[] | undefined) ?? []
    return { user, permissions: Array.isArray(list) ? list : [], view_as: res.view_as ?? (user.view_as as ViewAsCurrent | null | undefined) ?? null, acting_as: Array.isArray(res.acting_as) ? res.acting_as : Array.isArray(user.acting_as) ? (user.acting_as as ActingAsCurrent[]) : [] }
  },
  async organizations() {
    const res = payload<{ data: MyOrg[] } | MyOrg[]>(await api('/organizations/mine'))
    return Array.isArray(res) ? res : (res.data ?? [])
  },
  async enter(slug: string, openLast: boolean | null) {
    await api('/organizations/enter', { method: 'POST', body: { slug, open_last: openLast } })
  },
  async menus() {
    const res = await api<{ data?: ApiMenu[] } | ApiMenu[]>('/menus/mine')
    return Array.isArray(res) ? res : (res.data ?? [])
  },
  async list<T>(endpoint: string, query: Record<string, unknown>, signal: AbortSignal) {
    return payload<ListResponse<T>>(await api(endpoint, { query, signal }))
  },
  async ping() {
    await api('/organizations/mine')
  },
  capabilities: {
    createOrganizations: true,
    serverDrafts: true,
    media: true,
    search: true,
    notifications: true,
    viewAs: true,
    accessRequests: true,
    securitySettings: true,
    approvals: true,
    platformStats: true,
    locationExtras: true,
    twoFactor: true,
  },
}

/** A product's adapter: the kit's own backend with the parts the product replaces. */
export function defineBackend(overrides: BackendOverrides): Backend {
  return { ...kitBackend, ...overrides, capabilities: { ...kitBackend.capabilities, ...overrides.capabilities } } as Backend
}

let current: Backend | null = null

/** The backend the app talks to: the kit's own until start-up installs the product's (./product.ts). */
export function backend(): Backend {
  return current ?? kitBackend
}

/** Uses this backend from now on and wires its header and answer hooks into the API client (start-up, tests). */
export function setBackend(next: Backend | null): Backend {
  current = next
  const b = backend()
  apiHooks.contextHeaders = b.contextHeaders ?? null
  apiHooks.check = b.check ?? null
  return b
}

/** Start-up: uses the product's backend, if it has one, and wires its hooks before the first request. */
export function installBackend(product: Backend | null): Backend {
  return setBackend(product)
}
