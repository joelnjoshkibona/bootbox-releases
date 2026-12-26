import { createPinia, setActivePinia } from 'pinia'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, ref } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'

/*
 * Create from a picker on the phone: a delivery's Supplier picker makes the supplier that isn't there yet, in a sheet over
 * the delivery's, and picks it; what is open underneath refreshes by itself; a form being edited is never overwritten.
 */
type Rec = { id?: number; uuid: string; name: string }
const s = vi.hoisted(() => ({ suppliers: [] as Rec[], lists: 0, waits: false, next: 1 }))

vi.mock('@/app/lib/api', async (orig) => {
  const real = await orig<typeof import('@/app/lib/api')>()
  return {
    ...real,
    api: async (path: string, o: { method?: string; body?: { name?: string } } = {}) => {
      if (path === '/suppliers/list') {
        s.lists++
        return { data: [...s.suppliers], meta: { current_page: 1, last_page: 1, per_page: 20, total: s.suppliers.length } }
      }
      if (path === '/suppliers/create' && o.method === 'POST') {
        if (s.waits) {
          const { askToSave } = await import('@/app/lib/saveOrAsk')
          const held = { approval: true as const, action: 'Suppliers.create', subject_type: 'Suppliers', subject_id: null, label: String(o.body?.name), open: null, creates: true, changes: [], preview: { typeName: 'New supplier', steps: [{ name: 'Owner', users: ['Amina'] }] } }
          return askToSave(held, async () => ({ data: { approval_request: { number: 'R-7' } } }))
        }
        const made = { id: 100 + s.next, uuid: `sup-${s.next++}`, name: String(o.body?.name) }
        s.suppliers.push(made)
        return { data: made }
      }
      if (path.endsWith('/list')) return { data: [], meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 } }
      throw new Error(`unexpected ${path}`)
    },
  }
})
vi.mock('@/app/data/local', () => ({ BASE: '/local', local: async () => null }))
const toasts = vi.hoisted(() => [] as string[])
vi.mock('@/components/app/toast', () => ({ toast: (title: string, body = '') => toasts.push(`${title} ${body}`.trim()) }))

const { i18n } = await import('@/app/i18n')
const { data } = await import('@/app/data')
const forms = await import('@/app/forms')
const { registerChangeModules, announceSynced } = await import('@/app/dialogs/changes')
const { modalStack, closeModal } = await import('@/app/composables/useModal')
const { usePagedList } = await import('@/app/lib/usePagedList')
const { useAuthStore } = await import('@/app/stores/auth')
const { useDraft } = await import('@/app/draft/useDraft')
const { NotSavedYet } = await import('@/app/lib/held')
const Sheet = (await import('@/components/ui/Sheet.vue')).default
const RecordPick = (await import('@/components/ui/RecordPick.vue')).default
const FormHost = (await import('@/app/layout/FormHost.vue')).default
const DraftBanner = (await import('@/components/app/phone-app/DraftBanner.vue')).default

/** The supplier module's own form, as a module writes it: its name filled from the settings, saved through the data layer. */
const SupplierSheet = defineComponent({
  props: { open: Boolean, row: Object, context: Object },
  emits: ['saved', 'close'],
  setup(p, { emit }) {
    const name = ref('')
    forms.applyContext(p.context as never, { name })
    async function save() {
      try {
        const saved = await data.save('Suppliers', { name: name.value }, undefined, undefined, forms.savedContext(p.context as never))
        emit('saved', saved)
        emit('close')
      } catch (e) {
        if (!(e instanceof NotSavedYet)) throw e
      }
    }
    return () =>
      h(Sheet, { open: p.open, title: 'New supplier', onClose: () => emit('close') }, () => [
        h('input', { 'data-testid': 'sup-name', value: name.value, onInput: (e: Event) => (name.value = (e.target as HTMLInputElement).value) }),
        h('button', { 'data-testid': 'sup-save', onClick: save }, 'Save'),
      ])
  },
})
forms.registerForms([{ key: 'Suppliers', forms: { create: { component: async () => SupplierSheet, title: 'phone.add.title' } } }, { key: 'Users', forms: { create: { component: async () => SupplierSheet, title: 'x' } } }])
registerChangeModules([{ key: 'Suppliers' }, { key: 'Users' }])

