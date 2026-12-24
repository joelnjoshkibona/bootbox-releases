import { APP_BUILD, APP_VERSION, IS_APP } from '@/app/lib/native'
import { defineAsyncComponent } from 'vue'
import { local } from '@/app/data/local'
import { autostartCheck, needsAutostart, type HealthCheck, type HealthSource, type Translate } from '@/app/device/health'
import { reminders } from '@/app/device/reminders'
import { appLog } from '@/app/device/log'

/**
 * where this phone was. The phone's own Laravel records with the location plugin and keeps the trail
 * (`/api/local/trail/*`); this file is what the screens and Background health ask. Off unless the build switched it on
 * (APP_LOCATION_TRAIL=true in phone/.env, baked in as VITE_LOCATION_TRAIL by scripts/build-web.sh).
 */
export const TRAIL_ON = import.meta.env.VITE_LOCATION_TRAIL === '1'

export interface TrailStatus {
  /** the location plugin is in this app */
  installed: boolean
  /** inside the phone app (not a browser) with the plugin */
  on_device: boolean
  /** the user turned recording on (it resumes when the app opens) */
  wanted: boolean
  recording: boolean
  permissions: { location: boolean; precise: boolean; all_the_time: boolean; notifications: boolean; location_on: boolean; sdk: number | null } | null
  last_fix_at: number | null
  last_error: string | null
  kept: { fixes: number; stops: number; first: number | null; last: number | null }
  last_run: { at: number; read: number; kept: number; imprecise: number; still: number; stops: number } | null
}
export interface Fix { t: number; lat: number; lng: number; accuracy: number | null }
export interface Stop { lat: number; lng: number; arrived_at: number; left_at: number; fixes: number }
export interface TrailDay { path: Fix[]; stops: Stop[]; meters: number; first: number | null }

/** Android's ongoing notification while it records, in the user's language. */
const words = (t: Translate) => ({ title: t('trail.notification.title'), text: t('trail.notification.text') })

export const trail = {
  status: () => local<TrailStatus>('/trail/status'),
  permission: (allTheTime: boolean) => local<TrailStatus>('/trail/permission', { method: 'POST', body: { all_the_time: allTheTime } }),
  start: (t: Translate) => local<TrailStatus>('/trail/start', { method: 'POST', body: words(t) }),
  stop: () => local<TrailStatus>('/trail/stop', { method: 'POST' }),
  wake: (t: Translate) => local<TrailStatus>('/trail/wake', { method: 'POST', body: words(t) }),
  day: (from: number, to: number) => local<TrailDay>('/trail/day', { query: { from, to } }),
  remove: () => local<TrailStatus>('/trail', { method: 'DELETE' }),
  forget: () => local('/trail/forget', { method: 'POST' }),
  openSettings: (page: 'location' | 'app') => local('/trail/open-settings', { method: 'POST', body: { page } }),
}

/** The day `back` days before `now`, from local midnight to the next one, in the phone's time zone (a 23- or 25-hour day too). */
export function dayRange(back: number, now = new Date()): { from: number; to: number; start: Date } {
  const start = new Date(now.getFullYear(), now.getMonth(), now.getDate() - back)
  const end = new Date(now.getFullYear(), now.getMonth(), now.getDate() - back + 1)
  return { from: start.getTime(), to: end.getTime(), start }
}

/** How many days back the trail begins (0: today), so the day arrows stop there. */
export function daysBack(first: number | null, now = new Date()): number {
  if (first === null) return 0
  const f = new Date(first)
  const a = Date.UTC(f.getFullYear(), f.getMonth(), f.getDate())
  const b = Date.UTC(now.getFullYear(), now.getMonth(), now.getDate())
  return Math.max(0, Math.round((b - a) / 86_400_000))
}

/** 850 m, 12.4 km. */
export const distance = (meters: number, lang = 'en') => (meters < 1000 ? `${Math.round(meters)} m` : `${(meters / 1000).toLocaleString(lang, { maximumFractionDigits: 1 })} km`)

/** When the app opens and comes back: recording the user wanted resumes if Android stopped it, and the buffer is read. */
export async function wakeTrail(t: Translate): Promise<void> {
  if (!IS_APP) return
  try {
    await trail.wake(t)
  } catch (e) {
    appLog.warn('location', `wake failed (${e instanceof Error ? e.message.slice(0, 80) : 'error'})`)
  }
}

/**
 * what can stop the recording with the app closed, once the user turned it on: location allowed, "all the
 * time", the location switch, the notification Android needs (13 and up); and the battery and the maker's auto-start
 * list unless the reminders' checks already show them.
 */
export function trailHealth(hasReminders: () => boolean): HealthSource {
  return {
    order: 60,
    extra: defineAsyncComponent(() => import('./screens/TrailRuns.vue')),
    async read(t) {
      const s = await trail.status()
      if (!s.on_device || !s.wanted || !s.permissions) return []
      const p = s.permissions
      const product = t('shell.brand')
      const check = (key: string, icon: string, ok: boolean, fix: () => unknown): HealthCheck => ({
        key: `trail.${key}`, icon, ok,
        title: t(`trail.health.${key}.title`),
        why: t(`trail.health.${key}.why`, { product }),
        now: t(`trail.health.${key}.${ok ? 'ok' : 'bad'}`, { product }),
        fix: { label: t(ok ? 'phone.health.review' : 'phone.health.fix'), run: fix },
      })
      const checks = [
        check('location', 'MapPin', p.location, () => (p.location ? trail.openSettings('app') : trail.permission(false))),
        check('allTheTime', 'MapPinCheck', p.all_the_time, () => trail.permission(true)),
        check('locationOn', 'LocateFixed', p.location_on, () => trail.openSettings('location')),
        ...((p.sdk ?? 0) >= 33 ? [check('notifications', 'Bell', p.notifications, () => trail.openSettings('app'))] : []),
      ]
      if (!hasReminders()) {
        const r = await reminders.status().catch(() => null)
        if (r?.on_device) {
          checks.push(check('battery', 'BatteryCharging', r.battery_unrestricted === true, () => reminders.openSettings('battery')))
          if (needsAutostart(r.manufacturer)) checks.push(autostartCheck({ key: 'trail.autostart', maker: r.manufacturer ?? '', product, build: APP_BUILD || APP_VERSION, open: () => reminders.openSettings('autostart'), why: t('trail.health.autostartWhy', { product }) }, t))
        }
      }
      return checks
    },
  }
}
