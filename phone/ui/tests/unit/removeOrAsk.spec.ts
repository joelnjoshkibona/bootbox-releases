import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

/* Deleting while it waits for approval: it is asked for, and the screen that asked never goes on to say "Deleted". */
const { check, openModal } = vi.hoisted(() => ({ check: vi.fn(), openModal: vi.fn() }))
vi.mock('@/app/data', () => ({ DATA_MODE: 'connected', dataHooks: {}, connected: { remove: vi.fn() }, approvalGate: { check, send: vi.fn() } }))
vi.mock('@/app/composables/useModal', () => ({ openModal }))

import { ApiError } from '@/app/lib/api'
import { removeOrAsk } from '@/app/lib/removeOrAsk'

const settled = async (p: Promise<unknown>) => {
  let done = false
  void p.then(() => (done = true))
  await new Promise((r) => setTimeout(r, 20))
  return done
}

describe('a delete on the phone', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.clearAllMocks()
  })

  it('runs at once while nothing holds it', async () => {
    expect(await settled(removeOrAsk('Tasks', 'u-1', async () => undefined))).toBe(true)
    expect(check).not.toHaveBeenCalled()
  })

  it('is asked for when the server says it waits, and is not reported as done', async () => {
    check.mockResolvedValue({ needed: true, open: null, preview: { typeName: 'Delete a task', label: 'Inspect the roof', steps: [] } })
    const held = async () => {
      throw new ApiError(409, 'This needs approval', {}, { approval: true })
    }
    expect(await settled(removeOrAsk('Tasks', 'u-1', held))).toBe(false)
    expect(check).toHaveBeenCalledWith('Tasks.delete', expect.objectContaining({ type: 'Tasks', id: 'u-1' }))
    expect(openModal.mock.calls[0][1].subject.label).toBe('Inspect the roof')
  })
})
