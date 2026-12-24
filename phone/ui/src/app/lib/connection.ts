import { reactive } from 'vue'
import type { Router } from 'vue-router'
import { apiHooks } from '@/app/lib/api'
import { backend } from '@/app/backend'
import { ON_PHONE } from '@/app/lib/thisPhone'

/**
 * No connection: can the app reach the API? Every api() call reports whether it got an answer.
 * - A request with no answer marks the connection lost. A page that got no answer at all since it opened shows the
 *   No connection screen (`pageFailed`) instead of empty lists and zero totals; a page that did load keeps what it
 *   shows under a banner, because those figures were true when they came.
 * - While lost, it asks again every 10 seconds, when the phone says it is online, and on Retry. Any answer brings it
 *   back; a page that never loaded then opens again (`reloads` keys it).
 */
export const connection = reactive({ lost: false, pageLoaded: false, pageFailed: false, reloads: 0, checking: false })

const RECHECK_MS = 10_000
let timer: ReturnType<typeof setInterval> | null = null

function answered(ok: boolean) {
  if (ok) {
    connection.pageLoaded = true
    if (connection.lost) back()
    return
  }
  if (!connection.pageLoaded) connection.pageFailed = true
  lose()
}

function lose() {
  connection.lost = true
  timer ??= setInterval(() => void check(), RECHECK_MS)
}

function back() {
  connection.lost = false
  if (timer) clearInterval(timer)
  timer = null
  if (connection.pageFailed) {
    connection.pageFailed = false
    connection.pageLoaded = false
    connection.reloads++
  }
}

/** Asks the API once (the organization list: small, needs no organization); the answer itself flips the state. */
export async function check(): Promise<void> {
  // on-the-phone mode has no server to ask (asking the kit's API would only be refused)
  if (ON_PHONE || connection.checking) return
  connection.checking = true
  try {
    await backend().ping()
  } catch {
    /* answered() has already recorded it */
  } finally {
    connection.checking = false
  }
}

/** Wires the reports, the phone's online/offline events and the start of each page (a new path, not a filter change). */
export function installConnection(router: Router) {
  apiHooks.onNetwork = answered
  window.addEventListener('online', () => void check())
  window.addEventListener('offline', lose)
  router.afterEach((to, from) => {
    if (to.path === from.path) return
    connection.pageLoaded = false
    connection.pageFailed = false
  })
}
