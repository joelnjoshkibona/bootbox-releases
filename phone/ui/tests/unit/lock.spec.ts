import { beforeEach, describe, expect, it, vi } from 'vitest'

/** when the app locks, and what unlocks it. */
const status = vi.fn()
const verify = vi.fn()
const setPin = vi.fn()
const nativeCall = vi.fn()
vi.mock('@/app/lock/api', () => ({ lockApi: { status: (...a: unknown[]) => status(...a), verify: (...a: unknown[]) => verify(...a), setPin: (...a: unknown[]) => setPin(...a), clear: vi.fn().mockResolvedValue({}) } }))
vi.mock('@/app/lib/native', () => ({ IS_APP: true, nativeCall: (...a: unknown[]) => nativeCall(...a) }))

const visibility = (state: 'hidden' | 'visible') => {
  Object.defineProperty(document, 'visibilityState', { value: state, configurable: true })
  document.dispatchEvent(new Event('visibilitychange'))
}
const MIN = 60_000

beforeEach(() => {
  vi.resetModules()
  vi.useFakeTimers()
  vi.setSystemTime(new Date('2026-11-08T10:00:00Z'))
  status.mockReset().mockResolvedValue({ has_pin: true, tries_left: 5 })
  verify.mockReset()
  setPin.mockReset()
  nativeCall.mockReset().mockResolvedValue({ available: false })
  visibility('visible')
})

const load = async () => import('../../src/app/lock/lock')

describe('the app lock', () => {
  it('does nothing when the owner has not turned it on', async () => {
    const { lock, configureLock } = await load()
    await configureLock(0)
    expect([lock.locked, lock.setting]).toEqual([false, false])
    expect(status).not.toHaveBeenCalled()
  })

  it('asks for a PIN first when the lock is on and there is none, and does not lock', async () => {
    status.mockResolvedValue({ has_pin: false, tries_left: 5 })
    const { lock, configureLock } = await load()
    await configureLock(5)
    expect([lock.setting, lock.locked]).toEqual([true, false])
  })

  it('locks a cold start once (the app was closed), not again when the organization is read again', async () => {
    const { lock, configureLock, unlockWithPin } = await load()
    verify.mockResolvedValue({ ok: true, tries_left: 5, sign_out: false })
    await configureLock(5)
    expect(lock.locked).toBe(true)
    expect(await unlockWithPin('4821')).toBe('ok')
    expect(lock.locked).toBe(false)
    await configureLock(5)
    expect(lock.locked).toBe(false)
  })

  it('locks after the owner\'s time away, not before, and never when it is off', async () => {
    const { lock, configureLock, unlockWithPin } = await load()
    verify.mockResolvedValue({ ok: true, tries_left: 5, sign_out: false })
    await configureLock(5)
    await unlockWithPin('4821')

    visibility('hidden')
    vi.advanceTimersByTime(4 * MIN)
    visibility('visible')
    expect(lock.locked).toBe(false) // 4 minutes: not yet

    visibility('hidden')
    vi.advanceTimersByTime(5 * MIN)
    visibility('visible')
    expect(lock.locked).toBe(true) // 5 minutes
  })

  it('does not lock for the installer or a picker the app opened itself (skipNextLock), only once', async () => {
    const { lock, configureLock, unlockWithPin, skipNextLock } = await load()
    verify.mockResolvedValue({ ok: true, tries_left: 5, sign_out: false })
    await configureLock(1)
    await unlockWithPin('4821')

    skipNextLock()
    visibility('hidden')
    vi.advanceTimersByTime(90_000) // past the owner's minute, inside the skip's two
    visibility('visible')
    expect(lock.locked).toBe(false)

    visibility('hidden')
    vi.advanceTimersByTime(3 * MIN)
    visibility('visible')
    expect(lock.locked).toBe(true)
  })

  it('counts wrong PINs, and the fifth signs out', async () => {
    const { lock, configureLock, unlockWithPin } = await load()
    await configureLock(5)
    verify.mockResolvedValueOnce({ ok: false, tries_left: 4, sign_out: false })
    expect(await unlockWithPin('0000')).toBe('wrong')
    expect(lock.triesLeft).toBe(4)
    verify.mockResolvedValueOnce({ ok: false, tries_left: 0, sign_out: true })
    expect(await unlockWithPin('0000')).toBe('signout')
    expect(lock.locked).toBe(true)
  })

  it('a fingerprint unlocks; canceling it leaves the PIN pad', async () => {
    nativeCall.mockImplementation(async (name: string) => (name === 'Biometric.Available' ? { available: true } : { success: false, canceled: true }))
    const { lock, configureLock, unlockWithFingerprint } = await load()
    await configureLock(5)
    await vi.advanceTimersByTimeAsync(0)
    expect(lock.bio).toBe(true)
    expect(await unlockWithFingerprint('Unlock', 'Kilima', 'Use PIN')).toBe(false)
    expect(lock.locked).toBe(true)
    nativeCall.mockResolvedValue({ success: true })
    expect(await unlockWithFingerprint('Unlock', 'Kilima', 'Use PIN')).toBe(true)
    expect(lock.locked).toBe(false)
  })

  it('saving a PIN ends the first-time screen; a wrong current PIN keeps the old one', async () => {
    status.mockResolvedValue({ has_pin: false, tries_left: 5 })
    const { lock, configureLock, savePin } = await load()
    await configureLock(5)
    setPin.mockResolvedValue({ ok: true, tries_left: 5 })
    expect(await savePin('4821')).toBe('ok')
    expect([lock.hasPin, lock.setting]).toEqual([true, false])

    setPin.mockResolvedValue({ ok: false, tries_left: 4, sign_out: false })
    expect(await savePin('7777', '0000')).toBe('wrong')
    expect(lock.triesLeft).toBe(4)
  })
})
