import { beforeEach, describe, expect, it, vi } from 'vitest'

/** the feed's checksum goes to the download, and coming back after a while asks again. */
const api = vi.fn()
const nativeCall = vi.fn()
vi.mock('@/app/lib/api', async (orig) => ({ ...(await orig<typeof import('@/app/lib/api')>()), api: (...a: unknown[]) => api(...a) }))
vi.mock('@/app/lib/native', async (orig) => ({ ...(await orig<typeof import('@/app/lib/native')>()), IS_APP: true, APP_VERSION: '1.0.0', APP_BUILD: '10', nativeCall: (...a: unknown[]) => nativeCall(...a) }))

const feed = { data: { latest: '1.1.0', minimum: null, url: 'https://x/app', apk_url: 'https://x/apk', size: 8_400_000, sha256: 'a'.repeat(64), version_code: 11, minimum_code: null, released_at: '2026-11-07', changelog: [{ type: 'NEW', description: 'Voice notes' }] } }

beforeEach(() => {
  api.mockReset()
  nativeCall.mockReset()
  localStorage.clear()
  vi.resetModules()
  vi.useRealTimers()
})

describe('app updates', () => {
  it('keeps what the feed says and hands the checksum to the download', async () => {
    api.mockResolvedValue(feed)
    nativeCall.mockResolvedValue({ started: true })
    const u = await import('../../src/app/lib/appUpdate')
    await u.checkAppVersion()
    expect(u.updateInfo.value).toMatchObject({ version: '1.1.0', build: 11, releasedAt: '2026-11-07', mb: 8 })
    await u.startUpdate()
    expect(nativeCall).toHaveBeenCalledWith('MobileUpdater.Download', { url: 'https://x/apk', version: '1.1.0', expectedSize: 8_400_000, sha256: 'a'.repeat(64) })
  })

  it('asks again on return only when the last answer is older than 15 minutes', async () => {
    vi.useFakeTimers()
    api.mockResolvedValue(feed)
    const u = await import('../../src/app/lib/appUpdate')
    u.startAppVersionChecks()
    await vi.advanceTimersByTimeAsync(0)
    expect(api).toHaveBeenCalledTimes(0) // the first check waits for the start to settle
    await vi.advanceTimersByTimeAsync(8000)
    expect(api).toHaveBeenCalledTimes(1)

    const back = () => document.dispatchEvent(new Event('visibilitychange'))
    await vi.advanceTimersByTimeAsync(10 * 60_000)
    back()
    await vi.advanceTimersByTimeAsync(0)
    expect(api).toHaveBeenCalledTimes(1) // 10 minutes: not yet

    await vi.advanceTimersByTimeAsync(10 * 60_000)
    back()
    await vi.advanceTimersByTimeAsync(0)
    expect(api).toHaveBeenCalledTimes(2) // 20 minutes since the answer
  })
  it('decides on version codes, never names, and remembers Later by code', async () => {
    // a lower name with a higher code is newer
    api.mockResolvedValue({ data: { ...feed.data, latest: '0.9.0', version_code: 12 } })
    const u = await import('../../src/app/lib/appUpdate')
    await u.checkAppVersion()
    expect(u.updateState.value).toBe('available')
    u.updateLater()
    expect(u.updateState.value).toBe(null)
    expect(localStorage.getItem('bootbox.appLater')).toBe('"#12"')

    // a higher name with the installed code is not
    api.mockResolvedValue({ data: { ...feed.data, latest: '2.0.0', version_code: 10 } })
    await u.checkAppVersion()
    expect(u.updateAvailable.value).toBe(false)

    // below the minimum code: required, Later cannot put it off
    api.mockResolvedValue({ data: { ...feed.data, version_code: 13, minimum_code: 11 } })
    await u.checkAppVersion()
    u.updateLater()
    expect(u.updateState.value).toBe('required')
  })
})
