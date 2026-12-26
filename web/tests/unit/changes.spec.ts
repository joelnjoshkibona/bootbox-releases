/* eslint-disable vue/one-component-per-file -- the forms and the screen of one journey */
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, reactive } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { i18n } from '@/app/i18n'
import { useFormDraft } from '@/app/composables/useDraft'
import { closeAll, openModal } from '@/app/composables/useModal'
import { linkTo } from '@/app/dialogs'
import { registerChangeModules } from '@/app/dialogs/changes'
import { parseForm, registerForms } from '@/app/forms'
import { api, apiContext } from '@/app/lib/api'
import { registerRecordModules } from '@/app/recordModules'
import { parseOpen } from '@/components/app/record-dialog'
import { FormHost } from '@/components/app/forms'
import { ModalHost } from '@/components/app/modal-host'

/*
 * A change announced while a form is open never overwrites what the user typed: Omari edits Arusha Branch, Amina's
 * change to it lands from a dialog on top, and his form keeps his values and says the record changed. And the links a
 * notification or a button carries are the dialogs' own (?form=, ?open=).
 */
const draftClient = { find: async () => null, forContext: async () => [], save: async () => ({ uuid: 'd', updated_at: '' }), discard: async () => undefined } as never
const N = reactive({ name: 'Arusha Branch' })
const EditForm = defineComponent({
  props: { open: Boolean },
  emits: ['update:open'],
  setup(props, { emit }) {
    const draft = useFormDraft({ module: 'Locations', uuid: () => '0b6f1c2e-6c1a-4f6e-9d0a-2f3e4a5b6c7d', getPayload: () => ({ ...N }), applyPayload: () => undefined, client: draftClient })
    return () => h(FormHost, { open: props.open, draft, title: 'Edit location', 'onUpdate:open': (v: boolean) => emit('update:open', v) }, { default: () => h('input', { 'data-testid': 'name', value: N.name, onInput: (e: Event) => (N.name = (e.target as HTMLInputElement).value) }) })
  },
})
const OnTop = defineComponent({ props: { open: Boolean }, setup: () => () => h('div', { 'data-testid': 'on-top' }) })

beforeEach(() => {
  setActivePinia(createPinia())
  registerChangeModules([{ key: 'Locations', path: 'locations' }])
  vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({ status: true, data: { uuid: '0b6f1c2e-6c1a-4f6e-9d0a-2f3e4a5b6c7d' } }), { status: 200 })))
})
afterEach(() => {
  closeAll()
  vi.unstubAllGlobals()
})

describe('an open form when its record changes', () => {
  it('keeps what was typed and says the record changed', async () => {
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { render: () => null } }] })
    const w = mount(ModalHost, { attachTo: document.body, global: { plugins: [i18n, router] } })
    openModal(EditForm)
    await flushPromises()
    const input = document.body.querySelector<HTMLInputElement>('[data-testid="name"]')!
    input.value = 'Arusha Central'
    input.dispatchEvent(new Event('input'))
    expect(document.body.querySelector('[data-testid="form-changed-elsewhere"]')).toBeNull()

    openModal(OnTop) // a record dialog on top saves the same location
    await api('/locations/0b6f1c2e-6c1a-4f6e-9d0a-2f3e4a5b6c7d/edit', { method: 'PUT', body: { phone: '+255 27 250 0000' } })
    await flushPromises()
    expect(document.body.querySelector('[data-testid="form-changed-elsewhere"]')?.textContent).toContain('Your changes are kept')
    expect(N.name).toBe('Arusha Central')
    expect(document.body.querySelector<HTMLInputElement>('[data-testid="name"]')!.value).toBe('Arusha Central')
    w.unmount()
  })
})

describe('links to a form and to a record', () => {
  it('are the links the open dialogs keep, so a notification opens the same form and record', () => {
    apiContext.organization = 'kilima-retail'
    const Page = defineComponent({ render: () => null })
    registerForms([{ key: 'Locations', path: 'locations', forms: { create: { component: Page, title: 'locations.new.title' } } }])
    registerRecordModules([{ key: 'Locations', path: 'locations', page: Page, tabs: [{ key: 'overview', label: 'o' }, { key: 'users', label: 'u' }] }])

    const form = linkTo({ form: 'locations.create', lock: { parent_id: '0b6f1c2e-6c1a-4f6e-9d0a-2f3e4a5b6c7d' }, title: 'New location under Arusha Branch' })
    expect(form).toBe('/kilima-retail/locations?form=locations.create&lock[parent_id]=0b6f1c2e-6c1a-4f6e-9d0a-2f3e4a5b6c7d&ftitle=New%20location%20under%20Arusha%20Branch')
    expect(parseForm(Object.fromEntries(new URLSearchParams(form.split('?')[1])))).toEqual({ id: 'locations.create', input: { lock: { parent_id: '0b6f1c2e-6c1a-4f6e-9d0a-2f3e4a5b6c7d' }, title: 'New location under Arusha Branch' } })

    const record = linkTo({ record: 'Locations', id: '0b6f1c2e-6c1a-4f6e-9d0a-2f3e4a5b6c7d', tab: 'users' })
    expect(record).toBe('/kilima-retail/locations?open=locations/0b6f1c2e-6c1a-4f6e-9d0a-2f3e4a5b6c7d/users')
    expect(parseOpen(new URLSearchParams(record.split('?')[1]).get('open')!)).toEqual([{ module: 'Locations', id: '0b6f1c2e-6c1a-4f6e-9d0a-2f3e4a5b6c7d', tab: 'users' }])
    expect(linkTo({ record: 'locations', id: '0b6f1c2e-6c1a-4f6e-9d0a-2f3e4a5b6c7d' })).toBe('/kilima-retail/locations?open=locations/0b6f1c2e-6c1a-4f6e-9d0a-2f3e4a5b6c7d/overview')
  })
})
