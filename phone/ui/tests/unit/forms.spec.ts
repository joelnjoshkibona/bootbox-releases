import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, nextTick } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { i18n } from '@/app/i18n'

/* A module's form opened with settings (src/app/forms.ts): checked where the data is, drawn by its sheet, saved with its context. */
const api = vi.fn()
const view = vi.fn()
const toasts: string[] = []
let mode = 'connected'
vi.mock('@/app/lib/api', async (orig) => ({ ...(await orig<typeof import('@/app/lib/api')>()), api: (...a: unknown[]) => api(...a) }))
vi.mock('@/components/app/toast', () => ({ toast: (title: string) => toasts.push(title) }))
vi.mock('@/app/data', async (orig) => {
  const real = await orig<typeof import('@/app/data')>()
  return {
    ...real,
    get DATA_MODE() {
      return mode
    },
    data: { ...real.data, view: (...a: unknown[]) => view(...a) },
  }
})

const Sheet = defineComponent({ props: { open: Boolean, row: Object, context: Object }, emits: ['saved', 'close'], setup: (p) => () => h('div', { 'data-sheet': '' }, String(p.context?.title ?? '')) })
const forms = await import('@/app/forms')
forms.registerForms([{ key: 'Tasks', forms: { create: { component: async () => Sheet, title: 'tasks.new', fixable: { location_id: 'Locations', code: null } } } }])

beforeEach(() => {
  api.mockReset()
  view.mockReset()
  toasts.splice(0)
  mode = 'connected'
  forms.closeForm()
})
afterEach(() => forms.closeForm())

describe('a form opened with settings', () => {
  it('connected: the module’s create/check names the fixed fields', async () => {
    api.mockResolvedValue({ data: { locked: { location_id: { value: 7, uuid: 'loc-1', label: 'Arusha' } }, hidden: {} } })
    const ctx = await forms.resolveContext('tasks.create', { lock: { location_id: 'loc-1' }, prefill: { name: 'Count' }, title: 'New task in Arusha', after: 'open' })
    expect(api).toHaveBeenCalledWith('/tasks/create/check', { query: { lock: { location_id: 'loc-1' }, hide: {} } })
    expect([ctx.locked.location_id.label, ctx.prefill.name, ctx.title, ctx.after]).toEqual(['Arusha', 'Count', 'New task in Arusha', 'open'])
    expect(forms.savedContext(ctx)).toEqual({ lock: { location_id: 'loc-1' }, hide: {} })
  })

  it('connected: a refused lock is a toast and the plain form', async () => {
    api.mockRejectedValue(new Error('no'))
    const ctx = await forms.resolveContext('tasks.create', { lock: { location_id: 'gone' }, title: 'x' })
    expect([ctx.locked, ctx.title, forms.savedContext(ctx)]).toEqual([{}, '', undefined])
    expect(toasts).toHaveLength(1)
  })

  it('on the phone and in sync: a lock must be a record in the phone’s copy', async () => {
    mode = 'sync'
    view.mockResolvedValue({ id: 7, uuid: 'loc-1', name: 'Arusha' })
    const ctx = await forms.resolveContext('tasks.create', { lock: { location_id: 'loc-1' }, hide: { code: 'T-1' } })
    expect(view).toHaveBeenCalledWith('Locations', 'loc-1')
    expect(ctx.locked.location_id).toEqual({ value: 7, uuid: 'loc-1', label: 'Arusha' })
    expect(ctx.hidden.code).toEqual({ value: 'T-1', label: 'T-1' })
    expect(api).not.toHaveBeenCalled()

    view.mockRejectedValue(new Error('Not found on this phone.'))
    const plain = await forms.resolveContext('tasks.create', { lock: { location_id: 'gone' } })
    expect(plain.locked).toEqual({})
    expect(toasts).toEqual(['Location is not on this phone'])

    const unknown = await forms.resolveContext('tasks.create', { lock: { assignee_id: 'u-1' } })
    expect(unknown.locked).toEqual({})
  })

  it('the link carries the form and its settings both ways', () => {
    const input = { prefill: { name: 'Count' }, lock: { location_id: 'loc-1' }, disable: { name: 'Given by head office' }, title: 'New', after: 'stay' as const }
    const q = forms.serializeForm('tasks.create', input)
    expect(q).toEqual({ form: 'tasks.create', 'prefill[name]': 'Count', 'lock[location_id]': 'loc-1', 'disable[name]': 'Given by head office', ftitle: 'New', after: 'stay' })
    expect(forms.parseForm(q)).toEqual({ id: 'tasks.create', input })
    expect(forms.parseForm({})).toBeNull()
  })

  it('applyContext fills the sheet: prefill, then the fixed values', () => {
    const name = { value: '' }
    const location_id = { value: null as unknown }
    forms.applyContext({ ...forms.emptyContext(), prefill: { name: 'Count', location_id: 3 }, locked: { location_id: { value: 7, label: 'Arusha' } } }, { name, location_id })
    expect([name.value, location_id.value]).toEqual(['Count', 7])
  })
})

describe('FormField draws a field as its settings say', () => {
  const FormField = async () => (await import('@/components/ui/FormField.vue')).default
  const draw = async (context: ReturnType<typeof forms.emptyContext>) =>
    mount(await FormField(), { props: { name: 'location_id', label: 'Location', context }, slots: { default: '<input data-control>' }, global: { plugins: [i18n] } })

  it('locked: its value and a lock, no control', async () => {
    const w = await draw({ ...forms.emptyContext(), locked: { location_id: { value: 7, label: 'Arusha' } } })
    expect(w.find('[data-locked-field]').text()).toContain('Arusha')
    expect(w.find('[data-control]').exists()).toBe(false)
  })
  it('hidden: nothing', async () => {
    const w = await draw({ ...forms.emptyContext(), hidden: { location_id: { value: 7, label: 'Arusha' } } })
    expect(w.html()).not.toContain('Location')
  })
})

describe('the shell draws the open form', () => {
  async function host(path = '/kilima/tasks') {
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:org/:rest(.*)*', component: { render: () => null } }] })
    await router.push(path)
    const FormHost = (await import('@/app/layout/FormHost.vue')).default
    const w = mount(FormHost, { global: { plugins: [router, i18n] } })
    await flushPromises()
    return { w, router }
  }

  it('a link with form= opens it and drops form= from the link', async () => {
    const { w, router } = await host('/kilima/tasks?form=tasks.create&ftitle=From%20a%20link')
    await flushPromises()
    expect(w.find('[data-sheet]').text()).toBe('From a link')
    expect(router.currentRoute.value.fullPath).toBe('/kilima/tasks')
  })

  it('after: open goes to the new record; back closes; stay draws it again', async () => {
    const { w, router } = await host()
    let done = forms.openForm('tasks.create', { after: 'open' })
    await flushPromises()
    w.findComponent(Sheet).vm.$emit('saved', { uuid: 't-9' })
    w.findComponent(Sheet).vm.$emit('close')
    expect(await done).toEqual({ uuid: 't-9' })
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/kilima/tasks/t-9')

    void forms.openForm('tasks.create', { after: 'stay' })
    await flushPromises()
    w.findComponent(Sheet).vm.$emit('saved', { uuid: 't-10' })
    w.findComponent(Sheet).vm.$emit('close')
    await nextTick()
    await flushPromises()
    expect(forms.openFormState.current).not.toBeNull()
    expect(w.find('[data-sheet]').exists()).toBe(true)

    done = forms.openForm('tasks.create')
    await flushPromises()
    w.findComponent(Sheet).vm.$emit('close')
    expect(await done).toBeNull()
  })
})
