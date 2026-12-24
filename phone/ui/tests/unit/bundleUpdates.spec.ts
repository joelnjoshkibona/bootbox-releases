import { beforeEach, describe, expect, it, vi } from 'vitest'

/**
 * after each update check a newer bundle for this APK is offered (available), and downloaded only when the user
 * taps Download (server mode: by the plugin with the API's address and hash; feed mode: by the phone's server, which keeps
 * them); then it waits for a restart. An APK update comes
 * first; a withdrawn bundle sends the phone back; a failed one is not fetched again in that launch, unless the user
 * asks (Try again on the Updates page).
 */
const api = vi.fn()
const nativeCall = vi.fn()
vi.mock('@/app/lib/api', async (orig) => ({ ...(await orig<typeof import('@/app/lib/api')>()), api: (...a: unknown[]) => api(...a) }))
vi.mock('@/app/lib/native', async (orig) => ({ ...(await orig<typeof import('@/app/lib/native')>()), IS_APP: true, APP_VERSION: '1.2.0', APP_BUILD: '12', nativeCall: (...a: unknown[]) => nativeCall(...a) }))

const sha = 'c'.repeat(64)
const release = (bundle: unknown, over: Record<string, unknown> = {}) => ({ data: { latest: '1.2.0', minimum: null, url: 'https://x/app', apk_url: 'https://x/apk', size: 40_000_000, sha256: 'a'.repeat(64), version_code: 12, minimum_code: null, released_at: '2026-11-26', changelog: [], bundle, ...over } })
const serverBundle = { for_code: 12, number: 2, url: 'https://x/api/mobile/ota/download/1.2.0', sha256: sha, size: 11_000_000, released_at: '2026-11-26', notes: ['A clearer list'] }

/** The phone's own server: which bundle runs, and what the feed mode endpoints answer. */
function phoneServer(installed: number, routes: Record<string, unknown> = {}) {
  const calls: string[] = []
  vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
    const path = String(url).replace(/\?.*$/, '')
    calls.push(`${init?.method ?? 'GET'} ${path}`)
    const body = path.endsWith('/bundle/installed') ? { number: installed, notes: installed ? ['Running'] : [] } : routes[path] ?? { ok: true }
    return new Response(JSON.stringify(body), { status: 200 })
  }))
  return calls
}

beforeEach(() => {
  api.mockReset()
  nativeCall.mockReset()
  localStorage.clear()
  vi.resetModules()
  vi.unstubAllGlobals()
  vi.unstubAllEnvs()
})

async function load() {
  const u = await import('../../src/app/lib/appUpdate')
  const b = await import('../../src/app/lib/appBundle')
  return { u, b }
}

