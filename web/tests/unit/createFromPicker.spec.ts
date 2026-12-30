/* eslint-disable vue/one-component-per-file -- the forms and the screen of one journey */
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, nextTick, reactive } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { i18n } from '@/app/i18n'
import type { FormContext } from '@/app/forms'

/*
 * Create from a picker. Amina, the owner of Kilima Retail, is adding a warehouse: she types its name, opens its Parent
 * picker, types "Southern Highlands" and creates that zone on top. The warehouse form underneath keeps what she typed,
 * only the field that asked picks the new zone, the list behind shows it without a Refresh, and a create that waits for
 * approval says so and leaves the field as it was.
 */
const toasts: { title: string; body: string }[] = []
vi.mock('@/components/app/toast', () => ({ toast: (title: string, body: unknown) => toasts.push({ title, body: typeof body === 'string' ? body : '' }) }))

const { ApiSelect } = await import('@/components/app/api-select')
const { FormHost, useFormContext } = await import('@/components/app/forms')
const { ModalHost } = await import('@/components/app/modal-host')
const { useFormDraft } = await import('@/app/composables/useDraft')
const { api } = await import('@/app/lib/api')
const { openForm, openFormState, registerForms } = await import('@/app/forms')
const { registerChangeModules } = await import('@/app/dialogs/changes')
const { useListQuery } = await import('@/app/composables/useListQuery')
const { useAuthStore } = await import('@/app/stores/auth')
const { startAskToSave } = await import('@/components/app/approvals/askToSave')
const { closeAll } = await import('@/app/composables/useModal')
const { Button } = await import('@/components/ui/button')

const ZONES = [
  { id: 1, uuid: 'u-org', name: 'Kilima Retail' },
  { id: 2, uuid: 'u-nz', name: 'Northern Zone' },
]
let made: { id: number; uuid: string; name: string }[] = []
let waits = false
let listCalls = 0
const sent: Record<string, unknown>[] = []
const draftClient = { find: async () => null, forContext: async () => [], save: async () => ({ uuid: 'd', updated_at: '' }), discard: async () => undefined } as never

/** The location form, as a module writes one: a name and two location pickers; it tells its save through onCreated. */
const forms: { N: { name: string; parent: number | null; near: number | null } }[] = []
const LocationForm = defineComponent({
  props: { open: Boolean, context: { type: Object as () => FormContext, default: undefined }, onCreated: { type: Function, default: undefined } },
  emits: ['update:open'],
  setup(props, { emit }) {
    const fc = useFormContext(() => props.context)
    const N = reactive({ name: String(fc.start('name', '')), parent: null as number | null, near: null as number | null })
    forms.push({ N })
    const draft = useFormDraft({ module: 'Locations', getPayload: () => ({ ...N }), applyPayload: () => undefined, client: draftClient })
    async function save() {
      try {
        const res = await api<{ data: { uuid: string } }>('/locations/create', { method: 'POST', body: { name: N.name, parent_id: N.parent, ...fc.body() } })
        emit('update:open', false)
        ;(props.onCreated as ((uuid: string) => void) | undefined)?.(res.data.uuid)
      } catch {
        // waits for approval: the gate has said so
      }
    }
    return () =>
      h(FormHost, { open: props.open, context: props.context, draft, title: 'New location', 'onUpdate:open': (v: boolean) => emit('update:open', v) }, {
        default: () => [
          h('input', { 'data-testid': 'name', value: N.name, onInput: (e: Event) => (N.name = (e.target as HTMLInputElement).value) }),
          h(ApiSelect, { module: 'locations', label: 'Parent', modelValue: N.parent, 'onUpdate:modelValue': (v: unknown) => (N.parent = v as number), 'data-testid': 'parent' }),
          h(ApiSelect, { module: 'locations', label: 'Near', modelValue: N.near, 'onUpdate:modelValue': (v: unknown) => (N.near = v as number) }),
        ],
        footer: () => h(Button, { 'data-testid': 'save', onClick: save }, () => 'Create location'),
      })
  },
})

/** The Locations list behind the forms. */
const LocationsList = defineComponent({
  setup() {
    const list = useListQuery('/locations/list', { noun: 'locations', sorts: [], local: true, fetcher: async () => ((listCalls += 1), { data: [...ZONES, ...made] }) })
    return () => h('ul', { 'data-testid': 'list' }, list.rows.value.map((r) => h('li', (r as { name: string }).name)))
  },
})

