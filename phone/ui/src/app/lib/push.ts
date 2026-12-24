import { reactive } from 'vue'
import { backend, has } from '@/app/backend'
import { IS_APP, nativeCall } from '@/app/lib/native'

/**
 * Push on the phone, the app only. The app's push plugin (phone/packages/push) gives the phone's Firebase
 * token and asks Android's permission; the web registers the token with the API (POST /device-tokens/register), so the
 * server's alerts and approvals reach the phone as notifications (SendNotificationJob, quiet hours and the user's own
 * switches first). Tapping a notification opens the page it is about.
 *
 * The phone may or may not allow notifications: 'ask' (Android 13 and later: not answered yet), 'granted', 'denied'. The
 * card that explains them first is shown once (ASKED): Turn on and Not now both end it; "On this phone" in Notification
 * settings can turn them on later.
 */
export type PushPermission = 'ask' | 'granted' | 'denied'
interface PushStatus {
  permission: PushPermission
  token: string
}

const ASKED = 'bootbox.pushAsked'
const TOKEN = 'bootbox.pushToken'

export const push = reactive({
  /** The plugin answered: this app can have push at all. */
  available: false,
  permission: 'ask' as PushPermission,
  /** This phone's token is registered for the signed-in user. */
  registered: false,
})

function read(key: string): string | null {
  try {
    return localStorage.getItem(key)
  } catch {
    return null
  }
}
function write(key: string, value: string | null) {
  try {
    if (value === null) localStorage.removeItem(key)
    else localStorage.setItem(key, value)
  } catch {
    /* private mode: the answer just isn't kept */
  }
}

export async function refreshPush(): Promise<PushStatus | null> {
  if (!IS_APP) return null
  const s = await nativeCall<PushStatus>('Push.Status')
  push.available = !!s
  push.permission = s?.permission ?? 'denied'
  return s
}

/** What the device is called on the server's list of phones: the model Android names in its user agent ("Infinix X692"). */
export function deviceName(userAgent: string = navigator.userAgent): string {
  const model = /Android [\d.]+; ([^;)]+?)(?: Build\/[^;)]*)?[;)]/.exec(userAgent)?.[1]?.trim()
  return (model || 'Android').slice(0, 100)
}

/** Registers this phone's token for the signed-in user when notifications are allowed (each launch: the token can change). */
export async function registerPush(): Promise<boolean> {
  // a backend without push keeps no device tokens
  if (!has('push')) return false
  const s = await refreshPush()
  if (!s || s.permission !== 'granted') return false
  const answer = await nativeCall<{ token: string }>('Push.GetToken')
  const token = answer?.token || s.token
  if (!token) return false
  try {
    await backend().registerDevice(token, deviceName())
    write(TOKEN, token)
    push.registered = true
    return true
  } catch {
    return false
  }
}

/** Asks Android's question and waits for the answer, then registers the phone. Resolves with what Android said. */
export async function enablePush(): Promise<PushPermission> {
  const s = await refreshPush()
  if (!s) return 'denied'
  if (s.permission === 'ask') {
    await nativeCall('Push.RequestPermission')
    for (let i = 0; i < 200 && push.permission === 'ask'; i++) {
      await new Promise((r) => setTimeout(r, 600))
      await refreshPush()
    }
  }
  if (push.permission === 'granted') await registerPush()
  return push.permission
}

/** On sign-out: this phone stops getting this user's notifications (the token goes inactive on the server). */
export async function unregisterPush(): Promise<void> {
  const token = read(TOKEN)
  if (!IS_APP || !token) return
  try {
    await backend().removeDevice(token)
  } catch {
    /* the server forgets it anyway the first time Firebase says it is gone */
  }
  write(TOKEN, null)
  push.registered = false
}

/** The page of the notification the user tapped, once; '' when none. */
export async function takeTappedLink(): Promise<string> {
  const answer = await nativeCall<{ link: string }>('Push.TakeLaunchLink')
  const link = answer?.link ?? ''
  return link.startsWith('/') ? link : ''
}

/** The explain-first card is shown once, to someone who has not been asked, in an app that has push. */
export const shouldAskAboutPush = (): boolean => IS_APP && push.available && push.permission === 'ask' && read(ASKED) === null
export const markPushAsked = () => write(ASKED, '1')