describe('bundle updates, server mode', () => {
  it('a newer bundle for this APK is offered, not downloaded, until the user taps Download', async () => {
    api.mockResolvedValue(release(serverBundle))
    phoneServer(1)
    nativeCall.mockImplementation(async (m: string) => (m === 'MobileUpdater.CheckBundleStatus' ? { ready: false, inProgress: false } : { status: 'downloading' }))
    const { u, b } = await load()
    await u.checkAppVersion()
    await b.checkBundle()
    await b.checkBundle()
    expect(nativeCall).not.toHaveBeenCalledWith('MobileUpdater.DownloadBundle', expect.anything())
    expect(b.appBundle).toMatchObject({ installed: 1, phase: 'available', later: false })
    await b.downloadBundle()
    expect(nativeCall).toHaveBeenCalledWith('MobileUpdater.DownloadBundle', { url: serverBundle.url, sha256: sha, bundle: 2, size: 11_000_000 })
    expect(b.appBundle).toMatchObject({ installed: 1, phase: 'downloading', later: true })
  })

  it('a bundle already downloaded, or still downloading, from an earlier launch is picked up, not asked again', async () => {
    for (const [status, phase] of [[{ ready: true }, 'ready'], [{ inProgress: true, downloading: 2 }, 'downloading']] as const) {
      vi.resetModules()
      nativeCall.mockReset()
      api.mockResolvedValue(release(serverBundle))
      phoneServer(1)
      nativeCall.mockImplementation(async (m: string) => (m === 'MobileUpdater.CheckBundleStatus' ? status : null))
      const { u, b } = await load()
      await u.checkAppVersion()
      await b.checkBundle()
      expect(b.appBundle.phase).toBe(phase)
    }
  })

  it('the bundle running, another APK\'s, or one without a valid hash is not fetched', async () => {
    for (const [bundle, installed] of [[serverBundle, 2], [{ ...serverBundle, for_code: 13 }, 0], [{ ...serverBundle, sha256: 'x' }, 0]] as const) {
      vi.resetModules()
      nativeCall.mockReset()
      api.mockResolvedValue(release(bundle))
      phoneServer(installed)
      const { u, b } = await load()
      await u.checkAppVersion()
      await b.checkBundle()
      expect(nativeCall).not.toHaveBeenCalledWith('MobileUpdater.DownloadBundle', expect.anything())
    }
  })

  it('an APK update on offer comes first', async () => {
    api.mockResolvedValue(release(serverBundle, { latest: '1.3.0', version_code: 13 }))
    phoneServer(0)
    const { u, b } = await load()
    await u.checkAppVersion()
    expect(u.updateState.value).toBe('available')
    await b.checkBundle()
    expect(nativeCall).not.toHaveBeenCalledWith('MobileUpdater.DownloadBundle', expect.anything())
  })

  it('a withdrawn bundle sends a phone running one back, once, and Restart goes through the phone\'s server', async () => {
    api.mockResolvedValue(release({ for_code: 12, number: 0, rollback: true }))
    const calls = phoneServer(2)
    const { u, b } = await load()
    await u.checkAppVersion()
    await b.checkBundle()
    await b.checkBundle()
    expect(calls.filter((c) => c === 'POST /api/native/update/bundle/reset')).toHaveLength(1)
    expect(b.appBundle).toMatchObject({ rollback: true, phase: 'ready' })
    await b.restartIntoBundle()
    expect(calls).toContain('POST /api/native/update/bundle/restart')
  })

  it('the plugin\'s events move it to ready or failed, and a failed bundle is not fetched again', async () => {
    api.mockResolvedValue(release(serverBundle))
    phoneServer(0)
    nativeCall.mockImplementation(async (m: string) => (m === 'MobileUpdater.CheckBundleStatus' ? { ready: false } : { status: 'downloading' }))
    const { u, b } = await load()
    b.startBundleChecks()
    await u.checkAppVersion()
    await vi.waitFor(() => expect(b.appBundle.phase).toBe('available'))
    await b.downloadBundle()
    expect(nativeCall).toHaveBeenCalledWith('MobileUpdater.DownloadBundle', expect.anything())
    const fire = (event: string, payload: unknown) => document.dispatchEvent(new CustomEvent('native-event', { detail: { event: `Native\\Mobile\\Events\\MobileUpdater\\${event}`, payload: JSON.stringify(payload) } }))
    fire('BundleProgress', { percent: 40 })
    expect(b.appBundle).toMatchObject({ phase: 'downloading', percent: 40 })
    fire('BundleReady', { bundle: 2 })
    expect(b.appBundle.phase).toBe('ready')
    fire('BundleFailed', { error: 'SHA-256 mismatch' })
    expect(b.appBundle.phase).toBe('failed')
    await b.checkBundle()
    expect(nativeCall.mock.calls.filter((c) => c[0] === 'MobileUpdater.DownloadBundle')).toHaveLength(1)
    // Try again on the Updates page fetches it once more in this launch
    await b.retryBundle()
    expect(nativeCall.mock.calls.filter((c) => c[0] === 'MobileUpdater.DownloadBundle')).toHaveLength(2)
    expect(b.appBundle.phase).toBe('downloading')
  })
})

describe('bundle updates, feed mode', () => {
  it('the phone\'s server starts the download: the address and hash never reach the page', async () => {
    vi.stubEnv('VITE_UPDATE_SOURCE', 'feed')
    const calls = phoneServer(0, {
      '/api/native/update/check': { state: 'current', page: 'https://x/', installed: { name: '1.2.0', code: 12 }, latest: { versionCode: 12, versionName: '1.2.0', minimumCode: 1, size: 40_000_000, date: null, notes: null, changes: [] }, bundle: { state: 'available', installed: 0, number: 2, size: 11_000_000, notes: ['A clearer list'], queued: false } },
      '/api/native/update/bundle/download': { ok: true, result: { status: 'downloading' } },
    })
    nativeCall.mockImplementation(async (m: string) => (m === 'MobileUpdater.CheckBundleStatus' ? { ready: false } : null))
    const { u, b } = await load()
    expect(u.UPDATE_SOURCE).toBe('feed')
    await u.checkAppVersion()
    await b.checkBundle()
    expect(calls).not.toContain('POST /api/native/update/bundle/download')
    expect(b.appBundle.phase).toBe('available')
    await b.downloadBundle()
    expect(calls).toContain('POST /api/native/update/bundle/download')
    expect(nativeCall).not.toHaveBeenCalledWith('MobileUpdater.DownloadBundle', expect.anything())
    expect(b.appBundle.phase).toBe('downloading')
  })
})