const json = (status: number, body: unknown) => new Response(JSON.stringify(body), { status })
function answer(url: string, init?: RequestInit) {
  const path = url.replace(/^\/api/, '').split('?')[0]
  const body = JSON.parse(String(init?.body ?? '{}'))
  if (path === '/select/locations') {
    const ids = new URLSearchParams(url.split('?')[1]).getAll('ids[]')
    const all = [...ZONES, ...made].map((r) => ({ id: r.id, uuid: r.uuid, label: r.name }))
    return json(200, { data: { data: all, selected: all.filter((r) => ids.includes(String(r.id)) || ids.includes(r.uuid)), meta: { has_more: false } } })
  }
  if (path === '/locations/create') {
    sent.push(body)
    if (waits && !body._approval) return json(409, { status: false, message: 'This needs approval', data: { approval: true, action: 'Locations.create', subject_type: 'Locations', subject_id: null, label: body.name, open: null, creates: true, changes: [{ label: 'Name', was: null, now: body.name }], preview: { typeName: 'Create a location', steps: [{ name: 'Owner', users: ['Omari'] }] } } })
    if (body._approval) return json(202, { status: true, data: { approval_request: { number: 'RQ-2026-0007' } } })
    const r = { id: 40 + made.length, uuid: `u-new-${made.length}`, name: body.name }
    made.push(r)
    return json(201, { status: true, data: r })
  }
  return json(200, { status: true, data: [] })
}

const body = () => document.body
const all = (sel: string) => [...body().querySelectorAll<HTMLElement>(sel)]
const button = (name: string) => all('button').find((b) => b.textContent?.trim() === name)
const dialogs = () => all('[data-testid="app-dialog"]')

let screen: ReturnType<typeof mount> | null = null
async function mountScreen() {
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { render: () => null } }] })
  await router.push('/kilima-retail/locations')
  screen = mount(defineComponent(() => () => [h(LocationsList), h(ModalHost)]), { attachTo: body(), global: { plugins: [i18n, router] } })
  await flushPromises()
  return screen
}

/** Opens a picker of the form on top (its nth), types, and returns the create row (or undefined). */
async function typeInPicker(text: string, nth = 0) {
  const top = dialogs().at(-1)!
  top.querySelectorAll<HTMLElement>('[role="combobox"]')[nth].click()
  await vi.waitFor(() => expect(body().querySelector('[data-testid="api-select-dialog"] input')).toBeTruthy())
  const input = body().querySelector<HTMLInputElement>('[data-testid="api-select-dialog"] input')!
  input.value = text
  input.dispatchEvent(new Event('input'))
  await new Promise((r) => setTimeout(r, 350))
  await flushPromises()
  return body().querySelector<HTMLElement>('[data-testid="picker-create"]') ?? undefined
}

/** The warehouse form, with its name typed. */
async function startWarehouse() {
  void openForm('locations.create')
  await vi.waitFor(() => expect(dialogs()).toHaveLength(1))
  const name = dialogs()[0].querySelector<HTMLInputElement>('[data-testid="name"]')!
  name.value = 'Iringa warehouse'
  name.dispatchEvent(new Event('input'))
  await nextTick()
}

beforeEach(() => {
  setActivePinia(createPinia())
  const auth = useAuthStore()
  auth.permissions = ['Locations.create', 'Locations.list']
  auth.profileLoaded = true
  vi.spyOn(auth, 'waits').mockImplementation((a: string) => waits && a === 'Locations.create')
  registerForms([{ key: 'Locations', path: 'locations', forms: { create: { component: LocationForm, title: 'locations.new.title' } } }])
  registerChangeModules([{ key: 'Locations', path: 'locations' }])
  startAskToSave()
  made = []
  waits = false
  listCalls = 0
  sent.length = toasts.length = forms.length = 0
  openFormState.current = null
  vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => answer(url, init)))
})
afterEach(async () => {
  closeAll()
  await new Promise((r) => setTimeout(r, 250)) // the closed dialogs leave the host
  screen?.unmount()
  screen = null
  vi.unstubAllGlobals()
})