/** A delivery being made: its note typed, a supplier and a second supplier from pickers; the suppliers' list underneath. */
const Delivery = defineComponent({
  setup() {
    const note = ref('')
    const from = ref<string | number | null>(null)
    const other = ref<string | number | null>(null)
    const L = usePagedList<Rec>('Suppliers', { sort: 'name', fetcher: (m, q, sig) => data.list<Rec>(m, q as never, sig) })
    void L.load()
    return () => [
      h('ul', { 'data-testid': 'list', 'data-loading': String(L.loading.value) }, L.rows.value.map((r) => h('li', r.name))),
      h(Sheet, { open: true, title: 'Receive stock', onClose: () => undefined }, () => [
        h('input', { 'data-testid': 'note', value: note.value, onInput: (e: Event) => (note.value = (e.target as HTMLInputElement).value) }),
        h(RecordPick, { modelValue: from.value, 'onUpdate:modelValue': (v: string | number | null) => (from.value = v), module: 'Suppliers', label: 'From', testid: 'from' }),
        h(RecordPick, { modelValue: other.value, 'onUpdate:modelValue': (v: string | number | null) => (other.value = v), module: 'Suppliers', label: 'Also from', testid: 'other' }),
        h('output', { 'data-testid': 'values' }, JSON.stringify({ note: note.value, from: from.value, other: other.value })),
      ]),
      h(FormHost),
    ]
  },
})

const $ = (sel: string) => document.querySelector<HTMLElement>(sel)
const values = () => JSON.parse($('[data-testid="values"]')!.textContent!)
const type = async (sel: string, text: string) => {
  const el = $(sel) as HTMLInputElement
  el.value = text
  el.dispatchEvent(new Event('input'))
  await flushPromises()
}
const tap = async (sel: string) => {
  $(sel)!.click()
  await flushPromises()
  await new Promise((r) => setTimeout(r, 0))
  await flushPromises()
}

async function open() {
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:org/:rest(.*)*', component: { render: () => null } }] })
  await router.push('/kilima-retail/deliveries')
  const w = mount(Delivery, { attachTo: document.body, global: { plugins: [router, i18n] } })
  await flushPromises()
  return w
}

/** Opens the From picker, types a name and taps its create row. */
async function createFromPicker(text: string) {
  await tap('[data-testid="from"]')
  await type('[data-testid="record-sheet"] input[type="search"]', text)
  await new Promise((r) => setTimeout(r, 300))
  await flushPromises()
  expect($('[data-testid="picker-create"]')!.textContent).toContain(`Create "${text}"`)
  await tap('[data-testid="picker-create"]')
}

beforeEach(() => {
  setActivePinia(createPinia())
  useAuthStore().permissions = ['Suppliers.create', 'Users.create']
  Object.assign(s, { suppliers: [{ id: 1, uuid: 'sup-0', name: 'Kariakoo wholesaler' }], lists: 0, waits: false })
  toasts.splice(0)
  if (!document.getElementById('phone-layers')) document.body.insertAdjacentHTML('beforeend', '<div id="phone-layers"></div>')
})
afterEach(() => {
  forms.closePickForm()
  document.getElementById('phone-layers')!.innerHTML = ''
})

