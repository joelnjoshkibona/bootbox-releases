import { afterEach, beforeEach, expect, it, vi } from 'vitest'

/* A product's server refuses a save for a reason of its own: the user reads that reason, whatever the screen would have said. */
const said = vi.hoisted(() => ({ toast: vi.fn<(...said: unknown[]) => number>(() => 7), dismissToast: vi.fn() }))
vi.mock('@/components/app/toast', () => said)

import { kitBackend } from '@/app/backend'
import { api, apiContext, ApiError } from '@/app/lib/api'
import { NotSavedYet } from '@/app/lib/held'
import { startSayRefused } from '@/app/lib/sayRefused'

let body: Record<string, unknown>
beforeEach(() => {
  vi.clearAllMocks()
  apiContext.token = 'signed-in'
  startSayRefused()
  body = { reason: 'read_only', message: 'This copy is read only.' }
  vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify(body), { status: 403 })))
})
afterEach(() => {
  apiContext.token = null
  vi.unstubAllGlobals()
})

it('a refused save says why, and the form is told it was not saved', async () => {
  await expect(api('/locations/create', { method: 'POST', body: {} })).rejects.toMatchObject({ status: 403, sent: false })
  expect(said.toast.mock.calls).toEqual([['Nothing was changed', expect.objectContaining({ description: 'This copy is read only.' })]])
})

it('a sync and a read mark say nothing, and neither does a refusal without a reason', async () => {
  await expect(kitBackend.syncPush!([])).rejects.toMatchObject({ status: 403 })
  await expect(kitBackend.markNotificationRead('n-1')).rejects.toMatchObject({ status: 403 })
  body = { message: 'You may not do this.' }
  const e = await api('/locations/create', { method: 'POST', body: {} }).catch((x: unknown) => x)
  expect(e).toBeInstanceOf(ApiError)
  expect(e).not.toBeInstanceOf(NotSavedYet)
  expect(said.toast).not.toHaveBeenCalled()
})
