import { IS_APP, nativeCall } from '@/app/lib/native'
import { appLog } from '@/app/device/log'

/**
 * The room the system bars take (B4; DeviceUtils.GetInsets), written to the CSS variables the screens already use:
 * `--sa-top` (status bar, notch) and `--sa-bottom` (the gesture bar or the three buttons). The phone's own `env(safe-area-inset-*)`
 * is 0 in the web view, and the plugin counts the bars even while they are hidden, which is what happens when the app opens
 * behind the lock screen: asked then, the answer is right; asked once at start, it would be 0 and the tab bar would sit under
 * the buttons. So it asks at 0, 0.5, 1.5 and 4 seconds, and again whenever the page is shown, gets focus or is resized, and
 * writes each change to the log ("insets top 24, bottom 48").
 */
interface Insets {
  statusBarHeight?: number
  navigationBarHeight?: number
  safeTop?: number
  safeBottom?: number
}

let top = -1
let bottom = -1

/** Applies a reading. Returns true when it changed anything. */
export function applyInsets(r: Insets | null, root: HTMLElement = document.documentElement): boolean {
  if (!r) return false
  const t = Math.round(r.safeTop ?? r.statusBarHeight ?? 0)
  const b = Math.round(r.safeBottom ?? r.navigationBarHeight ?? 0)
  if (t === top && b === bottom) return false
  top = t
  bottom = b
  root.style.setProperty('--sa-top', `${t}px`)
  root.style.setProperty('--sa-bottom', `${b}px`)
  appLog.info('insets', `top ${t}, bottom ${b}`)
  return true
}

async function ask() {
  applyInsets(await nativeCall<Insets>('DeviceUtils.GetInsets'))
}

let started = false
export function startInsets(): void {
  if (!IS_APP || started) return
  started = true
  for (const ms of [0, 500, 1500, 4000]) setTimeout(() => void ask(), ms)
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) void ask()
  })
  window.addEventListener('focus', () => void ask())
  window.addEventListener('resize', () => void ask())
}

/** For tests. */
export function resetInsets(): void {
  top = -1
  bottom = -1
  started = false
}
