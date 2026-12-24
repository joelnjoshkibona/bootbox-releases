import type { ApiContext, ApiError } from '@/app/lib/api'
import type { ApiMenu } from '@/app/lib/menus'
import type { DraftsClient } from '@/app/composables/useDraft'
import type { SelectFetcher } from '@/app/composables/useSelectLabels'
import type { ListResponse } from '@/app/composables/useListQuery'
import type { MyOrg } from '@/app/stores/org'
import type { LogsClient } from '@/app/lib/logs'
import type { QueueClient } from '@/app/lib/queue'
import type { LocationsClient } from '@/modules/locations/pages/lib'
import type { UsersClient } from '@/modules/users/pages/client'
import type { RolesClient } from '@/modules/roles/pages/roles'

/*
 * the web app reaches its backend through one adapter. These are the shapes the app works with; an adapter for
 * another API turns that API's answers into them.
 */

export interface AuthUser {
  uuid: string
  name: string
  username: string | null
  email: string | null
  phone: string | null
  /** GET /profile: at least one active push device is registered for this user. */
  has_push_device?: boolean
  /** GET /profile: the Minimum Password Length setting, for the Profile page's password hint. */
  password_min_length?: number
  /** GET /profile: sign-in asks for an authenticator app's code (else a code sent by email). */
  has_two_factor?: boolean
  /** GET /profile: this organization asks every user to use an authenticator app (stopping it is then not offered). */
  require_2fa?: boolean
  /** GET /profile: it does, and this user signed in with a password and has no app yet: the setup step comes first. */
  two_step_owed?: boolean
  /** GET /profile: the actions, by permission name, that wait for approval for this user in this organization. */
  waits_for_approval?: string[]
  /** GET /profile: the features a product switched on or off (config/modules.php); a missing one is on. */
  features?: Record<string, boolean>
  /** GET /profile: the language the user chose (null: none, so the browser's), and the product's languages. */
  language?: string | null
  languages?: { code: string; name: string }[]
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

export interface PendingStep {
  login_token: string
  next: 'totp' | 'email_otp'
  masked_email?: string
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
  user: AuthUser
  open_org: string | null
}

/** Step one's answer: a second step, or the session itself (a trusted device). */
export type LoginResponse =
  | { next: 'totp'; login_token: string; code_length?: number; recovery?: boolean }
  | { next: 'email_otp'; login_token: string; masked_email?: string; code_length?: number }
  | (SessionResponse & { next?: 'done' })

export interface LoginInput {
  username: string
  password: string
  remember: boolean
  device_token?: string
  /** the sign-in form's fields other modules add (extendModule('Auth', { signIn })), by key */
  extra?: Record<string, string | null>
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
  /** whom they act as now (empty unless the product turned acting-as on). */
  acting_as?: ActingAsCurrent[]
}

/** one user the signed-in user acts as now, through an accepted delegation. */
export interface ActingAsCurrent {
  uuid: string
  name: string
  until: string | null
  reason: string | null
}

/** The shell parts that need a backend feature; a part whose feature is missing is left out, never shown broken. */
export interface BackendCapabilities {
  /** Create an organization from the switcher. */
  createOrganizations: boolean
  /** Drafts kept on the server; without it they stay in this browser. */
  serverDrafts: boolean
  /** The Media library (uploads, the library dialog). */
  media: boolean
  /** The header search. */
  search: boolean
  /** The bell, the notification settings. */
  notifications: boolean
  viewAs: boolean
  /** Request access on the No access page. */
  accessRequests: boolean
  /** Two-step verification settings and trusted devices in the user menu. */
  securitySettings: boolean
  /** requests waiting for the user's approval, on Home. */
  approvals: boolean
  /** the platform's figures on Home (users, background jobs, notifications). */
  platformStats: boolean
  /** a location's contact, address, ward, photo and directions. */
  locationExtras: boolean
  /** users' two-step verification status in lists and panels. */
  twoFactor: boolean
}

/**
 * the core modules' data, for a backend that has those screens under its own addresses and shapes. Each part
 * left out stays the kit's own. A record's `uuid` in these shapes is its key in the backend's terms (an id is fine).
 */
export interface ModuleClients {
  Logs?: Partial<LogsClient>
  Queue?: Partial<QueueClient>
  Locations?: Partial<LocationsClient>
  Users?: Partial<UsersClient>
  Roles?: Partial<RolesClient>
}

export interface Backend {
  login(input: LoginInput): Promise<LoginResponse>
  confirm(step: PendingStep, input: ConfirmInput): Promise<SessionResponse>
  resend(step: PendingStep): Promise<void>
  /** Ends the session on the server; the app forgets it locally whatever happens. */
  logout(): Promise<void>
  profile(): Promise<ProfileAnswer>
  organizations(): Promise<MyOrg[]>
  /** Enters an organization; `openLast` null leaves the "open at start" choice as it was. */
  enter(slug: string, openLast: boolean | null): Promise<void>
  menus(): Promise<ApiMenu[]>
  /** One page of a list, in the list contract. */
  list<T>(endpoint: string, query: Record<string, unknown>, signal: AbortSignal): Promise<ListResponse<T>>
  /** A small request that needs no organization: does the API answer? */
  ping(): Promise<void>
  /** The headers that carry the organization and location, in place of X-Organization / X-Location-Id. */
  contextHeaders?: (ctx: ApiContext) => Record<string, string>
  /** Turns an answer that looks fine (2xx) into a failure, for an API that reports errors inside a 200. */
  check?: (status: number, json: unknown) => ApiError | null
  /** Forgot password lives elsewhere (the existing app): the sign-in screen links there instead. */
  forgotPasswordUrl?: string | null
  /** Where drafts are kept when the backend has none of its own; the default keeps them in this browser. */
  drafts?: DraftsClient
  /** the core modules' data from this backend (see ModuleClients). */
  modules?: ModuleClients
  /** the options of the kit's pickers (ApiSelect) by module, in place of GET /select/{module}. */
  select?: SelectFetcher
  /** where a kit module's records live in this backend's API, when the path differs (delete check, delete). */
  modulePaths?: Record<string, string>
  capabilities: BackendCapabilities
}

/** What a product passes to defineBackend(): any part it leaves out is the kit's own. */
export type BackendOverrides = Partial<Omit<Backend, 'capabilities'>> & { capabilities?: Partial<BackendCapabilities> }
