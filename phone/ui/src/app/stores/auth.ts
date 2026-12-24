import { defineStore } from 'pinia'
import { ALL, APP_NAME, ON_PHONE, THIS_PHONE_TOKEN, forgetRemembered, remembered } from '@/app/lib/thisPhone'
import { computed, ref } from 'vue'
import { apiContext } from '@/app/lib/api'
import { IS_APP } from '@/app/lib/native'
import { backend } from '@/app/backend'
import type { AuthUser, LoginResponse, PendingStep, SessionResponse, ViewAsCurrent } from '@/app/backend'
import { useOrgStore } from '@/app/stores/org'
import { setLang } from '@/app/lib/systemLang'

/** Storage keys. */
export const TOKEN_KEY = 'bootbox.token'
export const DEVICE_KEY = 'bootbox.device'
/** The remembered device's row among the trusted devices, so Trusted devices can say which one is this phone. */
export const DEVICE_ID_KEY = 'bootbox.device.id'

export type { AuthUser, PendingStep, ViewAsCurrent } from '@/app/backend'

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
  // on-the-phone mode has no sign-in; the app is always "this phone"
  const token = ref<string | null>(ON_PHONE ? THIS_PHONE_TOKEN : (read('local', TOKEN_KEY) ?? read('session', TOKEN_KEY)))
  const user = ref<AuthUser | null>(null)
  const permissions = ref<string[]>([])
  const pending = ref<PendingStep | null>(null)
  const profileLoaded = ref(false)
  /** The organization the loaded profile and permissions belong to (they differ per organization). */
  const profileOrg = ref<string | null>(null)
  /** The open View as session, if any: permissions and menus then belong to the viewed user or role. */
  const viewAs = ref<ViewAsCurrent | null>(null)
  /** What was typed in the sign-in identifier, offered again on the forgot-password screen. */
  const identifierHint = ref('')
  apiContext.token = token.value

  const signedIn = computed(() => !!token.value)
  const can = (permission: string) => permissions.value.includes(permission) || permissions.value.includes(ALL)
  /** An action (its permission name) that waits for approval for this user here: it is asked for, not done. The server decides. */
  const waits = (permission: string) => user.value?.waits_for_approval?.includes(permission) ?? false
  /** An authenticator app gives this account's sign-in code (else a code by email: two-step is always on). */
  const twoFactorOn = computed(() => !!user.value?.has_two_factor || !!user.value?.two_factor_confirmed_at)
  /** The organization asks everyone to use an authenticator app, so it cannot be stopped here. */
  const twoFactorRequired = computed(() => !!user.value?.require_2fa)

  function setToken(value: string | null, remember: boolean) {
    remember ||= IS_APP // a phone app stays signed in, as users expect of one
    token.value = value
    apiContext.token = value
    write('local', TOKEN_KEY, value && remember ? value : null)
    write('session', TOKEN_KEY, value && !remember ? value : null)
  }

  /** The 30-day trusted-device token, sent on every later sign-in so step two can be skipped. */
  function deviceToken(): string | null {
    return read('local', DEVICE_KEY)
  }

  /** This device's row among the trusted devices, when it was remembered at sign-in. */
  function deviceId(): number | null {
    const id = Number(read('local', DEVICE_ID_KEY))
    return Number.isInteger(id) && id > 0 ? id : null
  }

  /** This device was forgotten (Trusted devices): its next sign-in asks for the code, so its token is no use. */
  function forgetThisDevice() {
    write('local', DEVICE_KEY, null)
    write('local', DEVICE_ID_KEY, null)
  }

  function applySession(s: SessionResponse, remember: boolean, rememberDevice = false) {
    setToken(s.token, remember)
    user.value = s.user
    pending.value = null
    if (rememberDevice && s.device_token) {
      write('local', DEVICE_KEY, s.device_token)
      write('local', DEVICE_ID_KEY, s.device_id ? String(s.device_id) : null)
    }
  }

  /** Step 1. Returns the next screen: a second step, or straight in when this device is trusted. */
  async function login(username: string, password: string, remember: boolean, extra?: Record<string, string | null>): Promise<LoginOutcome> {
    const device = deviceToken()
    const res: LoginResponse = await backend().login({ username, password, remember, ...(device ? { device_token: device } : {}), ...(extra && Object.keys(extra).length ? { extra } : {}) })
    if (res.next === 'totp' || res.next === 'email_otp' || res.next === 'sms_code') {
      const step: PendingStep = {
        login_token: res.login_token,
        next: res.next,
        masked_email: 'masked_email' in res ? res.masked_email : undefined,
        masked_phone: 'masked_phone' in res ? res.masked_phone : undefined,
        code_length: res.code_length,
        recovery: 'recovery' in res ? res.recovery : undefined,
        remember,
      }
      pending.value = step
      return { kind: 'step', step }
    }
    applySession(res, remember)
    return { kind: 'session', open_org: res.open_org ?? null }
  }

  /** A sign-in method (Google) came back with its one-time code: a session, with no second step. Returns the organization to open. */
  async function signInWith(method: string, code: string): Promise<string | null> {
    const finish = backend().finishSignIn
    if (!finish) throw new Error('This backend has no sign-in methods')
    const res = await finish(method, code)
    applySession(res, true)
    return res.open_org ?? null
  }

  /** Step 2: an authenticator code, an email code or a recovery code. Returns the organization to open, if any. */
  async function confirm(input: { code?: string; recovery_code?: string; remember_device: boolean }): Promise<string | null> {
    const step = pending.value
    if (!step) throw new Error('No sign-in in progress')
    const res: SessionResponse = await backend().confirm(step, input)
    applySession(res, step.remember, input.remember_device)
    return res.open_org ?? null
  }

  /** Sends a fresh code (an email or SMS code). */
  async function resend(): Promise<void> {
    const step = pending.value
    if (!step) throw new Error('No sign-in in progress')
    await backend().resend(step)
  }

  /** Effective permissions come back with the profile, for the current organization (X-Organization). */
  async function loadProfile(): Promise<void> {
    if (ON_PHONE) {
      user.value = { name: APP_NAME, email: '' } as AuthUser
      permissions.value = [ALL]
      profileOrg.value = apiContext.organization
      profileLoaded.value = true
      return
    }
    const res = await remembered(`profile.${apiContext.organization}`, () => backend().profile())
    user.value = res.user
    // the language the user chose, here or on the website, wins over this phone's
    if (typeof res.user?.language === 'string') setLang(res.user.language)
    permissions.value = Array.isArray(res.permissions) ? res.permissions : []
    viewAs.value = res.view_as ?? null
    profileOrg.value = apiContext.organization
    profileLoaded.value = true
  }

  /** Forgets the session locally (401, sign-out). The trusted-device token stays: it belongs to the device. */
  function clear() {
    // nobody signs out of this phone; without its token every page would be refused (the guard sends it to a
    // sign-in the phone does not have), so the app could no longer change page at all
    setToken(ON_PHONE ? THIS_PHONE_TOKEN : null, false)
    user.value = null
    permissions.value = []
    pending.value = null
    profileLoaded.value = false
    profileOrg.value = null
    viewAs.value = null
    identifierHint.value = '' // the sign-in box never shows the previous user's identifier on a shared computer
    useOrgStore().clear()
    apiContext.organization = null
    apiContext.locationId = null
  }

  async function logout(): Promise<void> {
    if (ON_PHONE) return // nobody signs out of this phone
    forgetRemembered()
    try {
      if (token.value) await backend().logout()
    } catch {
      /* the token may already be dead; signing out locally is what matters */
    }
    clear()
  }

  return { token, user, permissions, pending, profileLoaded, profileOrg, viewAs, identifierHint, signedIn, twoFactorOn, twoFactorRequired, deviceToken, deviceId, forgetThisDevice, can, waits, login, confirm, signInWith, resend, loadProfile, logout, clear }
})
