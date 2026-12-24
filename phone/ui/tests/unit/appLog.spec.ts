import { beforeEach, describe, expect, it, vi } from 'vitest'

/* B4: the app log's parsing and filtering, the insets written to the CSS variables, the keyboard height. */
const native = vi.hoisted(() => ({ IS_APP: false, calls: [] as { method: string; params: Record<string, unknown> }[], answer: {} as Record<string, unknown> }))
vi.mock('@/app/lib/native', () => ({
  get IS_APP() {
    return native.IS_APP
  },
  APP_VERSION: '1.2.3',
  APP_BUILD: '7',
  nativeCall: async (method: string, params: Record<string, unknown> = {}) => {
    native.calls.push({ method, params })
    return (native.answer[method] as unknown) ?? null
  },
}))

import { appLog, exportLog, lastCrash, readLog, resetAppLog } from '@/app/device/log'
import { resetInsets } from '@/app/device/insets'
import { keyboardOverlap, visibleBox } from '@/app/device/keyboard'

beforeEach(() => {
  native.IS_APP = false
  native.calls = []
  native.answer = {}
  resetAppLog()
  resetInsets()
})

describe('the log in the app (native AppLog.*)', () => {
  it('batches writes, asks native for the read and the export, and reports a crash once', async () => {
    native.IS_APP = true
    native.answer['AppLog.Read'] = { entries: ['2026-11-08 10:00:00.000 I app start 1.2.3 (build 7), Android 12', 'header line'], total: 5, errors: 2, detail: false }
    native.answer['AppLog.Export'] = { saved: true }
    native.answer['AppLog.Crash'] = { crashed: true, at: '2026-11-08 09:00', what: 'OutOfMemory' }
    appLog.info('lock', 'locked on start')
    appLog.error('js', 'boom') // an error goes at once
    await Promise.resolve()
    const write = native.calls.find((c) => c.method === 'AppLog.Write')!
    expect((write.params.entries as { tag: string }[]).map((e) => e.tag)).toEqual(['lock', 'js'])

    const read = await readLog({ limit: 100, level: 'I' })
    expect(native.calls.find((c) => c.method === 'AppLog.Read')?.params).toEqual({ limit: 100, level: 'I' })
    expect([read.lines.length, read.total, read.errors]).toEqual([1, 5, 2])
    expect(await exportLog()).toBe(true)
    expect(native.calls.find((c) => c.method === 'AppLog.Export')?.params).toEqual({ share: true })
    expect((await lastCrash()).what).toBe('OutOfMemory')
  })
})

describe('keyboard', () => {
  it('lifts only by what the keyboard still covers', () => {
    // over the web view, which keeps its height (an Android 10 phone): the whole keyboard
    expect(keyboardOverlap(300, 800, 800)).toBe(300)
    // the web view already shrank for it (a Samsung on Android 16): nothing more
    expect(keyboardOverlap(300, 800, 500)).toBe(0)
    // shrank by part of it: the rest
    expect(keyboardOverlap(300, 800, 700)).toBe(200)
    expect(keyboardOverlap(0, 800, 500)).toBe(0)
  })
  it('follows the visible area when the web view shrank only that (Android 16)', () => {
    expect(visibleBox(720, { height: 720, offsetTop: 0 })).toBeNull()
    expect(visibleBox(720, { height: 421, offsetTop: 233.4 })).toEqual({ top: 233, height: 421 })
    expect(visibleBox(720, null)).toBeNull()
  })
})
