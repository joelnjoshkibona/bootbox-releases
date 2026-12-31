import { api, apiHooks, API_URL } from '@/app/lib/api'
import { IS_APP } from '@/app/lib/native'
import { payload } from '@/app/lib/payload'
import type { ApiMenu } from '@/app/lib/menus'
import type { ListResponse } from '@/app/composables/useListQuery'
import type { MyOrg } from '@/app/stores/org'
import type { AppVersion } from '@/app/lib/appUpdate'
import type { WorkflowStatus } from '@/app/lib/workflowStatuses'
import type { NotificationRow } from '@/modules/notifications/api'
import type { AuthUser, Backend, BackendOverrides, ConfirmInput, HomeFigure, LoginInput, LoginResponse, PendingStep, ProfileAnswer, SessionResponse, SignInMethod, TrustedDevice, TwoFactorSetup, ViewAsCurrent } from './types'

export type * from './types'

/*
 * the phone app reaches its backend only through this adapter (the phone's twin of the web's). The default
 * is the kit's own API, so a product that keeps api/ changes nothing. A product whose API already exists adds
 * phone/ui/src/backend/index.ts (product code):
 *
 *   export default defineBackend({ login, confirm, profile, organizations, menus, list, contextHeaders, check, capabilities: { … } })
 *
 * Every part it leaves out stays the kit's own. API paths are known here, in app/data, and in the screens of the kit's own
 * modules on the kit's API (approvals, notifications, users, settings, the home page); no store, composable, shell
 * part or sign-in screen calls the API with a path (tests/unit/backend.spec.ts).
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
  async workflowStatuses(workflow: string) {
    return (await api<{ data?: WorkflowStatus[] }>('/workflow-statuses', { query: { workflow } })).data ?? []
  },
  async profile(): Promise<ProfileAnswer> {
    const res = payload<{ user?: AuthUser; permissions?: string[]; view_as?: ViewAsCurrent | null } & Partial<AuthUser>>(await api('/profile'))
    const user = (res.user ?? res) as AuthUser
    const list = res.permissions ?? (user.permissions as string[] | undefined) ?? []
    return { user, permissions: Array.isArray(list) ? list : [], view_as: res.view_as ?? (user.view_as as ViewAsCurrent | null | undefined) ?? null }
  },
  async saveLanguage(code: string) {
    await api('/profile/language', { method: 'PUT', quiet: true, body: { language: code } })
  },
  async checkForm(module, lock, hide) {
    const res = await api<{ data: { locked?: Record<string, never>; hidden?: Record<string, never> } }>(`/${module.replace(/([a-z0-9])([A-Z])/g, '$1-$2').toLowerCase()}/create/check`, { query: { lock, hide } })
    return { locked: res.data.locked ?? {}, hidden: res.data.hidden ?? {} }
  },
  async signInMethods() {
    const res = payload<{ data?: SignInMethod[] } | SignInMethod[]>(await api('/auth/methods', { query: { from: 'phone' } }))
    return Array.isArray(res) ? res : (res.data ?? [])
  },
  async startSignIn(method: string, redirect: string | null) {
    // the app's own server opens the system's sign-in browser (a provider refuses a web view); a browser just goes
    if (IS_APP) {
      const r = await fetch('/app/sign-in', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ method, redirect }) })
      if (!r.ok) throw new Error(`The sign-in browser did not open (${r.status})`)
      return
    }
    window.location.assign(`${API_URL}/auth/${encodeURIComponent(method)}/redirect?from=phone${redirect ? `&redirect=${encodeURIComponent(redirect)}` : ''}`)
  },
  async finishSignIn(method: string, code: string) {
    return payload<SessionResponse>(await api(`/auth/${encodeURIComponent(method)}/exchange`, { method: 'POST', body: { code } }))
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
  async slugAvailable(slug: string) {
    return !!payload<{ available: boolean }>(await api('/organizations/slug-available', { query: { slug } })).available
  },
  async createOrganization(input: { name: string; slug: string; accent: string }) {
    return payload<MyOrg>(await api('/organizations/create', { method: 'POST', body: input }))
  },
  async list<T>(endpoint: string, query: Record<string, unknown>, signal: AbortSignal) {
    return payload<ListResponse<T>>(await api(endpoint, { query, signal }))
  },
  async ping() {
    await api('/organizations/mine')
  },
  async select(module: string, query: Record<string, unknown>, signal?: AbortSignal) {
    return api<unknown>(`/select/${module}`, { query, signal })
  },
  async notifications(limit: number, signal?: AbortSignal) {
    const r = (await api(`/my-notifications?limit=${limit}`, { signal })) as { data?: NotificationRow[]; unread?: number }
    return { items: Array.isArray(r?.data) ? r.data : [], unread: typeof r?.unread === 'number' ? r.unread : 0 }
  },
  async figures() {
    const r = (await api('/dashboard/figures')) as { data?: HomeFigure[] }
    return Array.isArray(r?.data) ? r.data : []
  },
  async markNotificationRead(uuid: string) {
    await api(`/notifications/${uuid}/mark-read`, { method: 'PUT', quiet: true })
  },
  async registerDevice(token: string, deviceName: string) {
    await api('/device-tokens/register', { method: 'POST', quiet: true, body: { token, platform: 'android', device_name: deviceName } })
  },
  async removeDevice(token: string) {
    await api('/device-tokens/remove', { method: 'DELETE', quiet: true, body: { token } })
  },
  async appVersion() {
    return payload<AppVersion>(await api('/app/version', { query: { _: Date.now() } }))
  },
  async syncPush(changes: unknown[]) {
    return payload<{ results: { status: string }[] }>(await api('/sync/push', { method: 'POST', quiet: true, body: { changes } }))
  },
  async syncChanges(since: string | null) {
    return payload<{ changes: unknown[]; cursor: string; has_more: boolean }>(await api('/sync/changes', { query: since ? { since } : {} }))
  },
  async forgotPassword(channel: string, identifier: string) {
    await api('/auth/forgot-password', { method: 'POST', body: { channel, recovery_identifier: identifier } })
  },
  // The kit's API resets by code (kit 2.6.3): a 6-digit code to the email or phone, then the code with the new password
  async sendResetCode(identifier: string) {
    const channel = identifier.includes('@') ? 'email' : 'phone'
    const r = payload<{ code_length?: number; password_min_length?: number }>(await api('/auth/forgot-password', { method: 'POST', body: { channel, recovery_identifier: identifier } }))
    return { code_length: r?.code_length ?? 6, password_min_length: r?.password_min_length }
  },
  async resetPassword(identifier: string, code: string, password: string) {
    // the screen has already checked the two passwords match
    await api('/auth/reset-password', { method: 'POST', body: { recovery_identifier: identifier, code, password, password_confirmation: password } })
  },
  account: {
    async saveName(name) {
      await api('/profile/update', { method: 'PUT', body: { name } })
    },
    async changeUsername(username, password) {
      await api('/profile/username', { method: 'PUT', body: { username, password } })
    },
    async startContact(field, value, password) {
      return payload<{ sent_to: string; expires_in_minutes: number }>(await api('/profile/contact', { method: 'POST', body: { field, value, password } }))
    },
    async confirmContact(code) {
      await api('/profile/contact/confirm', { method: 'POST', body: { code } })
    },
    async changePassword(current, password) {
      await api('/profile/password', { method: 'PUT', body: { current_password: current, password, password_confirmation: password } })
    },
    async startTwoFactor() {
      return payload<TwoFactorSetup>(await api('/profile/two-factor', { method: 'POST' }))
    },
    async confirmTwoFactor(code) {
      return payload<{ recovery_codes: string[] }>(await api('/profile/two-factor/confirm', { method: 'POST', body: { code } })).recovery_codes ?? []
    },
    async newRecoveryCodes(password) {
      return payload<{ recovery_codes: string[] }>(await api('/profile/two-factor/recovery-codes', { method: 'POST', body: { password } })).recovery_codes ?? []
    },
    async disableTwoFactor(password) {
      await api('/profile/two-factor/disable', { method: 'POST', body: { password } })
    },
    async trustedDevices() {
      const r = await api<{ data?: TrustedDevice[] }>('/profile/trusted-devices')
      return Array.isArray(r?.data) ? r.data : []
    },
    async forgetDevice(id) {
      await api(id === undefined ? '/profile/trusted-devices' : `/profile/trusted-devices/${id}`, { method: 'DELETE' })
    },
  },
  capabilities: {
    organizations: true,
    serverMenus: true,
    notifications: true,
    approvals: true,
    push: true,
    sync: true,
    forgotPassword: true,
    twoFactor: true,
    drafts: true,
    media: true,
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

/** Shorthand for the shell: does the backend serve this part? */
export const has = (part: keyof Backend['capabilities']): boolean => backend().capabilities[part]
