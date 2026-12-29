import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter, RouterView } from 'vue-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, ref } from 'vue'
import { i18n } from '@/app/i18n'

/* A form that opens as a page: the same openForm goes to its own address with its settings, a link opens it whole, leaving
   keeps the draft (or stays when it can't), a save goes back to where the user came from, and from a picker it is a dialog. */
vi.mock('@/app/lib/api', async (orig) => ({ ...(await orig<typeof import('@/app/lib/api')>()), api: async (_p: string, o: { query?: { lock?: Record<string, string> } } = {}) => ({ data: { locked: Object.fromEntries(Object.keys(o.query?.lock ?? {}).map((k) => [k, { value: 7, uuid: o.query!.lock![k], label: 'Safari Lodge' }])), hidden: {} } }) }))
const toasts: string[] = []
vi.mock('@/components/app/toast', () => ({ toast: (title: string) => toasts.push(title) }))
const dialogs: unknown[] = []
vi.mock('@/app/composables/useModal', () => ({ openModal: (_c: unknown, props: unknown) => (dialogs.push(props), { id: dialogs.length, close: () => {}, result: Promise.resolve(undefined) }), closeModal: () => {} }))

const { useAuthStore } = await import('@/app/stores/auth')
const { formPageRoutes, openForm, openFormState, registerForms, useFormDialogLink } = await import('@/app/forms')
const { linkTo } = await import('@/app/dialogs/linkTo')
const { FormHost } = await import('@/components/app/forms')
const { connection, installConnection } = await import('@/app/lib/connection')
const { apiHooks } = await import('@/app/lib/api')
const FormPage = (await import('@/app/pages/FormPage.vue')).default

const state = ref<'idle' | 'dirty' | 'saved' | 'error'>('idle')
let saves = 0
let canSave = true
const draft = { module: 'Invoices', isEdit: false, state, key: ref(null), armed: ref(false), flush: async () => { if (state.value !== 'dirty') return; saves++; state.value = canSave ? 'saved' : 'error' } }
let context: Record<string, never> | null = null
let mounts = 0
const InvoiceForm = defineComponent({
  props: ['open', 'page', 'context'],
  emits: ['update:open'],
  setup(p, { emit }) {
    mounts++
    context = p.context
    return () => h(FormHost, { open: p.open, page: p.page, context: p.context, draft: draft as never, title: p.context.title || 'New invoice', 'onUpdate:open': (v: boolean) => emit('update:open', v) }, { default: () => 'fields', footer: () => h('button', { id: 'save', onClick: () => ((state.value = 'idle'), emit('update:open', false)) }, 'Create') })
  },
})
const Layout = defineComponent({ setup: () => (useFormDialogLink(), () => h(RouterView)) })
const Stub = (name: string) => defineComponent({ render: () => h('p', name) })

async function app(at: string) {
  registerForms([{ key: 'Invoices', path: 'invoices', forms: { create: { component: InvoiceForm, title: 'New invoice', opens: 'page', width: 'xl' }, edit: { component: InvoiceForm, title: 'Edit invoice', opens: 'page' } } }])
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:org', component: Layout, children: [{ path: 'invoices', component: Stub('list') }, { path: 'invoices/:uuid', component: Stub('details') }, { path: 'home', component: Stub('home') }, ...formPageRoutes(FormPage)] }] })
  await router.push(at)
  const w = mount(RouterView, { global: { plugins: [router, i18n] } })
  await flushPromises()
  return { router, w, at: () => decodeURIComponent(router.currentRoute.value.fullPath.replaceAll('+', ' ')) }
}

beforeEach(() => {
  setActivePinia(createPinia())
  Object.assign(useAuthStore(), { profileLoaded: false })
  toasts.length = dialogs.length = saves = mounts = 0
  canSave = true
  state.value = 'idle'
  openFormState.current = null
})

describe('a form that opens as a page', () => {
  it('goes to its own address with its settings, shows no dialog, and Cancel goes back to where it was opened', async () => {
    const { router, w, at } = await app('/kilima/home')
    await openForm('invoices.create', { lock: { customer_id: 'u-lodge' }, title: 'New invoice for Safari Lodge' })
    await flushPromises()
    expect(at()).toBe('/kilima/invoices/create?lock[customer_id]=u-lodge&ftitle=New invoice for Safari Lodge&back=/kilima/home')
    expect(dialogs).toHaveLength(0)
    expect(w.text()).toContain('New invoice for Safari Lodge')
    expect(context!.locked).toEqual({ customer_id: { value: 7, uuid: 'u-lodge', label: 'Safari Lodge' } })
    state.value = 'dirty'
    await w.find('[data-testid=dialog-close]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.path).toBe('/kilima/home')
    expect(saves).toBe(1)
    expect(toasts).toEqual(['Kept as a draft'])
  })

  it('a pasted link opens it whole, by its own address or the ?form= one, and an edit has its record', async () => {
    const own = await app('/kilima/invoices/create?lock[customer_id]=u-lodge&ftitle=For the lodge')
    expect(own.w.text()).toContain('For the lodge')
    await own.w.find('#save').trigger('click')
    await flushPromises()
    expect(own.at()).toBe('/kilima/invoices') // no history to go back to: the module's list
    const old = await app('/kilima/invoices?form=invoices.create&lock[customer_id]=u-lodge')
    await flushPromises()
    expect(old.at()).toBe('/kilima/invoices/create?lock[customer_id]=u-lodge')
    const edit = await app('/kilima/invoices/u-1/edit')
    expect(context!.prefill).toEqual({ id: 'u-1' })
    expect(edit.w.text()).toContain('fields')
    expect(linkTo({ org: 'kilima', form: 'invoices.edit', prefill: { id: 'u-1' } })).toBe('/kilima/invoices/u-1/edit')
    expect(decodeURIComponent(linkTo({ org: 'kilima', form: 'invoices.create', lock: { customer_id: 'u-lodge' } }))).toBe('/kilima/invoices/create?lock[customer_id]=u-lodge')
  })

  it('stays when the draft cannot be kept, and Close without saving leaves', async () => {
    const { router, w } = await app('/kilima/invoices')
    await openForm('invoices.create')
    await flushPromises()
    state.value = 'dirty'
    canSave = false
    await router.push('/kilima/home') // the menu, a link
    await flushPromises()
    expect(router.currentRoute.value.path).toBe('/kilima/invoices/create')
    await w.find('[data-testid=draft-failed] button:last-child').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.path).toBe('/kilima/invoices')
  })

  it('a new record being typed stays when a save finds no connection; an edit whose record never came shows No connection', async () => {
    const reach = async (at: string) => {
      const { router } = await app('/kilima/home')
      installConnection(router)
      await router.push(at)
      await flushPromises()
      apiHooks.onNetwork!(false) // its request got no answer
      const failed = connection.pageFailed
      apiHooks.onNetwork!(true)
      return failed
    }
    expect(await reach('/kilima/invoices/create')).toBe(false)
    expect(await reach('/kilima/invoices/u-1/edit')).toBe(true)
  })

  it('from a picker it is still a dialog, and a form over the page leaves the page as it is', async () => {
    const { at } = await app('/kilima/invoices/create?lock[customer_id]=u-lodge')
    await openForm('invoices.create', { after: 'pick' })
    await flushPromises()
    expect(dialogs).toHaveLength(1)
    expect(at()).toBe('/kilima/invoices/create?lock[customer_id]=u-lodge')
    expect(mounts).toBe(1)
  })
})
