import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, expect, it, vi } from 'vitest'

/* Saving while it waits for approval: asked for with signal, never queued, and the form is told it was not saved. */
const h = vi.hoisted(() => ({ openModal: vi.fn(), server: vi.fn(), mode: 'sync' }))
vi.mock('@/app/data', () => ({
  get DATA_MODE() {
    return h.mode
  },
  dataHooks: {},
  connected: { save: h.server },
}))
vi.mock('@/app/composables/useModal', () => ({ openModal: h.openModal }))

import { connection } from '@/app/lib/connection'
import { NotSavedYet, onAsked, type Held } from '@/app/lib/held'
import { askToSave, saveOrAsk } from '@/app/lib/saveOrAsk'
import { useAuthStore } from '@/app/stores/auth'

const held: Held = { approval: true, action: 'Tasks.edit', subject_type: 'Tasks', subject_id: 'u-1', label: 'Inspect the roof', open: null, creates: false, changes: [], preview: { typeName: 'Change a task', steps: [] } }

beforeEach(() => {
  setActivePinia(createPinia())
  vi.clearAllMocks()
  connection.lost = false
  vi.spyOn(useAuthStore(), 'waits').mockImplementation((a: string) => a === 'Tasks.edit')
})

it('a change that waits is never kept on the phone to be refused later', async () => {
  const onPhone = vi.fn(async () => 'kept')
  h.server.mockResolvedValue('asked')
  expect(await saveOrAsk(['Tasks', { name: 'x' }, 'u-1'], onPhone)).toBe('asked')
  connection.lost = true
  await expect(saveOrAsk(['Tasks', { name: 'x' }, 'u-1'], onPhone)).rejects.toBeInstanceOf(NotSavedYet)
  expect(onPhone).not.toHaveBeenCalled()
  expect(await saveOrAsk(['Tasks', { name: 'x' }], onPhone)).toBe('kept') // a new one does not wait
})

it('once sent, only the form on top closes and drops its draft', async () => {
  const ended: string[] = []
  const back = [onAsked('sheet', () => ended.push('page under it')), onAsked('sheet', () => ended.push('form')), onAsked('draft', () => ended.push('draft'))]
  h.openModal.mockImplementation((_c: unknown, p: { send: (i: { note: string }) => Promise<unknown> }) => ({ result: p.send({ note: 'why' }) }))
  const send = vi.fn(async () => ({ data: { approval_request: { number: 'R-1' } } }))
  await expect(askToSave(held, send)).rejects.toMatchObject({ sent: true, errors: { '': [] } })
  expect(send).toHaveBeenCalledWith('why')
  expect(ended).toEqual(['draft', 'form'])
  back.forEach((off) => off())
})

it('gives the form its answer when the approval was switched off meanwhile, even if the question was closed', async () => {
  const saved = { data: { uuid: 'u-1' } }
  // closed while the answer was still on its way
  h.openModal.mockImplementation((_c: unknown, p: { send: (i: { note: string }) => Promise<unknown> }) => {
    void p.send({ note: '' })
    return { result: Promise.resolve() }
  })
  const send = vi.fn(async () => new Promise((r) => setTimeout(() => r(saved), 5)))
  expect(await askToSave(held, send)).toEqual(saved)
  expect(send).toHaveBeenCalledTimes(1)
})
