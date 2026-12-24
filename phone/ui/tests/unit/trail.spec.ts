import { beforeEach, describe, expect, it, vi } from 'vitest'

/* the location trail's day arithmetic, its Background health checks, and that it is off unless the build says so. */
vi.mock('@/app/lib/native', () => ({ IS_APP: true, APP_VERSION: '0.1.0', APP_BUILD: '7', nativeCall: async () => null }))
const answers: Record<string, unknown> = {}
vi.mock('@/app/data/local', () => ({ local: async (path: string) => answers[path] ?? null }))

import { dayRange, daysBack, trailHealth, type TrailStatus } from '@/modules/trail/trail'
import { defineModule, loadModules } from '@/app/modules'

const t = (key: string) => key
const status = (over: Partial<TrailStatus> = {}): TrailStatus => ({
  installed: true, on_device: true, wanted: true, recording: true,
  permissions: { location: true, precise: true, all_the_time: false, notifications: true, location_on: true, sdk: 29 },
  last_fix_at: null, last_error: null, kept: { fixes: 0, stops: 0, first: null, last: null }, last_run: null, ...over,
})

beforeEach(() => {
  for (const k of Object.keys(answers)) delete answers[k]
  answers['/reminders/status'] = { on_device: true, battery_unrestricted: false, manufacturer: 'Infinix' }
})

describe('days', () => {
  it('run from local midnight to the next, counted back from today', () => {
    const now = new Date(2026, 10, 16, 15, 30)
    const today = dayRange(0, now)
    expect(new Date(today.from)).toEqual(new Date(2026, 10, 16))
    expect(new Date(today.to)).toEqual(new Date(2026, 10, 17))
    expect(new Date(dayRange(16, now).from)).toEqual(new Date(2026, 9, 31))
  })
  it('know how far back the trail begins', () => {
    const now = new Date(2026, 10, 16, 8)
    expect(daysBack(null, now)).toBe(0)
    expect(daysBack(new Date(2026, 10, 16, 1).getTime(), now)).toBe(0)
    expect(daysBack(new Date(2026, 10, 13, 23).getTime(), now)).toBe(3)
  })
})

describe('the module', () => {
  it('is off unless the build switches it on', async () => {
    const mod = (await import('@/modules/trail/module')).default
    expect(mod.enabled).toBe(false)
    expect(mod.routes).toEqual([])
    expect(loadModules({ a: { default: mod }, b: { default: defineModule({ key: 'Tasks' }) } }, 'connected').map((m) => m.key)).toEqual(['Tasks'])
  })
})

describe('Background health', () => {
  it('asks nothing until the user turned recording on', async () => {
    answers['/trail/status'] = status({ wanted: false })
    expect(await trailHealth(() => false).read(t)).toEqual([])
    answers['/trail/status'] = status({ on_device: false, permissions: null })
    expect(await trailHealth(() => false).read(t)).toEqual([])
  })
  it('checks location, all the time and the switch, then the battery and auto-start when no reminders do', async () => {
    answers['/trail/status'] = status()
    const checks = await trailHealth(() => false).read(t)
    expect(checks.map((c) => [c.key, c.ok])).toEqual([['trail.location', true], ['trail.allTheTime', false], ['trail.locationOn', true], ['trail.battery', false], ['trail.autostart', false]])
  })
  it('leaves the battery and auto-start to the reminders, and adds the notification from Android 13', async () => {
    answers['/trail/status'] = status({ permissions: { location: true, precise: true, all_the_time: true, notifications: false, location_on: false, sdk: 34 } })
    const checks = await trailHealth(() => true).read(t)
    expect(checks.map((c) => [c.key, c.ok])).toEqual([['trail.location', true], ['trail.allTheTime', true], ['trail.locationOn', false], ['trail.notifications', false]])
  })
})
