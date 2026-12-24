import { appLog } from '@/app/device/log'
import { IS_APP, nativeCall } from '@/app/lib/native'
import { reactive } from 'vue'
import { lockApi } from '@/app/lock/api'

/**
 * The device lock. An organization setting (Settings › Lock the phone app: off, 1, 5 or 15 minutes) decides whether
 * this app locks. When it is on:
 *  - the user sets a four-digit PIN once (the PIN is the second way in; five wrong in a row sign out);
 *  - the app locks after that long away (it starts when the app goes to the background), and always when it was closed
 *    (a cold start counts as away);
 *  - a fingerprint, where the phone has one, is offered first; the PIN pad is always there;
 *  - the lock is only for being away: an installer, a share sheet or a picker the app itself opened do not lock
 *    (skipNextLock), and Sign out is always on the lock screen.
 * It runs in the phone app (or with VITE_LOCK=1, for the browser tests); nowhere else.
 */
const ACTIVE = IS_APP || import.meta.env.VITE_LOCK === '1'

export const lock = reactive({
  /** The organization's setting; 0 = off. */
  minutes: 0,
  hasPin: false,
  loaded: false,
  /** The lock screen is up and wants the PIN (or the fingerprint). */
  locked: false,
  /** The screen asks for a new PIN: required (the owner turned the lock on and there is none yet), or chosen (Change PIN). */
  setting: false,
  changing: false,
  triesLeft: 5,
  /** The phone has a fingerprint (or face) enrolled that the app may use. */
  bio: false,
})

let awayAt = 0
let skipUntil = 0
let listening = false
let coldChecked = false

/** The app lock for an organization: called when its setting is known or changes. */
export async function configureLock(minutes: number): Promise<void> {
  lock.minutes = ACTIVE ? minutes : 0
  if (!lock.minutes) {
    lock.locked = false
    lock.setting = false
    lock.changing = false
    return
  }
  try {
    const s = await lockApi.status()
    lock.hasPin = s.has_pin
    lock.triesLeft = s.tries_left
    lock.loaded = true
  } catch {
    return // the phone's own server did not answer: never block the app on the lock's own storage
  }
  if (!lock.hasPin) lock.setting = true // the owner turned the lock on: a PIN first
  else if (!coldChecked) {
    lock.locked = true // a cold start counts as away
    appLog.info('lock', 'locked on start')
  }
  coldChecked = true
  void nativeCall<{ available?: boolean }>('Biometric.Available').then((r) => (lock.bio = !!r?.available))
  listen()
}

function listen() {
  if (listening) return
  listening = true
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'hidden') {
      awayAt ||= Date.now()
      return
    }
    // back: how long was it away?
    const away = awayAt ? Date.now() - awayAt : 0
    awayAt = 0
    if (!lock.minutes || !lock.hasPin || lock.locked || !away) return
    if (Date.now() < skipUntil) {
      skipUntil = 0
      return
    }
    if (away >= lock.minutes * 60_000) {
      lock.locked = true
      appLog.info('lock', 'locked after being away')
    }
  })
}

/** The app is about to put something of the system in front (an installer, a share sheet, a picker): that is not being away. */
export function skipNextLock(ms = 120_000): void {
  skipUntil = Date.now() + ms
}

/** Profile › Lock now. */
export function lockNow(): void {
  if (lock.minutes && lock.hasPin) {
    lock.locked = true
    appLog.info('lock', 'locked by the user')
  }
}

/** 'ok' unlocks; 'wrong' counts down; 'signout' is the fifth wrong PIN (the PIN is already forgotten). */
export async function unlockWithPin(pin: string): Promise<'ok' | 'wrong' | 'signout'> {
  const r = await lockApi.verify(pin)
  lock.triesLeft = r.tries_left
  if (r.ok) {
    lock.locked = false
    return 'ok'
  }
  return r.sign_out ? 'signout' : 'wrong'
}

/** The phone's own prompt. Canceling it, or no sensor, leaves the PIN pad. */
export async function unlockWithFingerprint(title: string, subtitle: string, cancel: string): Promise<boolean> {
  skipNextLock()
  const r = await nativeCall<{ success?: boolean }>('Biometric.Authenticate', { title, subtitle, cancel })
  if (r?.success) {
    lock.locked = false
    return true
  }
  return false
}

/** Sets the PIN (and changes it, with the current one). 'sign_out' when the current PIN was the fifth wrong one. */
export async function savePin(pin: string, current?: string): Promise<'ok' | 'wrong' | 'signout'> {
  const r = await lockApi.setPin(pin, current)
  if (r.ok) {
    lock.hasPin = true
    lock.setting = false
    lock.changing = false
    lock.locked = false
    lock.triesLeft = 5
    return 'ok'
  }
  lock.triesLeft = r.tries_left ?? lock.triesLeft
  return r.sign_out ? 'signout' : 'wrong'
}

export function startChangingPin(): void {
  if (lock.minutes && lock.hasPin) lock.changing = true
}
export function cancelChangingPin(): void {
  lock.changing = false
}

/** Signing out: the phone forgets the PIN (the next user sets their own). */
export async function resetLock(): Promise<void> {
  await lockApi.clear().catch(() => undefined)
  lock.hasPin = false
  lock.locked = false
  lock.setting = false
  lock.changing = false
  lock.triesLeft = 5
  coldChecked = false
}
