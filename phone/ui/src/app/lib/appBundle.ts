import { appLog } from '@/app/device/log'
import { reactive } from 'vue'
import { IS_APP, nativeCall } from '@/app/lib/native'
import { UPDATE_SOURCE, afterAppVersionCheck, installedBuild, latestBundle, updateState, type BundleOffer } from '@/app/lib/appUpdate'
import { skipNextLock } from '@/app/lock/lock'

/**
 * bundle updates, a new copy of the app's own files (screens and PHP) with no new APK.
 *
 * Every update check (appUpdate.ts: at launch, on the sign-in screens, hourly, on return) also says whether a bundle for
 * this APK is out: in feed mode the phone's server read it from latest.json (and keeps its address and hash), in server
 * mode the API sent it with /app/version. A newer one is only offered: a notice says it is out and opens the Updates
 * page (AppBundleReady; the sign-in screens keep their own card), where the user taps Download, as for an APK update.
 * The updater plugin then downloads it (checked against its SHA-256 before it is queued as updates/pending.zip; NativePHP
 * applies it at the next cold start) and the page offers Restart to finish. Later leaves it there (the profile dot,
 * Profile > Updates); once downloaded it also applies the next time the app is opened. A download already under way or
 * finished (an earlier launch) is picked up, not asked again. An APK update on offer or required always comes first. A withdrawn bundle (rollback) sends a phone running one
 * back to the APK's own files with the same restart. The phone's server says which bundle runs (bundle.json) and does the
 * restart and the reset in both modes.
 */
export type BundlePhase = 'idle' | 'available' | 'downloading' | 'ready' | 'failed'

export const appBundle = reactive<{
  /** the bundle running now (0: the APK's own files) and what changed in it */
  installed: number
  installedNotes: string[]
  phase: BundlePhase
  percent: number
  offer: BundleOffer | null
  /** the restart goes back to the APK's own files */
  rollback: boolean
  /** the question was put off for this launch */
  later: boolean
}>({ installed: 0, installedNotes: [], phase: 'idle', percent: 0, offer: null, rollback: false, later: false })

const FEED = UPDATE_SOURCE === 'feed'

/** The phone's own server, /api/native/update/bundle/*: plain JSON, never from a cache. */
async function phone<T>(path: string, method: 'GET' | 'POST' = 'GET'): Promise<T | null> {
  try {
    const res = await fetch(`/api/native/update/bundle/${path}${method === 'GET' ? `?_=${Date.now()}` : ''}`, { method, headers: { Accept: 'application/json' }, cache: 'no-store' })
    return res.ok ? ((await res.json()) as T) : null
  } catch {
    return null
  }
}

/** A bundle that failed (a cut download, a wrong checksum) is not fetched again until the app starts again. */
const failed = new Set<string>()
const key = (o: BundleOffer) => `${o.forCode}:${o.number}`

let running: Promise<void> | null = null
/** After a check: which bundle runs, and the offered one (available, or picked up when already downloading or downloaded), or the withdrawal. One at a time. */
export function checkBundle(): Promise<void> {
  running ??= runCheck().finally(() => (running = null))
  return running
}

async function runCheck(): Promise<void> {
  if (!IS_APP) return
  const mine = await phone<{ number: number; notes: string[] }>('installed')
  if (mine) {
    appBundle.installed = mine.number
    appBundle.installedNotes = mine.notes ?? []
  }
  const offer = latestBundle()
  if (!offer || (installedBuild() && offer.forCode !== installedBuild())) return // none, or another APK's
  if (offer.rollback) {
    if (appBundle.installed < 1 || appBundle.rollback) return
    await phone('reset', 'POST')
    appBundle.rollback = true
    appBundle.offer = null
    appBundle.phase = 'ready'
    appLog.warn('update', `bundle ${appBundle.installed} withdrawn: the APK's own files at the restart`)
    return
  }
  if (offer.number <= appBundle.installed || updateState.value || failed.has(key(offer))) return // an APK update comes first
  if (appBundle.offer && key(appBundle.offer) === key(offer) && appBundle.phase !== 'idle' && appBundle.phase !== 'failed') return
  appBundle.offer = offer
  const s = await nativeCall<{ ready?: boolean; inProgress?: boolean; downloading?: number }>('MobileUpdater.CheckBundleStatus', { bundle: offer.number })
  if (s === null) return // an APK without bundle support: nothing to do
  if (s.ready || offer.queued) {
    appBundle.phase = 'ready'
    return
  }
  if (s.inProgress && s.downloading === offer.number) {
    appBundle.phase = 'downloading'
    return
  }
  appBundle.phase = 'available' // the user downloads it (downloadBundle), as an APK update
  appLog.info('update', `bundle ${offer.number} for build ${offer.forCode}: available`)
}

