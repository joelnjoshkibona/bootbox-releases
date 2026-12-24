import type { BundlePhase } from '@/app/lib/appBundle'

/*
 * APK updates and bundle updates on one page: what the Updates page (and the signals that lead to it) say about an in-app update (a bundle),
 * beside the APK's own steps. Pure, so every combination is tested (tests/unit/updatesView.spec.ts).
 */

/** Where an in-app update stands, or null when there is none to show. An APK update always comes first. */
export type BundleStep = 'available' | 'downloading' | 'ready' | 'failed' | 'rollback' | null

export interface BundleState {
  phase: BundlePhase
  offer: { number: number } | null
  rollback: boolean
}

/** `apkBusy`: an APK update is offered, required or under way (it replaces the app, a bundle with it). */
export function bundleStep(apkBusy: boolean, b: BundleState): BundleStep {
  if (apkBusy) return null
  if (b.rollback && b.phase === 'ready') return 'rollback'
  if (!b.offer) return null
  return b.phase === 'available' || b.phase === 'downloading' || b.phase === 'ready' || b.phase === 'failed' ? b.phase : null
}

/** Something waits for the user (the dot on the profile picture, the New badge): an APK update, a bundle to download or to restart into. */
export function updateWaiting(apkAvailable: boolean, b: BundleState): boolean {
  const step = bundleStep(false, b)
  return apkAvailable || step === 'available' || step === 'ready' || step === 'rollback'
}

export interface Change { type: string; text: string }
const KINDS = ['NEW', 'IMPROVED', 'FIXED', 'SECURITY', 'ISSUE']

/** A bundle's notes as the page's change list: "FIXED: text" keeps its kind, a plain line is NEW. */
export function bundleChanges(notes: string[]): Change[] {
  return notes
    .map((n) => n.trim())
    .filter(Boolean)
    .map((n) => {
      const m = n.match(/^([A-Z]+):\s*(.+)$/)
      return m && KINDS.includes(m[1]!) ? { type: m[1]!, text: m[2]! } : { type: 'NEW', text: n }
    })
}

/** "1.2.0 (build 12) · update 2": the version, its build, and the bundle running on it. */
export function versionText(version: string, build: number | null, bundle: number, words: { build: (n: number) => string; update: (n: number) => string }): string {
  const v = build ? `${version} (${words.build(build)})` : version
  return bundle > 0 ? `${v} · ${words.update(bundle)}` : v
}
