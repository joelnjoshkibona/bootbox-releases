import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createTabLock, type ChannelLike } from '@/app/composables/useTabId'

/** An in-memory BroadcastChannel: every instance of a name hears every other instance, never itself. */
function bus() {
  const channels = new Map<string, Set<FakeChannel>>()
  class FakeChannel implements ChannelLike {
    onmessage: ((e: { data: unknown }) => void) | null = null
    constructor(private name: string) {
      if (!channels.has(name)) channels.set(name, new Set())
      channels.get(name)!.add(this)
    }
    postMessage(message: unknown) {
      channels.get(this.name)!.forEach((c) => c !== this && queueMicrotask(() => c.onmessage?.({ data: message })))
    }
    close() {
      channels.get(this.name)!.delete(this)
    }
  }
  return (name: string) => new FakeChannel(name)
}

describe('createTabLock', () => {
  beforeEach(() => vi.useFakeTimers())
  afterEach(() => vi.useRealTimers())

  it('tells a second tab at once that the attempt is open elsewhere', async () => {
    const factory = bus()
    const first = createTabLock('bootbox-lock-U1', { channelFactory: factory })
    const second = createTabLock('bootbox-lock-U1', { channelFactory: factory })
    first.claim()
    const held = second.isHeldElsewhere()
    await vi.advanceTimersByTimeAsync(10)
    expect(await held).toBe(true)
  })

  it('answers false after the timeout when nobody holds the attempt', async () => {
    const factory = bus()
    const lone = createTabLock('bootbox-lock-U2', { channelFactory: factory })
    createTabLock('bootbox-lock-U2', { channelFactory: factory }) // present but not holding
    const held = lone.isHeldElsewhere()
    await vi.advanceTimersByTimeAsync(250)
    expect(await held).toBe(false)
  })

  it('does not hear other attempts', async () => {
    const factory = bus()
    const a = createTabLock('bootbox-lock-A', { channelFactory: factory })
    const b = createTabLock('bootbox-lock-B', { channelFactory: factory })
    a.claim()
    const held = b.isHeldElsewhere()
    await vi.advanceTimersByTimeAsync(250)
    expect(await held).toBe(false)
  })

  it('stops the first tab when a second one claims ("Use this tab")', async () => {
    const factory = bus()
    const first = createTabLock('bootbox-lock-U3', { channelFactory: factory })
    const second = createTabLock('bootbox-lock-U3', { channelFactory: factory })
    const stopped = vi.fn()
    first.onSuperseded(stopped)
    first.claim()
    await vi.advanceTimersByTimeAsync(10)
    second.claim()
    await vi.advanceTimersByTimeAsync(10)
    expect(stopped).toHaveBeenCalledTimes(1)
    // the first no longer answers pings; the second does
    const held = first.isHeldElsewhere()
    await vi.advanceTimersByTimeAsync(10)
    expect(await held).toBe(true)
    const heldBySecond = second.isHeldElsewhere()
    await vi.advanceTimersByTimeAsync(250)
    expect(await heldBySecond).toBe(false)
  })

  it('unsubscribes and releases', async () => {
    const factory = bus()
    const first = createTabLock('bootbox-lock-U4', { channelFactory: factory })
    const second = createTabLock('bootbox-lock-U4', { channelFactory: factory })
    const stopped = vi.fn()
    const off = first.onSuperseded(stopped)
    first.claim()
    off()
    second.claim()
    await vi.advanceTimersByTimeAsync(10)
    expect(stopped).not.toHaveBeenCalled()
    first.release()
    second.close()
    const held = first.isHeldElsewhere()
    await vi.advanceTimersByTimeAsync(250)
    expect(await held).toBe(false)
  })
})
