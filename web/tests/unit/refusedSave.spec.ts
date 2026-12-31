import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { apiDraftsClient } from '@/app/composables/useDraft'
import { i18n } from '@/app/i18n'
import { api, apiContext, ApiError } from '@/app/lib/api'
import { SaveRefused } from '@/app/lib/refused'
import { startSayRefused } from '@/app/lib/sayRefused'
import NewRoleDialog from '@/modules/roles/pages/NewRoleDialog.vue'

/* A product's server refuses a save for a reason of its own: the user reads that reason once, and is not told to try again. */
const said = vi.hoisted(() => ({ toast: vi.fn<(...said: unknown[]) => number>(() => 7), dismissToast: vi.fn() }))
vi.mock('@/components/app/toast', () => said)
vi.mock('vue-router', async (original) => ({ ...(await original<object>()), useRoute: () => ({ params: {}, query: {} }), useRouter: () => ({ push: vi.fn(), back: vi.fn() }) }))

const WHY = 'This copy is read only.'
let answer: { status: number; body: unknown }
beforeEach(() => {
  setActivePinia(createPinia())
  vi.clearAllMocks()
  apiContext.token = 'signed-in'
  startSayRefused()
  answer = { status: 403, body: { status: false, code: 403, reason: 'read_only', message: WHY } }
  vi.stubGlobal('fetch', vi.fn(async (_url: string, init?: RequestInit) => (init?.method && init.method !== 'GET' ? new Response(JSON.stringify(answer.body), { status: answer.status }) : new Response(JSON.stringify({ status: true, data: { data: [], total: 0 } })))))
})
afterEach(() => {
  apiContext.token = null
  document.body.innerHTML = ''
  vi.unstubAllGlobals()
})

it('a new role the server refuses says why once, and the form stays open with what was typed', async () => {
  const w = mount(NewRoleDialog, { attachTo: document.body, props: { open: true } as never, global: { plugins: [i18n] } })
  await flushPromises()
  apiContext.token = 'signed-in' // the sign-in store, made with the form, starts signed out
  const name = document.body.querySelector('input') as HTMLInputElement
  name.value = 'Cashier'
  name.dispatchEvent(new Event('input'))
  await flushPromises()
  ;[...document.body.querySelectorAll('button')].filter((b) => /create/i.test(b.textContent ?? '')).at(-1)!.click()
  await vi.waitFor(() => expect(said.toast).toHaveBeenCalled())
  await flushPromises()
  expect(said.toast.mock.calls).toEqual([['Nothing was changed', expect.objectContaining({ description: WHY })]])
  expect(document.body.textContent).not.toMatch(/try again/i)
  expect((document.body.querySelector('input') as HTMLInputElement).value).toBe('Cashier')
  expect(w.emitted('update:open')).toBeUndefined()
  w.unmount()
})

it('the same reason again replaces its message', async () => {
  const save = () => api('/roles/r-1/edit', { method: 'PUT', body: {} })
  await expect(save()).rejects.toBeInstanceOf(SaveRefused)
  await expect(save()).rejects.toBeInstanceOf(SaveRefused)
  expect(said.dismissToast).toHaveBeenCalledWith(7)
})

it('says nothing for what the user did not ask for, and leaves other refusals to the form', async () => {
  await expect(apiDraftsClient.save({} as never)).rejects.toMatchObject({ status: 403 })
  for (const body of [{ message: 'You may not do this.' }, { reason: 'two_step_required', message: 'Set up two-step.' }]) {
    answer.body = body
    const e = await api('/roles/create', { method: 'POST', body: {} }).catch((x: unknown) => x)
    expect(e).toBeInstanceOf(ApiError)
    expect(e).not.toBeInstanceOf(SaveRefused)
  }
  expect(said.toast).not.toHaveBeenCalled()
})
