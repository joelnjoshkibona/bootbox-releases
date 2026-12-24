import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'

/**
 * on the phone nobody signs in, so nothing may sign it out. The phone used to ask the kit's API whether it was
 * reachable when the network came back; the server refused "this phone" (401), the store forgot its token, and from then
 * on every page change went to a sign-in the phone does not have: the app stayed on the open page.
 */
beforeEach(() => {
  vi.resetModules()
  vi.stubEnv('VITE_DATA_MODE', 'phone')
  setActivePinia(createPinia())
})

describe('this phone keeps its session', () => {
  it('a refusal from a server does not end it', async () => {
    const { useAuthStore } = await import('../../src/app/stores/auth')
    const auth = useAuthStore()
    expect(auth.signedIn).toBe(true)
    auth.clear()
    expect(auth.signedIn).toBe(true)
  })

  it('the network coming back asks no server', async () => {
    const ping = vi.fn(async () => undefined)
    vi.doMock('../../src/app/backend', async (orig) => ({ ...(await orig<typeof import('../../src/app/backend')>()), backend: () => ({ ping }) }))
    const { check } = await import('../../src/app/lib/connection')
    await check()
    expect(ping).not.toHaveBeenCalled()
  })
})