let starting: Promise<void> | null = null
/** Download (the Updates page, the sign-in card): the offered bundle is fetched and checked, then waits for the restart. */
export function downloadBundle(): Promise<void> {
  appBundle.later = true // the user is on the page that shows it: the notice is not put up again over it
  starting ??= startDownload().finally(() => (starting = null))
  return starting
}

async function startDownload(): Promise<void> {
  const offer = appBundle.offer
  if (!IS_APP || !offer || offer.rollback || (appBundle.phase !== 'available' && appBundle.phase !== 'failed')) return
  failed.delete(key(offer))
  appBundle.phase = 'downloading'
  appBundle.percent = 0
  appLog.info('update', `bundle ${offer.number} for build ${offer.forCode}: downloading`)
  // feed mode: the phone's server reads the feed again and hands its own address and hash to the plugin
  const started = FEED
    ? await phone<{ ok?: boolean; result?: { status?: string } }>('download', 'POST').then((r) => (r?.ok ? r.result ?? null : null))
    : await nativeCall<{ status?: string }>('MobileUpdater.DownloadBundle', { url: offer.url, sha256: offer.sha256, bundle: offer.number, ...(offer.size ? { size: offer.size } : {}) })
  if (started?.status === 'ready') appBundle.phase = 'ready'
  else if (started?.status !== 'downloading') {
    appBundle.phase = 'failed'
    failed.add(key(offer))
    appLog.error('update', `bundle ${offer.number}: the download did not start`)
  }
}

/** Try again (the Updates page): a download that failed is tried once more in this launch. */
export const retryBundle = downloadBundle

/** Restart now: the app comes back in a new process, which applies the queued bundle (or the APK's own files). */
export async function restartIntoBundle(): Promise<void> {
  skipNextLock() // the restart is not the user being away
  appLog.info('update', appBundle.rollback ? 'restart: back to the APK\'s own files' : `restart into bundle ${appBundle.offer?.number ?? '?'}`)
  await phone('restart', 'POST')
}

/** Return to the installed version: the APK's own files from the next start, then the restart. */
export async function resetToInstalled(): Promise<void> {
  await phone('reset', 'POST')
  appBundle.rollback = true
  appBundle.phase = 'ready'
  await restartIntoBundle()
}

/** Later: the question goes for this launch; the bundle still applies the next time the app is opened. */
export function bundleLater() {
  appBundle.later = true
}

let listening = false
function listen() {
  if (listening) return
  listening = true
  document.addEventListener('native-event', (e) => {
    const d = (e as CustomEvent<{ event?: string; payload?: unknown }>).detail
    const name = d?.event ?? ''
    if (!name.includes('MobileUpdater\\Bundle')) return
    let body: { percent?: number; bundle?: number; error?: string } = {}
    try {
      body = (typeof d?.payload === 'string' ? JSON.parse(d.payload) : d?.payload) ?? {}
    } catch {
      /* a payload that is not JSON carries nothing needed here */
    }
    if (name.endsWith('BundleProgress')) {
      if (appBundle.phase !== 'ready') appBundle.phase = 'downloading'
      appBundle.percent = Math.max(0, Math.min(100, Math.round(Number(body.percent) || 0)))
    } else if (name.endsWith('BundleReady')) {
      appBundle.phase = 'ready'
      appBundle.percent = 100
      appLog.info('update', `bundle ${body.bundle ?? '?'} queued: applies at the restart`)
    } else if (name.endsWith('BundleFailed')) {
      appBundle.phase = 'failed'
      if (appBundle.offer) failed.add(key(appBundle.offer))
      appLog.error('update', `bundle download failed: ${String(body.error ?? 'unknown').slice(0, 200)}`) // codes and outcomes only
    }
  })
}

/** Starts with the update checks (main.ts): every check is followed by the bundle's. */
export function startBundleChecks() {
  if (!IS_APP) return
  listen()
  afterAppVersionCheck(() => void checkBundle())
}
