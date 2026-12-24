import { beforeEach, describe, expect, it, vi } from 'vitest'
import { NATIVE_SPLASH_DONE, nativeSplashGone } from '../../src/app/motion/nativeSplash'

const event = (name: string) => Object.assign(new Event('native-event'), { detail: { event: name } })
const settled = async (p: Promise<void>) => {
  let done = false
  void p.then(() => (done = true))
  await Promise.resolve()
  await Promise.resolve()
  return done
}

/** the web's opening waits for the native splash to be gone, and never longer than the fallback. */
describe('nativeSplashGone', () => {
  const store = new Map<string, string>()
  beforeEach(() => {
    store.clear()
    vi.stubGlobal('sessionStorage', { getItem: (k: string) => store.get(k) ?? null, setItem: (k: string, v: string) => void store.set(k, v) })
  })

  it("in the app it waits for the splash's own event, even one sent before the app was ready", async () => {
    const target = new EventTarget()
    const n = nativeSplashGone(true, target)
    target.dispatchEvent(event('Native\\Mobile\\Events\\Something'))
    expect(await settled(n.gone)).toBe(false)
    target.dispatchEvent(event(`S2BR\\${NATIVE_SPLASH_DONE}`))
    n.start()
    expect(await settled(n.gone)).toBe(true)
  })

  it('hears the native splash at once when it says so on window, not only through the late native event', async () => {
    // found 2026-11-23: the native event came round through PHP seconds late, behind the pressed button
    const win = new EventTarget() as EventTarget & { __nativeSplashGone?: boolean }
    const n = nativeSplashGone(true, new EventTarget(), 2500, win)
    expect(await settled(n.gone)).toBe(false)
    win.dispatchEvent(new Event('native-splash-gone'))
    expect(await settled(n.gone)).toBe(true)
    // and when it said so before the web listened
    store.clear()
    expect(await settled(nativeSplashGone(true, new EventTarget(), 2500, Object.assign(new EventTarget(), { __nativeSplashGone: true })).gone)).toBe(true)
  })

  it('a reload of the web view does not wait again: the native splash shows once per start', async () => {
    const first = new EventTarget()
    const n = nativeSplashGone(true, first)
    first.dispatchEvent(event(`S2BR\\${NATIVE_SPLASH_DONE}`))
    expect(await settled(n.gone)).toBe(true)
    // the reload: no event will come
    expect(await settled(nativeSplashGone(true, new EventTarget()).gone)).toBe(true)
  })

  it('a lost event never holds a ready app: the fallback counts from ready', async () => {
    vi.useFakeTimers()
    const n = nativeSplashGone(true, new EventTarget(), 2500)
    vi.advanceTimersByTime(10_000)
    expect(await settled(n.gone)).toBe(false)
    n.start()
    vi.advanceTimersByTime(2500)
    expect(await settled(n.gone)).toBe(true)
    vi.useRealTimers()
  })
})