describe('create from a picker', () => {
  it('saved: the new supplier is picked in the field that asked only, the delivery keeps what was typed, the list shows it', async () => {
    const w = await open()
    await type('[data-testid="note"]', 'Twelve crates, one broken')
    await createFromPicker('Mbeya traders')
    const listed = s.lists
    expect(($('[data-testid="sup-name"]') as HTMLInputElement).value).toBe('Mbeya traders')
    expect($('[data-testid="record-sheet"]')).toBeNull() // the picker's sheet closed first

    await tap('[data-testid="sup-save"]')
    expect($('[data-testid="sup-name"]')).toBeNull()
    expect(values()).toEqual({ note: 'Twelve crates, one broken', from: 101, other: null })
    expect($('[data-testid="from"]')!.textContent).toContain('Mbeya traders')
    // the list underneath read again by itself, once, without its loading state
    expect([s.lists - listed, $('[data-testid="list"]')!.textContent, $('[data-testid="list"]')!.dataset.loading]).toEqual([1, 'Kariakoo wholesalerMbeya traders', 'false'])
    w.unmount()
  })

  it('closed without saving (Back): the delivery is as it was', async () => {
    const w = await open()
    await type('[data-testid="note"]', 'Six sacks')
    await createFromPicker('Iringa farms')
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' })) // the phone's Back closes the top layer only
    await flushPromises()
    expect($('[data-testid="sup-name"]')).toBeNull()
    expect($('[data-testid="note"]')).not.toBeNull()
    expect(values()).toEqual({ note: 'Six sacks', from: null, other: null })
    w.unmount()
  })

  it('waits for approval: the request is sent, the toast says the field stays, and it stays empty', async () => {
    s.waits = true
    const w = await open()
    await type('[data-testid="note"]', 'Four boxes')
    await createFromPicker('Moshi millers')
    await tap('[data-testid="sup-save"]')
    await vi.waitFor(() => expect(modalStack.length).toBeGreaterThan(0))
    const gate = modalStack.at(-1)!
    expect(gate.props.sentLine).toBe('Moshi millers can be picked once it is approved; the field stays as it was.')
    await (gate.props.send as (i: { note: string }) => Promise<unknown>)({ note: '' })
    closeModal(gate.id)
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    await flushPromises()
    expect($('[data-testid="sup-name"]')).toBeNull()
    expect(values()).toEqual({ note: 'Four boxes', from: null, other: null })
    expect(s.suppliers.map((x) => x.name)).toEqual(['Kariakoo wholesaler'])
    w.unmount()
  })

  it('is offered only to whoever may create, never while viewing as someone, never for users, never one level deeper', async () => {
    const auth = useAuthStore()
    const row = async (props: Record<string, unknown>, provide = false) => {
      const w = mount(RecordPick, { props: { modelValue: null, label: 'Pick', module: 'Suppliers', ...props }, attachTo: document.body, global: { plugins: [i18n], provide: provide ? { [forms.PICK_FORM as symbol]: true } : {} } })
      await w.find('button').trigger('click')
      await flushPromises()
      const shown = !!$('[data-testid="picker-create"]')
      w.unmount()
      document.getElementById('phone-layers')!.innerHTML = ''
      return shown
    }
    expect(await row({})).toBe(true)
    expect(await row({ create: false })).toBe(false)
    expect(await row({ module: 'Users' })).toBe(false)
    expect(await row({}, true)).toBe(false)
    expect(await row({ filters: { status: { operator: 'eq', value: 'active' } } })).toBe(false)
    expect(await row({ filters: { status: { operator: 'eq', value: 'active' } }, createLock: { status: 'active' } })).toBe(true)
    auth.permissions = ['Suppliers.list']
    expect(await row({})).toBe(false)
    auth.permissions = ['Suppliers.create']
    auth.viewAs = { name: 'Omari' } as never
    expect(await row({})).toBe(false)
  })
})

describe('a form being edited', () => {
  it('is never overwritten when the sync brings a change to its record: the user’s values stay and it says so', async () => {
    const Edit = defineComponent({
      setup() {
        const name = ref('Kariakoo wholesaler')
        const draft = useDraft({ key: () => 'suppliers.sup-0', open: () => true, get: () => ({ name: name.value }), apply: (p) => (name.value = p.name) })
        return () => h('div', [h(DraftBanner, { draft }), h('input', { 'data-testid': 'edit-name', value: name.value, onInput: (e: Event) => (name.value = (e.target as HTMLInputElement).value) })])
      },
    })
    const w = mount(Edit, { attachTo: document.body, global: { plugins: [i18n] } })
    await flushPromises()
    await w.find('[data-testid="edit-name"]').setValue('Kariakoo wholesale ltd')
    announceSynced([{ module: 'Suppliers', id: 'sup-9', change: 'updated' }]) // another record: nothing said
    await flushPromises()
    expect(w.find('[data-testid="form-changed-elsewhere"]').exists()).toBe(false)
    announceSynced([{ module: 'Suppliers', id: 'sup-0', change: 'updated' }])
    await flushPromises()
    expect(w.find('[data-testid="form-changed-elsewhere"]').text()).toContain('Your changes are kept')
    expect((w.find('[data-testid="edit-name"]').element as HTMLInputElement).value).toBe('Kariakoo wholesale ltd')
    w.unmount()
  })
})

describe('linkTo', () => {
  it('gives the web’s links, with the product’s host or scheme in front', async () => {
    const { linkBase, linkPath } = await import('@/app/dialogs/linkTo')
    expect(linkPath({ form: 'suppliers.create', org: 'kilima-retail', lock: { location_id: 'loc-1' }, title: 'New supplier', after: 'open' })).toBe('/kilima-retail/suppliers?form=suppliers.create&lock[location_id]=loc-1&ftitle=New%20supplier&after=open')
    expect(linkPath({ record: 'Suppliers', id: 'sup-0', tab: 'deliveries', org: 'kilima-retail' })).toBe('/kilima-retail/suppliers?open=suppliers/sup-0/deliveries')
    expect([linkBase('shop.example.com', 'bootbox'), linkBase(undefined, 'bootbox'), linkBase(undefined, undefined)]).toEqual(['https://shop.example.com', 'bootbox:/', ''])
  })
})
