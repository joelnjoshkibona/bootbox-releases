import { describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import { createLeaveGuard, isLeaving } from '@/app/composables/useLeaveGuard'

const from = { path: '/roles/1' }
const away = { path: '/forms', fullPath: '/forms?page=2' }
const flush = () => new Promise((r) => setTimeout(r, 0))

describe('useLeaveGuard', () => {
  it('lets clean pages and same-page query changes through', () => {
    const dirty = ref(false)
    const g = createLeaveGuard(dirty, vi.fn())
    expect(g.check(away, from)).toBe(true)
    dirty.value = true
    expect(isLeaving({ path: '/roles/1' }, from)).toBe(false)
    expect(g.check({ path: '/roles/1', fullPath: '/roles/1?tab=menus' }, from)).toBe(true)
  })

  it('holds a navigation while dirty and stays on Stay', () => {
    const navigate = vi.fn()
    const g = createLeaveGuard(ref(true), navigate)
    expect(g.check(away, from)).toBe(false)
    expect(g.open.value).toBe(true)
    g.stay()
    expect(g.open.value).toBe(false)
    expect(navigate).not.toHaveBeenCalled()
  })

  it('discards then leaves to the held target, bypassing the guard once', async () => {
    const dirty = ref(true)
    const discard = vi.fn(() => (dirty.value = true)) // even if still dirty, the leave goes through
    const box: { g?: ReturnType<typeof createLeaveGuard> } = {}
    const navigate = vi.fn((to) => expect(box.g!.check({ path: String(to) }, from)).toBe(true))
    const g = (box.g = createLeaveGuard(dirty, navigate, { discard }))
    g.check(away, from)
    g.discardAndLeave()
    expect(discard).toHaveBeenCalled()
    expect(navigate).toHaveBeenCalledWith('/forms?page=2')
    await flush()
    expect(g.check(away, from)).toBe(false) // bypass is one-shot
  })

  it('saves then leaves, and stays when the save fails', async () => {
    const navigate = vi.fn()
    const save = vi.fn().mockRejectedValueOnce(new Error('422')).mockResolvedValueOnce(undefined)
    const g = createLeaveGuard(ref(true), navigate, { save })
    g.check(away, from)
    await g.saveAndLeave()
    expect(navigate).not.toHaveBeenCalled()
    expect(g.open.value).toBe(true)
    await g.saveAndLeave()
    expect(navigate).toHaveBeenCalledWith('/forms?page=2')
  })

  it('asks the browser before closing the tab only while dirty', () => {
    const dirty = ref(false)
    const g = createLeaveGuard(dirty, vi.fn())
    const e = new Event('beforeunload', { cancelable: true }) as BeforeUnloadEvent
    g.onBeforeUnload(e)
    expect(e.defaultPrevented).toBe(false)
    dirty.value = true
    g.onBeforeUnload(e)
    expect(e.defaultPrevented).toBe(true)
  })

  it('holds an action (closing a record dialog) while dirty, and runs it on Discard', async () => {
    const dirty = ref(true)
    const close = vi.fn()
    const g = createLeaveGuard(dirty, vi.fn(), { discard: () => (dirty.value = false) })
    expect(g.hold(close)).toBe(false)
    expect(g.open.value).toBe(true)
    g.discardAndLeave()
    expect(close).toHaveBeenCalledOnce()
    await flush()
    expect(g.hold(close)).toBe(true) // clean now: nothing to ask
  })

  it('saves, then runs the held action; a failed save keeps the dialog open', async () => {
    const close = vi.fn()
    let fail = true
    const g = createLeaveGuard(ref(true), vi.fn(), { save: () => (fail ? Promise.reject(new Error('no')) : Promise.resolve()) })
    g.hold(close)
    await g.saveAndLeave()
    expect(close).not.toHaveBeenCalled()
    expect(g.open.value).toBe(true)
    fail = false
    await g.saveAndLeave()
    expect(close).toHaveBeenCalledOnce()
  })
})
