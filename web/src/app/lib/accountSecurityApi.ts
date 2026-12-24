import { api } from '@/app/lib/api'

/**
 * The signed-in user's own sign-in details and security (Profile), the page a sign-in email's links open, and the page
 * the emailed link to set a new password opens (an administrator's reset, or "It wasn't me"). A new
 * email or phone is confirmed with a code sent to it; a new username needs the password. Every sign-in has a
 * second step: a code sent by email, or an authenticator app's code once one is set up.
 */
export interface TwoFactorSetup {
  secret: string
  otpauth_url: string
  /** The QR code the app scans, as a data URL. */
  qr_svg: string
}

export interface TrustedDevice {
  id: number
  device_name: string | null
  ip: string | null
  last_used_at: string | null
  trusted_since: string | null
  expires_at: string
}

export type SignInAlertState = 'valid' | 'used' | 'expired' | 'invalid'
export type SignInAlertAction = 'sign_out' | 'not_me'

export interface SignInAlert {
  state: SignInAlertState
  action?: SignInAlertAction | null
  signed_in_at?: string
  ip?: string | null
  place?: string | null
  device_name?: string | null
  trusted?: boolean
}

export type NewPasswordState = 'ready' | 'used' | 'expired' | 'invalid'

export interface NewPasswordLink {
  state: NewPasswordState
  password_min_length: number
}

interface Envelope<T> {
  data: T
}

export type ContactField = 'email' | 'phone'

export const accountSecurityApi = {
  /** Sends a code to the new email or phone; nothing changes until confirmContact. */
  startContact: (field: ContactField, value: string, password: string) => api<Envelope<{ field: ContactField; sent_to: string; expires_in_minutes: number }>>('/profile/contact', { method: 'POST', body: { field, value, password } }).then((r) => r.data),
  confirmContact: (code: string) => api('/profile/contact/confirm', { method: 'POST', body: { code } }),
  changeUsername: (username: string, password: string) => api('/profile/username', { method: 'PUT', body: { username, password } }),
  startTwoFactor: () => api<Envelope<TwoFactorSetup>>('/profile/two-factor', { method: 'POST' }).then((r) => r.data),
  confirmTwoFactor: (code: string) => api<Envelope<{ recovery_codes: string[] }>>('/profile/two-factor/confirm', { method: 'POST', body: { code } }).then((r) => r.data.recovery_codes),
  newRecoveryCodes: (password: string) => api<Envelope<{ recovery_codes: string[] }>>('/profile/two-factor/recovery-codes', { method: 'POST', body: { password } }).then((r) => r.data.recovery_codes),
  disableTwoFactor: (password: string) => api('/profile/two-factor/disable', { method: 'POST', body: { password } }),
  trustedDevices: () => api<Envelope<TrustedDevice[]>>('/profile/trusted-devices').then((r) => r.data),
  forgetDevice: (id: number) => api(`/profile/trusted-devices/${id}`, { method: 'DELETE' }),
  forgetAllDevices: () => api('/profile/trusted-devices', { method: 'DELETE' }),
  /** Public: the sign-in email's token is the only key. */
  signInAlert: (token: string) => api<Envelope<SignInAlert>>('/auth/sign-in-alert', { method: 'POST', body: { token } }).then((r) => r.data),
  actOnSignInAlert: (token: string, action: SignInAlertAction) => api('/auth/sign-in-alert/act', { method: 'POST', body: { token, action } }),
  /** Public: whether the emailed link to set a new password still works, and the length the rule asks for. */
  checkNewPassword: (token: string) => api<Envelope<NewPasswordLink>>('/auth/new-password/check', { query: { token } }).then((r) => r.data),
  /** Refused with 422: on `password` by the rule, or with `data.state` when the link no longer works. */
  setNewPassword: (token: string, password: string, again: string) => api('/auth/new-password', { method: 'POST', body: { token, password, password_confirmation: again } }),
}
