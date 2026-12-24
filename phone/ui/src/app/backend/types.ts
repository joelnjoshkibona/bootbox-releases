import type { ApiContext, ApiError } from '@/app/lib/api'
import type { NotificationRow } from '@/modules/notifications/api'
import type { ApiMenu } from '@/app/lib/menus'
import type { ListResponse } from '@/app/composables/useListQuery'
import type { MyOrg } from '@/app/stores/org'
import type { AppVersion } from '@/app/lib/appUpdate'
import type { DataLayer, MediaFiles } from '@/app/data'

/*
 * the phone app reaches its backend through one adapter, the phone's twin of the web's, with the same
 * interface. These are the shapes the app works with; an adapter for another API turns that API's answers into them.
 */

export interface AuthUser {
  uuid: string
  name: string
  username: string | null
  email: string | null
  phone: string | null
  /** GET /profile: at least one active push device is registered for this user. */
  has_push_device?: boolean
  /** GET /profile: the actions, by permission name, that wait for approval for this user in this organization. */
  waits_for_approval?: string[]
  /** GET /profile: the language the user chose (null: none, so this phone's). */
  language?: string | null
  /** GET /profile: this organization requires an authenticator app this user, signed in with a password, has not set up yet. */
  two_step_owed?: boolean
  [key: string]: unknown
}

/** GET /profile → view_as: who the admin is looking at while View as is open. */
export interface ViewAsCurrent {
  mode: 'user' | 'role'
  name: string
  email: string | null
  role: string | null
  role_label: string | null
  custom_roles: string[]
  location: { uuid: string; name: string } | null
  started_at: string | null
}

/** The second sign-in step. `sms_code` is a code sent by SMS (a backend of its own). */
export type StepKind = 'totp' | 'email_otp' | 'sms_code'

export interface PendingStep {
  login_token: string
  next: StepKind
  masked_email?: string
  /** Where an SMS code went, e.g. "•••• 120" (the step says where the code went). */
  masked_phone?: string
  /** "Keep me signed in" as chosen on the sign-in screen: decides where the token is kept. */
  remember: boolean
  /** How many digits the code has (default 6). */
  code_length?: number
  /** Whether a recovery code may be used instead (default true for an authenticator). */
  recovery?: boolean
}

export interface SessionResponse {
  token: string
  expires_at?: string | null
  device_token?: string | null
  /** The remembered device's own row among the trusted devices (the account's Trusted devices marks "This phone" by it). */
  device_id?: number | null
  user: AuthUser
  open_org: string | null
}

/** Step one's answer: a second step, or the session itself (a trusted device). */
export type LoginResponse =
  | { next: 'totp'; login_token: string; code_length?: number; recovery?: boolean }
  | { next: 'email_otp'; login_token: string; masked_email?: string; code_length?: number }
  | { next: 'sms_code'; login_token: string; masked_phone?: string; code_length?: number }
  | (SessionResponse & { next?: 'done' })

export interface LoginInput {
  username: string
  password: string
  remember: boolean
  device_token?: string
  /** the sign-in form's fields other modules add (extendModule('Auth', { signIn })), by key */
  extra?: Record<string, string | null>
}

/** A way to sign in besides the password (Google), as the server offers it to the phone. */
export interface SignInMethod {
  key: string
  label: string
}

export interface ConfirmInput {
  code?: string
  recovery_code?: string
  remember_device: boolean
}

/** The profile for the current organization: who, what they may do, and View as. */
export interface ProfileAnswer {
  user: AuthUser
  permissions: string[]
  view_as: ViewAsCurrent | null
}

/** Setting up an authenticator app: the key to type, the otpauth:// link that opens the app with it, a QR for another device. */
export interface TwoFactorSetup {
  secret: string
  otpauth_url: string
  /** The QR code as an image address (a data URL). */
  qr_svg: string
}

