/**
 * in the app the native splash (phone/packages/splashscreen) covers the web view until its exit has played, then
 * says so (SplashscreenCompleted, a native-event). The web's opening waits for that, or it would play unseen beneath it.
 * Outside the app there is no native splash: it is gone at once.
 *
 * It shows once per start of the app, not on a reload of the web view (signing out, a test's page.goto): once it is gone
 * this is kept for the session (sessionStorage outlives a reload, not a new start), or every reload would wait for an
 * event that never comes.
 */
const SEEN = 'bootbox.native-splash-gone'
const seen = (): boolean => {
  try {
    return sessionStorage.getItem(SEEN) === '1'
  } catch {
    return false
  }
}
const remember = (): void => {
  try {
    sessionStorage.setItem(SEEN, '1')
  } catch {
    // no storage: a later reload waits for the fallback
  }
}
export const NATIVE_SPLASH_DONE = 'MobileSplashscreen\\Events\\SplashscreenCompleted'

type Win = EventTarget & { __nativeSplashGone?: boolean }
/**
 * Whether a native splash covers the web view now (the app's first start); the web's curtain then looks as the native one
 * ends (the button pressed) and opens the moment it is told.
 */
export function nativeSplashCovers(isApp: boolean): boolean {
  return isApp && !seen() && !(window as Win).__nativeSplashGone
}

/**
 * Resolves when the native splash is gone: the moment it says so (the plugin sets window.__nativeSplashGone and fires
 * native-splash-gone on window), or on its native event (which comes round through PHP, late), or after
 * `fallbackMs` so a lost signal never holds the app.
 */
export function nativeSplashGone(isApp: boolean, target: EventTarget, fallbackMs = 2500, win: Win = window): { gone: Promise<void>; start: () => void } {
  if (!isApp || seen() || win.__nativeSplashGone) return { gone: Promise.resolve(), start: () => undefined }
  let resolve!: () => void
  const gone = new Promise<void>((r) => (resolve = r))
  let timer: ReturnType<typeof setTimeout> | undefined
  const done = () => {
    clearTimeout(timer)
    target.removeEventListener('native-event', onEvent)
    win.removeEventListener('native-splash-gone', done)
    remember()
    resolve()
  }
  const onEvent = (e: Event) => {
    if (String((e as CustomEvent).detail?.event ?? '').endsWith(NATIVE_SPLASH_DONE)) done()
  }
  // listen from the first moment: the event can come before the app is ready
  target.addEventListener('native-event', onEvent)
  win.addEventListener('native-splash-gone', done)
  // the fallback counts from when the app is ready (the native splash cannot finish before that)
  return { gone, start: () => void (timer ??= setTimeout(done, fallbackMs)) }
}
