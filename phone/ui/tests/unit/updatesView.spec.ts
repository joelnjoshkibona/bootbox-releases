import { describe, expect, it } from 'vitest'
import { bundleStep, updateWaiting } from '@/app/lib/updatesView'

const b = (o: Partial<{ phase: 'idle' | 'available' | 'downloading' | 'ready' | 'failed'; offer: { number: number } | null; rollback: boolean }> = {}) => ({ phase: 'idle' as const, offer: { number: 2 }, rollback: false, ...o })

describe('an in-app update on the Updates page', () => {
  it('shows where the bundle stands: available, downloading, ready, failed; nothing when idle or none is offered', () => {
    expect(bundleStep(false, b({ phase: 'available' }))).toBe('available')
    expect(bundleStep(false, b({ phase: 'downloading' }))).toBe('downloading')
    expect(bundleStep(false, b({ phase: 'ready' }))).toBe('ready')
    expect(bundleStep(false, b({ phase: 'failed' }))).toBe('failed')
    expect(bundleStep(false, b())).toBeNull()
    expect(bundleStep(false, b({ phase: 'ready', offer: null }))).toBeNull()
  })

  it('an APK update comes first: the bundle is not shown beside it', () => {
    expect(bundleStep(true, b({ phase: 'ready' }))).toBeNull()
  })

  it('a withdrawn bundle is a restart back to the installed files, offer or not', () => {
    expect(bundleStep(false, b({ phase: 'ready', rollback: true, offer: null }))).toBe('rollback')
  })

  it('the dot waits for an APK update, a bundle to download or to restart into, not while one downloads', () => {
    expect(updateWaiting(false, b({ phase: 'available' }))).toBe(true)
    expect(updateWaiting(true, b())).toBe(true)
    expect(updateWaiting(false, b({ phase: 'ready' }))).toBe(true)
    expect(updateWaiting(false, b({ phase: 'ready', rollback: true, offer: null }))).toBe(true)
    expect(updateWaiting(false, b({ phase: 'downloading' }))).toBe(false)
    expect(updateWaiting(false, b({ phase: 'failed' }))).toBe(false)
    expect(updateWaiting(false, b())).toBe(false)
  })
})