/** A phone or browser that skips the sign-in code for 30 days. */
export interface TrustedDevice {
  id: number
  device_name: string | null
  ip: string | null
  last_used_at: string | null
  expires_at: string | null
}

/**
 * The signed-in user's own account (Profile): their details, password, two-step verification and trusted devices. A new
 * email or phone is confirmed by a code sent to it, and a new username, email or phone asks for the password first.
 */
export interface AccountBackend {
  saveName(name: string): Promise<void>
  changeUsername(username: string, password: string): Promise<void>
  /** Sends a code to the new email or phone; nothing changes until confirmContact. */
  startContact(field: 'email' | 'phone', value: string, password: string): Promise<{ sent_to: string; expires_in_minutes: number }>
  confirmContact(code: string): Promise<void>
  /** Signs out the user's other phones and browsers. */
  changePassword(current: string, password: string): Promise<void>
  startTwoFactor(): Promise<TwoFactorSetup>
  /** Turns the app on with its first code; answers the recovery codes, shown once. */
  confirmTwoFactor(code: string): Promise<string[]>
  newRecoveryCodes(password: string): Promise<string[]>
  disableTwoFactor(password: string): Promise<void>
  trustedDevices(): Promise<TrustedDevice[]>
  /** Forgets one device, or every one when no id is given. */
  forgetDevice(id?: number): Promise<void>
}

/** The phone shell parts that need a backend feature; a part whose feature is missing is left out, never shown broken. */
export interface BackendCapabilities {
  /** Several organizations: the picker and the switcher. Without it the one organization opens at once. */
  organizations: boolean
  /** The menu comes from the backend (GET /menus/mine); without it the drawer is the modules' own links. */
  serverMenus: boolean
  /** The bell and the inbox. */
  notifications: boolean
  /** Approvals: the waiting list and the decision sheet. */
  approvals: boolean
  /** Push registration (device tokens). */
  push: boolean
  /** Sync mode; without it a sync build falls back to connected. */
  sync: boolean
  /** "Forgot password?" on sign-in: a reset link by email or SMS, or a reset by code (sendResetCode / resetPassword). */
  forgotPassword: boolean
  /** Two-step verification settings and trusted devices. */
  twoFactor: boolean
  /** Drafts kept on the server; without it they stay on the phone. */
  drafts: boolean
  /** The Media library (uploads). */
  media: boolean
}

/** One page of the user's notifications, and the unread count of all of them. */
export interface NotificationsPage {
  items: NotificationRow[]
  unread: number
}

/** One of Home's figures: a number, what it counts, and its change in percent when there is one to compare with. */
export interface HomeFigure {
  key: string
  label: string
  icon: string
  value: number | string
  hint?: string | null
  trend?: number | null
}

