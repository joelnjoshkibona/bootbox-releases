import { ApiError } from '@/app/lib/api'
import { DATA_MODE } from '@/app/data'

/**
 * The phone's data modes, for the shell. On-the-phone mode has no server and no sign-in: the app is "this phone", one organization whose
 * user may do everything. Sync mode works without signal, so the shell's own answers (the organizations, the profile
 * and its permissions) are remembered on the phone and used when the API cannot be reached.
 */
export const ON_PHONE = DATA_MODE === 'phone'
export const THIS_PHONE_SLUG = 'this-phone'
export const THIS_PHONE_TOKEN = 'this-phone'
export const APP_NAME: string = (import.meta.env.VITE_APP_NAME as string | undefined) ?? 'Bootbox'

/** Everything is allowed on the phone's own data. */
export const ALL = '*'

const KEY = 'bootbox.remembered.'

/**
 * In sync mode: the answer, kept for next time; with no signal, the last answer kept. A real refusal from the server
 * (an ApiError: 401, 403, 404) is never covered over.
 */
export async function remembered<T>(name: string, fetch: () => Promise<T>): Promise<T> {
  if (DATA_MODE !== 'sync') return fetch()
  try {
    const value = await fetch()
    try {
      localStorage.setItem(KEY + name, JSON.stringify(value))
    } catch {
      /* storage full or blocked: next time it asks the server again */
    }
    return value
  } catch (e) {
    if (e instanceof ApiError) throw e
    let kept: string | null = null
    try {
      kept = localStorage.getItem(KEY + name)
    } catch {
      /* nothing kept */
    }
    if (kept === null) throw e
    return JSON.parse(kept) as T
  }
}

/** Signing out: nothing of this user stays on the phone. */
export function forgetRemembered(): void {
  try {
    for (const k of Object.keys(localStorage)) if (k.startsWith(KEY)) localStorage.removeItem(k)
  } catch {
    /* nothing to forget */
  }
}
