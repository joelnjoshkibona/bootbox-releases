import { beforeEach, describe, expect, it, vi } from 'vitest'

/* B5: what stops reminders reaching the user, and each module's plan going to the phone. */
const env = vi.hoisted(() => ({ IS_APP: true, calls: [] as { path: string; body?: unknown }[], fail: false }))
vi.mock('@/app/lib/native', () => ({
  get IS_APP() {
    return env.IS_APP
  },
  APP_VERSION: '1',
  APP_BUILD: '1',
  nativeCall: async () => null,
}))
vi.mock('@/app/data/local', () => ({
  local: async (path: string, o: { body?: unknown } = {}) => {
    env.calls.push({ path, body: o.body })
    if (env.fail) throw new Error('no server')
    return { scheduled: 1, canceled: 0 }
  },
}))

import { healthOf, type RemindersState } from '@/app/device/reminders'
import { syncReminders } from '@/app/device/remindersSync'
import type { ModuleDefinition } from '@/app/modules'

const state = (over: Partial<RemindersState> = {}): RemindersState => ({ on_device: true, notifications: true, exact_alarms: true, battery_unrestricted: true, sdk: 34, manufacturer: 'Google', pending: [], last_fired: null, ...over })

beforeEach(() => {
  env.IS_APP = true
  env.calls = []
  env.fail = false
  localStorage.clear()
})

describe('healthOf', () => {
  it('lists notifications, exact alarms (Android 14 and above) and battery, each ok or not', () => {
    expect(healthOf(state()).map((h) => [h.key, h.ok])).toEqual([['notifications', true], ['exact', true], ['battery', true]])
    const bad = healthOf(state({ notifications: false, exact_alarms: false, battery_unrestricted: false }))
    expect(bad.map((h) => [h.key, h.ok, h.page])).toEqual([['notifications', false, 'notifications'], ['exact', false, 'exact'], ['battery', false, 'battery']])
    expect(healthOf(state({ sdk: 31 })).map((h) => h.key)).toEqual(['notifications', 'battery'])
  })
})

describe('syncReminders', () => {
  const mod = (key: string, family: string, plan: () => unknown): ModuleDefinition => ({ key, reminders: { family, plan: plan as never } })

  it('sends each module its whole plan under its family, skips modules without one, and does nothing in a browser', async () => {
    const t = Math.floor(Date.now() / 1000) + 3600
    await syncReminders([{ key: 'Plain' }, mod('Tasks', 'tasks', () => [{ id: 'tasks:POS-1', title: 'Count', times: [t] }])])
    expect(env.calls).toEqual([{ path: '/reminders/plan', body: { family: 'tasks:', plan: [{ id: 'tasks:POS-1', title: 'Count', times: [t] }] } }])

    env.calls = []
    env.IS_APP = false
    await syncReminders([mod('Tasks', 'tasks', () => [])])
    expect(env.calls).toEqual([])
  })

  it('leaves the phone as it was when a plan cannot be built or sent', async () => {
    await syncReminders([mod('A', 'a', () => Promise.reject(new Error('offline')))])
    expect(env.calls).toEqual([])
    env.fail = true
    await expect(syncReminders([mod('B', 'b', () => [])])).resolves.toBeUndefined()
  })
})