export interface Backend {
  login(input: LoginInput): Promise<LoginResponse>
  confirm(step: PendingStep, input: ConfirmInput): Promise<SessionResponse>
  resend(step: PendingStep): Promise<void>
  /** Ends the session on the server; the app forgets it locally whatever happens. */
  logout(): Promise<void>
  profile(): Promise<ProfileAnswer>
  /** Keeps the user's language on their profile, so the website speaks it too. Optional: without it, on this phone only. */
  saveLanguage?: (code: string) => Promise<void>
  /** The other ways to sign in the server offers the phone (none until it knows the app's deep link). Optional: none. */
  signInMethods?: () => Promise<SignInMethod[]>
  /** Opens a method in the system's sign-in browser; it comes back to /login/<method>?code=… */
  startSignIn?: (method: string, redirect: string | null) => Promise<void>
  /** Swaps the one-time code a method came back with for a session. */
  finishSignIn?: (method: string, code: string) => Promise<SessionResponse>
  /**
   * Checks a form's fixed fields before it opens (a form opened with settings, src/app/forms.ts): the kit's API answers
   * GET /{module}/create/check with each as it found it, or refuses. Optional: without it a lock is taken as asked.
   */
  checkForm?: (module: string, lock: Record<string, string | number>, hide: Record<string, string | number>) => Promise<{ locked: Record<string, { value: string | number; uuid?: string | null; label: string }>; hidden: Record<string, { value: string | number; uuid?: string | null; label: string }> }>
  /**
   * The records of the product's modules when connected: list, view, save, remove and actions (app/data's DataLayer),
   * and the files of media columns. Optional, part by part: a part left out speaks to the kit's API. Phone and sync
   * modes keep the phone's own copy; sync speaks to the server through syncPush and syncChanges.
   */
  data?: Partial<DataLayer>
  media?: Partial<MediaFiles>
  organizations(): Promise<MyOrg[]>
  /** Enters an organization; `openLast` null leaves the "open at start" choice as it was. */
  enter(slug: string, openLast: boolean | null): Promise<void>
  menus(): Promise<ApiMenu[]>
  /** Creating an organization from the switcher (capability organizations). */
  slugAvailable(slug: string): Promise<boolean>
  createOrganization(input: { name: string; slug: string; accent: string }): Promise<MyOrg>
  /** One page of a list, in the list contract. */
  list<T>(endpoint: string, query: Record<string, unknown>, signal: AbortSignal): Promise<ListResponse<T>>
  /** A small request that needs no organization: does the API answer? */
  ping(): Promise<void>
  /** The options of a picker (GET /select/{module} on the kit's API). */
  select(module: string, query: Record<string, unknown>, signal?: AbortSignal): Promise<unknown>
  /** The user's notifications (the bell) and marking one read. */
  notifications(limit: number, signal?: AbortSignal): Promise<NotificationsPage>
  markNotificationRead(uuid: string): Promise<void>
  /** Home's figures, those the user may see (GET /dashboard/figures on the kit's API). Optional: without it, the modules' own (`homeFigures`) alone. */
  figures?: () => Promise<HomeFigure[]>
  /** Push: register and forget this phone's device token. */
  registerDevice(token: string, deviceName: string): Promise<void>
  removeDevice(token: string): Promise<void>
  /**
   * a workflow's statuses (GET /workflow-statuses on the kit's API). Optional: without it the phone uses the
   * statuses the module declares.
   */
  workflowStatuses?: (workflow: string) => Promise<import('@/app/lib/workflowStatuses').WorkflowStatus[]>
  /** The newest app version on the download page. */
  appVersion(): Promise<AppVersion>
  /** Sync mode: send the queued changes, then fetch what changed since the cursor. */
  syncPush(changes: unknown[]): Promise<{ results: { status: string }[] }>
  syncChanges(since: string | null): Promise<{ changes: unknown[]; cursor: string; has_more: boolean }>
  /** Forgot password by link (a backend that sends one): the kit's own API resets by code, below. */
  forgotPassword(channel: string, identifier: string): Promise<void>
  /** A reset by code (capability forgotPassword): the kit's API, and any backend that sends a code instead of a link. */
  sendResetCode?: (identifier: string) => Promise<{ masked_phone?: string; code_length?: number; password_min_length?: number } | void>
  resetPassword?: (identifier: string, code: string, password: string) => Promise<void>
  /** The headers that carry the organization and location, in place of X-Organization / X-Location-Id. */
  contextHeaders?: (ctx: ApiContext) => Record<string, string>
  /** Turns an answer that looks fine (2xx) into a failure, for an API that reports errors inside a 200. */
  check?: (status: number, json: unknown) => ApiError | null
  /** The user's own account on Profile (details, password; two-step and trusted devices with capability twoFactor). Optional: without it Profile has none of these rows. */
  account?: AccountBackend
  /** Forgot password lives elsewhere (the existing app): the sign-in screen links there instead. */
  forgotPasswordUrl?: string | null
  capabilities: BackendCapabilities
}

/** What a product passes to defineBackend(): any part it leaves out is the kit's own. */
export type BackendOverrides = Partial<Omit<Backend, 'capabilities'>> & { capabilities?: Partial<BackendCapabilities> }
