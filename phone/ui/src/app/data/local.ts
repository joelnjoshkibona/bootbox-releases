import { appLog } from '@/app/device/log'
import { routePattern } from '@/app/lib/requestLog'
import { ApiError, toQuery } from '@/app/lib/api'
import { IS_APP } from '@/app/lib/native'

/**
 * The phone's own server: /api/local/* on the app's Laravel, which serves this interface, so the address is
 * the page's own. The answers are shaped like the API's ({ status, code, message, data }); this returns `data`.
 */
export const BASE = `${(import.meta.env.VITE_LOCAL_URL as string | undefined) ?? ''}/api/local`

export async function local<T = unknown>(path: string, options: { method?: string; query?: Record<string, unknown>; body?: unknown; signal?: AbortSignal } = {}): Promise<T> {
  const method = options.method ?? 'GET'
  // the app's web view prefers its own cache; a read always asks again (as api() does)
  const qs = [options.query ? toQuery(options.query) : '', IS_APP && method === 'GET' ? `_=${Date.now()}` : ''].filter(Boolean).join('&')
  const headers: Record<string, string> = { Accept: 'application/json' }
  let body: BodyInit | undefined
  if (options.body instanceof FormData) body = options.body
  else if (options.body !== undefined) {
    headers['Content-Type'] = 'application/json'
    body = JSON.stringify(options.body)
  }
  const res = await fetch(`${BASE}${path}${qs ? `${path.includes('?') ? '&' : '?'}${qs}` : ''}`, { method, headers, body, signal: options.signal })
  const json = await res.json().catch(() => null)
  // the phone's own server failed: its reason is the php line above this one in the log
  if (res.status >= 500) appLog.error('local', `${method} ${routePattern(path)} ${res.status}`)
  if (!res.ok) throw new ApiError(res.status, json?.message ?? res.statusText, json?.errors ?? {}, json?.data ?? null)
  return (json?.data ?? null) as T
}
