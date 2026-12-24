import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { backend } from '@/app/backend'
import type { ActingAsCurrent, AuthUser, PendingStep, SessionResponse, ViewAsCurrent } from '@/app/backend/types'
import { api, apiContext } from '@/app/lib/api'
import { useOrgStore } from '@/app/stores/org'
import { setLanguage } from '@/app/i18n/language'

/** Storage keys. */
export const TOKEN_KEY = 'bootbox.token'
export const DEVICE_KEY = 'bootbox.device'

export type { ActingAsCurrent, AuthUser, PendingStep, ViewAsCurrent } from '@/app/backend/types'

/**
 * Work a module must do while the user is still signed in, before the sign-out ends the session (a product's module
 * revoking a device it registered, for example). logout() waits for each, in the order they were added; one that fails
 * does not stop the sign-out. Answers a function that takes it off again.
 */
const beforeLogout = new Set<() => unknown>()
export function onBeforeLogout(fn: () => unknown): () => void {
  beforeLogout.add(fn)
  return () => beforeLogout.delete(fn)
}

export type LoginOutcome = { kind: 'step'; step: PendingStep } | { kind: 'session'; open_org: string | null }

/** Reads a value from storage, tolerating blocked storage (private windows, previews). */
function read(store: 'local' | 'session', key: string): string | null {
  try {
    return (store === 'local' ? localStorage : sessionStorage).getItem(key)
  } catch {
    return null
  }
}
function write(store: 'local' | 'session', key: string, value: string | null) {
  try {
    const s = store === 'local' ? localStorage : sessionStorage
    if (value === null) s.removeItem(key)
    else s.setItem(key, value)
  } catch {
    /* storage blocked: the session lasts for this page only */
  }
}

export const useAuthStore = defineStore('auth', () => {
  const token = ref<string | null>(read('local', TOKEN_KEY) ?? read('session', TOKEN_KEY))
  const user = ref<AuthUser | null>(null)
  const permissions = ref<string[]>([])
  const pending = ref<PendingStep | null>(null)
  const profileLoaded = ref(false)
  /** The organization the loaded profile and permissions belong to (they differ per organization). */
  const profileOrg = ref<string | null>(null)
  /** The open View as session, if any: permissions and menus then belong to the viewed user or role. */
  const viewAs = ref<ViewAsCurrent | null>(null)
  /** whom the user acts as now (the banner). */
  const actingAs = ref<ActingAsCurrent[]>([])
  /** What was typed in the sign-in identifier, offered again on the forgot-password screen. */
  const identifierHint = ref('')
  apiContext.token = token.value

  const signedIn = computed(() => !!token.value)
  const can = (permission: string) => permissions.value.includes(permission)
  /** A Core feature (calendar, view_as, api_keys, invitations…) the product has on; one the server does not name is on. */
  const feature = (name: string) => user.value?.features?.[name] !== false
  /** An action (its permission name) that waits for approval for this user here: its button says "Request to …". The server decides. */
  const waits = (permission: string) => user.value?.waits_for_approval?.includes(permission) ?? false
  /** Two-step verification is on for this account (the profile carries when it was confirmed). */
  const twoFactorOn = computed(() => !!user.value?.two_factor_confirmed_at)

  function setToken(value: string | null, remember: boolean) {
    token.value = value
    apiContext.token = value
    write('local', TOKEN_KEY, value && remember ? value : null)
    write('session', TOKEN_KEY, value && !remember ? value : null)
  }

  /** The 30-day trusted-device token, sent on every later sign-in so step two can be skipped. */
  function deviceToken(): string | null {
    return read('local', DEVICE_KEY)
  }

  function applySession(s: SessionResponse, remember: boolean, rememberDevice = false) {
    setToken(s.token, remember)
    user.value = s.user
    pending.value = null
    if (rememberDevice && s.device_token) write('local', DEVICE_KEY, s.device_token)
  }

  /** Step 1. Returns the next screen: a second step, or straight in when this device is trusted. */
  async function login(username: string, password: string, remember: boolean, extra?: Record<string, string | null>): Promise<LoginOutcome> {
    const device = deviceToken()
    const res = await backend().login({ username, password, remember, ...(device ? { device_token: device } : {}), ...(extra && Object.keys(extra).length ? { extra } : {}) })
    if (res.next === 'totp' || res.next === 'email_otp') {
      const step: PendingStep = { login_token: res.login_token, next: res.next, masked_email: 'masked_email' in res ? res.masked_email : undefined, remember }
      if (res.code_length) step.code_length = res.code_length
      if ('recovery' in res && res.recovery !== undefined) step.recovery = res.recovery
      pending.value = step
      return { kind: 'step', step }
    }
    applySession(res, remember)
    return { kind: 'session', open_org: res.open_org ?? null }
  }

  /** Step 2: an authenticator code, an email code or a recovery code. Returns the organization to open, if any. */
  async function confirm(input: { code?: string; recovery_code?: string; remember_device: boolean }): Promise<string | null> {
    const step = pending.value
    if (!step) throw new Error('No sign-in in progress')
    const res = await backend().confirm(step, input)
    applySession(res, step.remember, input.remember_device)
    return res.open_org ?? null
  }

  /** A sign-in method's one-time code (Google), swapped for the session. Returns the organization to open, if any. */
  async function signInWith(method: string, code: string): Promise<string | null> {
    const res = (await api<{ data: SessionResponse }>(`/auth/${method}/exchange`, { method: 'POST', body: { code } })).data
    applySession(res, true)
    return res.open_org ?? null
  }

  /** Sends a fresh email code (email OTP only). */
  async function resend(): Promise<void> {
    const step = pending.value
    if (!step) throw new Error('No sign-in in progress')
    await backend().resend(step)
  }

  /** Effective permissions come back with the profile, for the current organization (X-Organization). */
  async function loadProfile(): Promise<void> {
    const res = await backend().profile()
    user.value = res.user
    // the language the user chose, on any device, wins over this browser's
    if (typeof res.user?.language === 'string') setLanguage(res.user.language, { keep: true })
    permissions.value = res.permissions
    viewAs.value = res.view_as
    actingAs.value = res.acting_as ?? []
    profileOrg.value = apiContext.organization
    profileLoaded.value = true
  }

  /** Forgets the session locally (401, sign-out). The trusted-device token stays: it belongs to the device. */
  function clear() {
    setToken(null, false)
    user.value = null
    permissions.value = []
    pending.value = null
    profileLoaded.value = false
    profileOrg.value = null
    viewAs.value = null
    actingAs.value = []
    identifierHint.value = '' // the sign-in box never shows the previous user's identifier on a shared computer
    useOrgStore().clear()
    apiContext.organization = null
    apiContext.locationId = null
  }

  async function logout(): Promise<void> {
    for (const fn of [...beforeLogout]) {
      try {
        await fn()
      } catch {
        /* a module's own clean-up never keeps the user signed in */
      }
    }
    try {
      if (token.value) await backend().logout()
    } catch {
      /* the token may already be dead; signing out locally is what matters */
    }
    clear()
  }

  return { token, user, permissions, pending, profileLoaded, profileOrg, viewAs, actingAs, identifierHint, signedIn, twoFactorOn, deviceToken, can, waits, feature, login, confirm, signInWith, resend, loadProfile, logout, clear }
})
