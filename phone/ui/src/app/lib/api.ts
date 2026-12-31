import { ApiError } from '@/app/lib/apiError'
import { isHeld, type Held } from '@/app/lib/held'
import { refusal, SaveRefused } from '@/app/lib/refused'
import { IS_APP } from '@/app/lib/native'
import { logRequest, newRequestId } from '@/app/lib/requestLog'
import { isTwoStepRefusal } from '@/app/lib/twoStepOwed'
/**
 * The phone app's API client for the Bootbox API (FRONTEND_RULES → "Backend contract").
 * Every call carries the bearer token, the organization (X-Organization) and, when set,
 * the location context (X-Location-Id). Sign-in and the org switcher fill the context.
 */
export interface ApiContext {
  token: string | null
  organization: string | null
  locationId: number | null
  /** The language the app shows (its code), sent as Accept-Language: the API answers in it unless the user chose one. */
  language?: string | null
}

export const apiContext: ApiContext = { token: null, organization: null, locationId: null, language: null }

/**
 * Hooks the app installs: a 401 on a signed-in request signs the user out (the auth store); a successful write
 * (POST, PUT, PATCH, DELETE) may have raised an alert, so the bell reloads (OrgLayout).
 */
export const apiHooks: {
  /** Told which request was refused, so the app can log it. */
  onUnauthorized: ((path?: string) => void) | null
  /** the organization refused its data until the user sets up an authenticator app: the app opens that step. */
  onTwoStepRequired: ((path: string) => void) | null
  onWrite: ((path: string, method: string) => void) | null
  /** whether a request got an answer (any status) or none at all (no network, server out of reach). */
  onNetwork: ((answered: boolean) => void) | null
  /** a backend that names the organization and location its own way sends these headers in their place. */
  contextHeaders: ((ctx: ApiContext) => Record<string, string>) | null
  /** turns a 2xx answer into a failure, for a backend that reports errors inside a 200. */
  check: ((status: number, json: unknown) => ApiError | null) | null
  /** a save that waits for approval (app/lib/held.ts): asks the user, and sends it again with their note when they want it asked for. */
  onHeld: ((held: Held, send: (note: string) => Promise<unknown>) => Promise<unknown>) | null
  /** a save the server refuses with a reason of its own (app/lib/refused.ts): shows the user its message. */
  onRefused: ((message: string) => void) | null
} = { onUnauthorized: null, onTwoStepRequired: null, onWrite: null, onNetwork: null, contextHeaders: null, check: null, onHeld: null, onRefused: null }

export const API_URL: string = import.meta.env.VITE_API_URL ?? '/api'

export { ApiError }

/** The last request the server failed (5xx): a screen that shows its own words for a failure adds this Reference. */
export const lastFailure = { reference: '', at: 0 }

const withReference = async (message: string, reference: string) => {
  const { i18n } = await import('@/app/i18n')
  return `${message} ${(i18n.global as unknown as { t: (k: string, p: Record<string, unknown>) => string }).t('phone.common.reference', { id: reference })}`
}

type Query = Record<string, unknown>

/** Builds a Laravel-style query string: arrays as key[]=v, objects as key[sub]=v (filters, params). */
export function toQuery(query: Query, prefix = ''): string {
  const parts: string[] = []
  for (const [k, v] of Object.entries(query)) {
    if (v === undefined || v === null || v === '') continue
    const key = prefix ? `${prefix}[${k}]` : k
    if (Array.isArray(v)) v.forEach((x) => parts.push(`${encodeURIComponent(`${key}[]`)}=${encodeURIComponent(String(x))}`))
    else if (typeof v === 'object') parts.push(toQuery(v as Query, key))
    else parts.push(`${encodeURIComponent(key)}=${encodeURIComponent(typeof v === 'boolean' ? (v ? '1' : '0') : String(v))}`)
  }
  return parts.filter(Boolean).join('&')
}

