/**
 * the build inside the Android app (phone/scripts/build-web.sh sets VITE_APP=1). The app keeps you signed in:
 * Android may close it at any time, and a session-only token would sign the user out each time.
 */
export const IS_APP: boolean = import.meta.env.VITE_APP === '1'

/** the app's own version (NATIVEPHP_APP_VERSION, baked in by build-web.sh), compared with GET /app/version. */
export const APP_VERSION: string = import.meta.env.VITE_APP_VERSION || '0.0.0'
/** The app's build number (NATIVEPHP_APP_VERSION_CODE, baked in by build-web.sh); empty outside the app. */
export const APP_BUILD: string = import.meta.env.VITE_APP_BUILD || ''

/**
 * Asks the app's native side for something (NativePHP's bridge, POST /_native/api/call on the app's own server) and
 * answers its data, or null: always in a browser, where there is no such server.
 */
export async function nativeCall<T = Record<string, unknown>>(method: string, params: Record<string, unknown> = {}): Promise<T | null> {
  if (!IS_APP) return null
  try {
    const res = await fetch('/_native/api/call', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ method, params }) })
    if (!res.ok) return null
    const body = (await res.json()) as { data?: T & { data?: T } }
    return body.data?.data ?? body.data ?? null
  } catch {
    return null
  }
}
