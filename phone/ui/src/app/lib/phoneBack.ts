import { reactive } from 'vue'
import { IS_APP, nativeCall } from '@/app/lib/native'
import { appLog } from '@/app/device/log'

/**
 * The phone's Back key in the app.
 *
 * The page takes Back over (nativephp-device-utils' SetBackIntercept): every press arrives as its BackPressed event,
 * whatever the web view's history says. The web view alone is not enough: Chrome skips history entries a page added
 * without a tap (a page a notification opened, a redirect), so NativePHP found "nothing to go back to" and closed the
 * app's screen while its process, and the page in it, kept running. A press then (onBackPressed):
 *   1. closes the open layer (a dialog, a sheet, the menu) and stays;
 *   2. otherwise goes back one page, when the router has one behind (history.back() from the page is never skipped);
 *   3. otherwise does what the guard below does on the first screen.
 *
 * The first page (the organization's home: /{org}, the module that owns the first screen) is always the last page
 * before leaving. With nothing behind, a page with its own Back (data-phone-back) goes there; any other page, a menu
 * page such as Settings included, goes to the first page; only the first page offers "Press back again to leave".
 *
 * Without the plugin (an older build), NativePHP sends Back to the web view's history and closes the app when there is
 * none, so the app keeps one entry of its own under the first page (the guard). Back then:
 *   1. closes the open layer (a dialog, a sheet, the menu) and stays;
 *   2. otherwise goes back through the history, as Vue Router does;
 *   3. on the guard (nothing behind): follows the page's Back (data-phone-back on BackButton) in place, else shows
 *      "Press back again to leave" for 2 seconds; a second press within them sends the app to the background.
 * Steps 1 and 3 undo the browser's step back first (history.go(1)), unseen by Vue Router: this listener is added before
 * the router's (router/index.ts imports this module first) and stops the event.
 */
export const phoneBack = reactive({ hint: false })

const GUARD = 'bootboxBackGuard'
const LAYER = '[role="dialog"][data-state="open"], [role="alertdialog"][data-state="open"]'
const HINT_MS = 2000

let follow: (path: string) => void = () => {}
/** The first page for where the app is now (/{org}), or null where there is none (signed out, the chooser). */
let home: () => string | null = () => null
let pressedAt = 0
let hintTimer: ReturnType<typeof setTimeout> | undefined
let afterForward: (() => void) | null = null

/** The router replaces the page with its Back target (not push: Back must not come back here), and says where home is. */
export function followBackWith(go: (path: string) => void, homePath: () => string | null = () => null) {
  follow = go
  home = homePath
}

const bare = (path: string) => path.replace(/\/+$/, '') || '/'

function closeLayer(): boolean {
  const layer = document.querySelector(LAYER)
  if (!layer) return false
  // Every layer (reka-ui's dismissable layers) closes on Escape; only the top one answers.
  layer.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
  return true
}

function onFirstScreen() {
  if (closeLayer()) return appLog.debug('back', 'closed a layer')
  const back = document.querySelector<HTMLElement>('[data-phone-back]')?.dataset.phoneBack
  if (back) {
    appLog.debug('back', 'to the page above')
    return follow(back)
  }
  // the first page is the last before leaving, wherever the app was opened (a menu page, a link)
  const first = home()
  if (first && bare(window.location.pathname) !== bare(first)) {
    appLog.debug('back', 'to the first page')
    return follow(first)
  }
  const now = Date.now()
  clearTimeout(hintTimer)
  if (now - pressedAt < HINT_MS) {
    appLog.debug('back', 'leaves the app')
    pressedAt = 0
    phoneBack.hint = false
    void nativeCall('System.MinimizeApp')
    return
  }
  pressedAt = now
  phoneBack.hint = true
  hintTimer = setTimeout(() => (phoneBack.hint = false), HINT_MS)
}

/** One Back press delivered by the plugin (see the top). */
export function onBackPressed() {
  if (closeLayer()) return appLog.debug('back', 'closed a layer')
  if (window.history.state?.back) {
    appLog.debug('back', 'one page back')
    return window.history.back()
  }
  onFirstScreen()
}

const BACK_EVENT = 'Events\\BackPressed'

function onNativeEvent(e: Event) {
  const name = (e as CustomEvent).detail?.event as string | undefined
  if (name?.endsWith(BACK_EVENT)) onBackPressed()
}

/** Asks the plugin for every Back press; a page loaded again (or in a new screen) asks again. */
export function takeBack(): Promise<boolean> {
  document.removeEventListener('native-event', onNativeEvent)
  document.addEventListener('native-event', onNativeEvent)
  return fetch('/device/back-intercept', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ enabled: true }) })
    .then((res) => res.ok)
    .catch(() => false)
}

function onPopState(e: PopStateEvent) {
  if (afterForward) {
    const run = afterForward
    afterForward = null
    e.stopImmediatePropagation()
    return run()
  }
  if (e.state?.[GUARD]) {
    e.stopImmediatePropagation()
    afterForward = onFirstScreen
    return history.go(1)
  }
  if (document.querySelector(LAYER)) {
    e.stopImmediatePropagation()
    afterForward = () => void closeLayer()
    history.go(1)
  }
}

/** Puts the guard under the first page (once: a reload finds the router's entry and the guard already there). */
export function installPhoneBack() {
  if (!history.state) {
    history.replaceState({ [GUARD]: true }, '')
    history.pushState(null, '')
  }
  window.addEventListener('popstate', onPopState)
  void takeBack()
}

/** Takes the listener off again (tests load this module more than once). */
export function stopPhoneBack() {
  window.removeEventListener('popstate', onPopState)
  document.removeEventListener('native-event', onNativeEvent)
}

if (IS_APP) installPhoneBack()