/** The auth / organization / location headers every call carries (also used by streaming clients that can't go through api()). */
export function apiHeaders(accept = 'application/json'): Record<string, string> {
  const headers: Record<string, string> = { Accept: accept }
  if (apiContext.language) headers['Accept-Language'] = apiContext.language
  if (apiContext.token) headers.Authorization = `Bearer ${apiContext.token}`
  if (apiHooks.contextHeaders) return Object.assign(headers, apiHooks.contextHeaders(apiContext))
  if (apiContext.organization) headers['X-Organization'] = apiContext.organization
  if (apiContext.locationId) headers['X-Location-Id'] = String(apiContext.locationId)
  return headers
}

/** `quiet`: a write the user did not ask for (a draft, a read mark, a sync), so a refusal of it says nothing. */
export async function api<T = unknown>(path: string, options: { method?: string; query?: Query; body?: unknown; signal?: AbortSignal; raw?: boolean; quiet?: boolean } = {}): Promise<T> {
  const qs = options.query ? toQuery(options.query) : ''
  const headers = apiHeaders()
  const method = (options.method ?? 'GET').toUpperCase()
  // a backend of the product's own may refuse a header it does not know, so it gets none; the line is logged all the same
  const id = newRequestId()
  if (!apiHooks.contextHeaders) headers['X-Request-ID'] = id
  const began = performance.now()

  let body: BodyInit | undefined
  if (options.body instanceof FormData) body = options.body
  else if (options.body !== undefined) {
    headers['Content-Type'] = 'application/json'
    body = JSON.stringify(options.body)
  }

  // The app's web view prefers its own cache to the network, even for a 503 answered while the server was being updated, so
  // in the app every read asks for a new address and is never answered from that cache.
  const fresh = IS_APP && method === 'GET' ? `_=${Date.now()}` : ''
  const query = [qs, fresh].filter(Boolean).join('&')

  let res: Response
  try {
    // a path may carry its own query (`/approvals/gate?action=…`): the rest joins it
    res = await fetch(`${API_URL}${path}${query ? `${path.includes('?') ? '&' : '?'}${query}` : ''}`, { method, headers, body, signal: options.signal })
  } catch (e) {
    if (!options.signal?.aborted) {
      logRequest(method, path, null, performance.now() - began, id)
      apiHooks.onNetwork?.(false)
    }
    throw e
  }
  logRequest(method, path, res.status, performance.now() - began, id)
  apiHooks.onNetwork?.(true)
  if (options.raw) return res as unknown as T
  const json = await res.json().catch(() => null)
  if (res.status === 401 && apiContext.token) apiHooks.onUnauthorized?.(path)
  if (isTwoStepRefusal(res.status, json)) apiHooks.onTwoStepRequired?.(path)
  const asking = !!(options.body && typeof options.body === 'object' && '_approval' in options.body)
  if (apiHooks.onHeld && !asking && isHeld(res.status, json?.data)) {
    return apiHooks.onHeld(json.data, (note) => api(path, { ...options, body: { ...(options.body as object | undefined), _approval: { note } } })) as Promise<T>
  }
  // before signing in there is nothing to save: those screens keep their own words
  const refused = method !== 'GET' && !options.quiet && apiContext.token ? refusal(res.status, json) : null
  if (refused && apiHooks.onRefused) {
    apiHooks.onRefused(refused)
    throw new SaveRefused(refused)
  }
  if (!res.ok) {
    const failed5xx = res.status >= 500
    if (failed5xx) Object.assign(lastFailure, { reference: id, at: Date.now() })
    const message = json?.message ?? res.statusText
    throw new ApiError(res.status, failed5xx ? await withReference(message, id) : message, json?.errors ?? json?.data ?? {}, json?.data ?? null, id)
  }
  const failed = apiHooks.check?.(res.status, json)
  if (failed) throw failed
  if (method !== 'GET') apiHooks.onWrite?.(path, method)
  return json as T
}
