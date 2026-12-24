import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { defineComponent, h, ref } from 'vue'
import { i18n } from '@/app/i18n'
import { useFormDraft } from '@/app/composables/useDraft'
import { api } from '@/app/lib/api'
import { NotSavedYet } from '@/app/lib/held'
import { useAuthStore } from '@/app/stores/auth'
import { startAskToSave } from '@/components/app/approvals/askToSave'
import { FormHost } from '@/components/app/forms'
import { ModalHost } from '@/components/app/modal-host'
import { Button } from '@/components/ui/button'

vi.mock('vue-router', async (original) => ({ ...(await original<object>()), useRoute: () => ({ params: {} }), useRouter: () => ({ push: vi.fn(), back: vi.fn() }) }))

const held = { approval: true, action: 'Tasks.edit', subject_type: 'Tasks', subject_id: 'u-1', label: 'Inspect the roof', open: null, creates: false, changes: [{ label: 'Due', was: '1 Dec 2026', now: null }], preview: { typeName: 'Change a task', steps: [] } }
const bodies: Record<string, unknown>[] = []
const button = (name: string) => [...document.body.querySelectorAll('button')].find((b) => b.textContent?.trim() === name)

/** A form as the generator writes one: it knows nothing of approvals. */
const outcome = ref<unknown>(null)
const open = ref(true)
const Form = defineComponent({
  setup() {
    const draft = useFormDraft({ module: 'Tasks', uuid: () => 'u-1', getPayload: () => ({}), applyPayload: () => undefined, client: { find: async () => null, forContext: async () => [], save: vi.fn(), discard: async () => undefined } as never })
    const save = async () => {
      try {
        outcome.value = await api('/tasks/u-1/edit', { method: 'PUT', body: { due_date: null } })
      } catch (e) {
        outcome.value = e
      }
    }
    return () => h(FormHost, { open: open.value, title: 'Edit task', draft, 'onUpdate:open': (v: boolean) => (open.value = v) }, { default: () => 'fields', footer: () => h(Button, { onClick: save }, () => 'Save changes') })
  },
})

beforeEach(() => {
  setActivePinia(createPinia())
  vi.spyOn(useAuthStore(), 'waits').mockImplementation((action: string) => action === 'Tasks.edit')
  outcome.value = null
  open.value = true
  bodies.length = 0
  startAskToSave()
  vi.stubGlobal('fetch', vi.fn(async (_url: string, init?: RequestInit) => {
    const body = JSON.parse(String(init?.body ?? '{}'))
    bodies.push(body)
    return body._approval
      ? new Response(JSON.stringify({ status: true, data: { approval_request: { number: 'R-0001' } } }), { status: 202 })
      : new Response(JSON.stringify({ status: false, message: 'This needs approval', data: held }), { status: 409 })
  }))
})
afterEach(() => {
  document.body.innerHTML = ''
  vi.unstubAllGlobals()
})

it('a form that knows nothing of approvals asks for its save, and closes once it is sent', async () => {
  const w = mount(defineComponent(() => () => [h(Form), h(ModalHost)]), { attachTo: document.body, global: { plugins: [i18n] } })
  await flushPromises()
  expect(button('Save changes')).toBeUndefined()
  button('Request to save')!.click()
  await vi.waitFor(() => expect(document.body.textContent).toContain('This needs approval'))
  expect(document.body.textContent).toContain('What changes')
  expect(document.body.textContent).toContain('1 Dec 2026')
  button('Send for approval')!.click()
  await vi.waitFor(() => expect(outcome.value).toBeInstanceOf(NotSavedYet))
  expect(bodies).toEqual([{ due_date: null }, { due_date: null, _approval: { note: '' } }])
  expect((outcome.value as NotSavedYet).sent).toBe(true)
  expect(open.value).toBe(false)
  w.unmount()
})

it('leaves the form open with what was typed when the question is closed', async () => {
  const w = mount(defineComponent(() => () => [h(Form), h(ModalHost)]), { attachTo: document.body, global: { plugins: [i18n] } })
  await flushPromises()
  button('Request to save')!.click()
  await vi.waitFor(() => expect(button('Send for approval')).toBeDefined())
  ;([...document.body.querySelectorAll('[data-testid="dialog-close"]')].at(-1) as HTMLButtonElement).click()
  await vi.waitFor(() => expect(outcome.value).toBeInstanceOf(NotSavedYet))
  expect((outcome.value as NotSavedYet).sent).toBe(false)
  expect(open.value).toBe(true)
  expect(bodies).toHaveLength(1)
  w.unmount()
})

it('gives the form its answer when the approval was switched off meanwhile and the save went through', async () => {
  const saved = { status: true, data: { uuid: 'u-1' } }
  vi.stubGlobal('fetch', vi.fn(async (_url: string, init?: RequestInit) => {
    const body = JSON.parse(String(init?.body ?? '{}'))
    bodies.push(body)
    return body._approval ? new Response(JSON.stringify(saved), { status: 200 }) : new Response(JSON.stringify({ status: false, message: 'This needs approval', data: held }), { status: 409 })
  }))
  const w = mount(defineComponent(() => () => [h(Form), h(ModalHost)]), { attachTo: document.body, global: { plugins: [i18n] } })
  await flushPromises()
  button('Request to save')!.click()
  await vi.waitFor(() => expect(button('Send for approval')).toBeDefined())
  button('Send for approval')!.click()
  await vi.waitFor(() => expect(outcome.value).toEqual(saved))
  expect(bodies).toHaveLength(2) // never sent again
  expect(document.body.textContent).not.toContain('Request sent')
  w.unmount()
})