describe('creating the record a picker lacks', () => {
  it('picks the new zone in the field that asked only, keeps the warehouse as typed, and the list behind shows it', async () => {
    await mountScreen()
    await startWarehouse()
    const before = listCalls
    const first = openFormState.current
    const row = await typeInPicker('Southern Highlands')
    expect(row?.textContent?.trim()).toBe('Create "Southern Highlands"')
    row!.click()
    await vi.waitFor(() => expect(dialogs()).toHaveLength(2))
    const top = dialogs()[1]
    expect(top.querySelector<HTMLInputElement>('[data-testid="name"]')!.value).toBe('Southern Highlands')
    expect(top.querySelector('[data-testid="dialog-full-page"]')).toBeNull() // out of the link: no Open full page
    expect(openFormState.current).toBe(first) // the link still holds the warehouse form, not the one on top

    // one level deep: the form on top offers no create row in its own pickers
    expect(await typeInPicker('Mbeya')).toBeUndefined()
    body().querySelector<HTMLInputElement>('[data-testid="api-select-dialog"] input')!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await flushPromises()

    top.querySelector<HTMLElement>('[data-testid="save"]')!.click()
    await vi.waitFor(() => expect(forms[0].N.parent).toBe(40))
    expect(forms[0].N.near).toBeNull() // the other location picker on the screen stays as it was
    expect(forms[0].N.name).toBe('Iringa warehouse') // the form underneath is not refreshed or reset
    await vi.waitFor(() => expect(dialogs()).toHaveLength(1))
    await vi.waitFor(() => expect(listCalls).toBeGreaterThan(before))
    expect(screen!.get('[data-testid="list"]').text()).toContain('Southern Highlands')
  })

  it('leaves the warehouse and its field as they were when the form on top is closed without saving', async () => {
    await mountScreen()
    await startWarehouse()
    ;(await typeInPicker(''))!.click()
    await vi.waitFor(() => expect(dialogs()).toHaveLength(2))
    ;[...dialogs()[1].querySelectorAll<HTMLElement>('[data-testid="dialog-close"]')].at(-1)!.click()
    await vi.waitFor(() => expect(dialogs()).toHaveLength(1))
    expect(forms[0].N).toEqual({ name: 'Iringa warehouse', parent: null, near: null })
    expect(sent).toEqual([])
  })

  it('says a create that waits for approval was sent, closes only the form on top and leaves the field empty', async () => {
    waits = true
    await mountScreen()
    await startWarehouse()
    ;(await typeInPicker('Southern Highlands'))!.click()
    await vi.waitFor(() => expect(dialogs()).toHaveLength(2))
    await vi.waitFor(() => expect(button('Request to create')).toBeDefined())
    dialogs()[1].querySelector<HTMLElement>('[data-testid="save"]')!.click()
    await vi.waitFor(() => expect(button('Send for approval')).toBeDefined())
    button('Send for approval')!.click()
    await vi.waitFor(() => expect(toasts.map((x) => x.title)).toContain('Request sent'))
    expect(toasts.find((x) => x.title === 'Request sent')!.body).toContain('Southern Highlands can be picked once it is approved; the field stays as it was.')
    await vi.waitFor(() => expect(dialogs()).toHaveLength(1)) // the warehouse form stays open
    expect(forms[0].N).toEqual({ name: 'Iringa warehouse', parent: null, near: null })
    expect(made).toEqual([])
  })
})

describe('who is offered the create row', () => {
  it('the owner sees + New location with nothing typed; no row without the permission, nor while viewing as someone', async () => {
    await mountScreen()
    await startWarehouse()
    expect((await typeInPicker(''))?.textContent?.trim()).toBe(i18n.global.t('locations.new.title'))
    closeAll()
    await flushPromises()

    const auth = useAuthStore()
    auth.permissions = ['Locations.list']
    const Bare = mount(defineComponent(() => () => h(ApiSelect, { module: 'locations', label: 'Parent', modelValue: null })), { attachTo: body(), global: { plugins: [i18n] } })
    Bare.get('[role="combobox"]').trigger('click')
    await flushPromises()
    expect(body().querySelector('[data-testid="picker-create"]')).toBeNull()
    Bare.unmount()
    await flushPromises()

    auth.permissions = ['Locations.create', 'Locations.list']
    auth.viewAs = { user: { name: 'Rehema Mrema' } } as never
    const Viewing = mount(defineComponent(() => () => h(ApiSelect, { module: 'locations', label: 'Parent', modelValue: null })), { attachTo: body(), global: { plugins: [i18n] } })
    Viewing.get('[role="combobox"]').trigger('click')
    await flushPromises()
    expect(body().querySelector('[data-testid="picker-create"]')).toBeNull()
    Viewing.unmount()
  })
})
