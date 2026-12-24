import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { readFileSync } from 'node:fs'

/**
 * updating never needs a sign-in. The sign-in screens ask at once (not 8 s after launch) and show a newer version
 * with Update now, which downloads in place; Check for updates at their foot asks now; signing in asks again.
 */
const api = vi.fn()
const nativeCall = vi.fn()
vi.mock('vue-i18n', () => ({ useI18n: () => ({ t: (k: string, p?: Record<string, unknown>) => (p ? `${k} ${JSON.stringify(p)}` : k) }) }))
vi.mock('@/app/lib/api', async (orig) => ({ ...(await orig<typeof import('@/app/lib/api')>()), api: (...a: unknown[]) => api(...a) }))
vi.mock('@/app/lib/native', async (orig) => ({ ...(await orig<typeof import('@/app/lib/native')>()), IS_APP: true, APP_VERSION: '1.0.0', APP_BUILD: '10', nativeCall: (...a: unknown[]) => nativeCall(...a) }))

const feed = { data: { latest: '1.1.0', minimum: null, url: 'https://x/app', apk_url: 'https://x/apk', size: 8_400_000, sha256: 'a'.repeat(64), version_code: 11, minimum_code: null, released_at: '2026-11-07', changelog: [{ type: 'NEW', description: 'Voice notes' }] } }
const current = { data: { ...feed.data, latest: '1.0.0', version_code: 10 } }

beforeEach(() => {
  api.mockReset()
  nativeCall.mockReset()
  localStorage.clear()
  vi.resetModules()
})

describe('updates before signing in', () => {
  it('the card asks at once and offers a newer version, put off or not, with Update now in place', async () => {
    api.mockResolvedValue(feed)
    nativeCall.mockResolvedValue({ started: true })
    localStorage.setItem('bootbox.appLater', '"#11"')
    const LoginUpdate = (await import('@/modules/auth/components/LoginUpdate.vue')).default
    const w = mount(LoginUpdate)
    await flushPromises()
    expect(api).toHaveBeenCalledTimes(1)
    expect(w.find('[data-testid="login-update"]').text()).toContain('phoneApp.updateReadyV')
    expect(w.text()).toContain('Voice notes')
    await w.get('[data-testid="login-update-go"]').trigger('click')
    await flushPromises()
    expect(nativeCall).toHaveBeenCalledWith('MobileUpdater.Download', expect.objectContaining({ url: 'https://x/apk', sha256: 'a'.repeat(64) }))
  })

  it('Check for updates at the foot asks now and says the result', async () => {
    api.mockResolvedValue(current)
    const Link = (await import('@/modules/auth/components/CheckUpdatesLink.vue')).default
    const w = mount(Link)
    expect(w.text()).toContain('auth.login.updates.check')
    expect(w.text()).toContain('1.0.0')
    await w.get('button').trigger('click')
    await flushPromises()
    expect(api).toHaveBeenCalledTimes(1)
    expect(w.text()).toContain('auth.login.updates.upToDate')
  })

  it('one check at a time, none again within a minute unless asked (a sign-in asks with 0)', async () => {
    let answer: (v: unknown) => void = () => undefined
    api.mockImplementation(() => new Promise((r) => (answer = r)))
    const u = await import('@/app/lib/appUpdate')
    const a = u.checkAppVersionSoon()
    const b = u.checkAppVersion()
    expect(api).toHaveBeenCalledTimes(1)
    answer(current)
    await Promise.all([a, b])
    await u.checkAppVersionSoon()
    expect(api).toHaveBeenCalledTimes(1)
    api.mockResolvedValue(current)
    await u.checkAppVersionSoon(0)
    expect(api).toHaveBeenCalledTimes(2)
  })

  it('the phone sign-in has no reassurance line; the shell carries the card and the link', () => {
    expect(readFileSync('src/modules/auth/screens/SignIn.vue', 'utf8')).not.toContain('phone.auth.protected')
    const shell = readFileSync('src/modules/auth/screens/AuthShell.vue', 'utf8')
    expect(shell).toContain('<LoginUpdate')
    expect(shell).toContain('<CheckUpdatesLink')
  })
})
