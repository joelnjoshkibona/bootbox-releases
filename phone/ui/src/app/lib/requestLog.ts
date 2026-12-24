import { appLog } from '@/app/device/log'

/**
 * One line of the app log for each request to the server: the method, the route pattern, the status or "no connection",
 * the milliseconds and the request id, which the server keeps too, so a phone's line and the server's log can be matched.
 * Never the query, the body or a record's id.
 */

/** A short id for one request: 8 letters or digits (the server takes 8 to 64). */
export function newRequestId(): string {
  const bytes = crypto.getRandomValues(new Uint8Array(4))
  return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('')
}

/**
 * A path without what it names: only plain words are kept, so an id, a code, a token or a file's name becomes {id}.
 * `/requests/0197…/act` is `/requests/{id}/act`.
 */
export function routePattern(path: string): string {
  return path
    .split(/[?#]/)[0]
    .split('/')
    .map((part) => (part === '' || (/^[a-z]+(-[a-z]+)*$/i.test(part) && part.length <= 40) ? part : '{id}'))
    .join('/')
}

/** A request that keeps succeeding (a screen that refreshes itself): the first three, then every tenth. */
const seen = new Map<string, number>()
const FIRST = 3
const EVERY = 10

export function logRequest(method: string, path: string, status: number | null, ms: number, id: string): void {
  const route = `${method} ${routePattern(path)}`
  const line = `${route} ${status ?? 'no connection'} ${Math.round(ms)} ms, request ${id}`
  if (status === null || status >= 500) return appLog.warn('api', line)
  if (status >= 400) return appLog.info('api', line)
  const n = (seen.get(route) ?? 0) + 1
  seen.set(route, n)
  if (n <= FIRST) appLog.info('api', line)
  else if (n % EVERY === 0) appLog.info('api', `${line} (${n} times)`)
}

/** For tests: forget what was counted. */
export const resetRequestLog = () => seen.clear()
