import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

/* A form opened with settings (openForm): its settings in the link both ways, the server's check before it opens
   (a refusal says why and opens the plain form), and the body a save sends so the server checks again. */
const calls: { path: string; query: unknown }[] = []
let answer: () => Promise<unknown> = async () => ({ data: { locked: {}, hidden: {} } })
vi.mock('@/app/lib/api', async (orig) => ({
  ...(await orig<typeof import('@/app/lib/api')>()),
  api: (path: string, o: { query?: unknown } = {}) => {
    calls.push({ path, query: o.query })
    return answer()
  },
}))
const toasts: string[] = []
vi.mock('@/components/app/toast', () => ({ toast: (title: string) => toasts.push(title) }))
const opened: { props: Record<string, unknown> }[] = []
vi.mock('@/app/composables/useModal', () => ({
  openModal: (_c: unknown, props: Record<string, unknown>) => {
    opened.push({ props })
    return { id: opened.length, close: () => {}, result: Promise.resolve(undefined) }
  },
  closeModal: () => {},
}))

const { ApiError } = await import('@/app/lib/api')
const { useAuthStore } = await import('@/app/stores/auth')
const { contextBody, openForm, openFormState, parseForm, registerForms, serializeForm, useFormDialogLink } = await import('@/app/forms')
const Form = defineComponent({ render: () => h('form') })

beforeEach(() => {
  setActivePinia(createPinia())
  calls.length = toasts.length = opened.length = 0
  openFormState.current = null
  registerForms([{ key: 'Locations', path: 'locations', forms: { create: { component: Form, title: 'locations.new.title' } } }])
})
afterEach(() => {
  answer = async () => ({ data: { locked: {}, hidden: {} } })
})

describe('a form opened with settings', () => {
  it('is in the link, and the link gives it back', () => {
    const q = serializeForm({ id: 'locations.create', context: { prefill: { code: 'ARU-02' }, lock: { parent_id: 'u-aru' }, hide: { location_type_id: 'u-br' }, disable: { code: 'Codes come from head office' }, title: 'New location under Arusha', after: 'open', draft: '', locked: {}, hidden: {} } })
    expect(q).toEqual({ form: 'locations.create', 'prefill[code]': 'ARU-02', 'lock[parent_id]': 'u-aru', 'hide[location_type_id]': 'u-br', 'disable[code]': 'Codes come from head office', ftitle: 'New location under Arusha', after: 'open' })
    expect(parseForm({ ...q, open: 'x', page: '2' })).toEqual({ id: 'locations.create', input: { prefill: { code: 'ARU-02' }, lock: { parent_id: 'u-aru' }, hide: { location_type_id: 'u-br' }, disable: { code: 'Codes come from head office' }, title: 'New location under Arusha', after: 'open' } })
    expect(parseForm({ open: 'locations/u/overview' })).toBeNull()
  })

  it('asks the server first and hands the form the fixed fields by name', async () => {
    answer = async () => ({ data: { locked: { parent_id: { value: 7, uuid: 'u-aru', label: 'Arusha Branch' } }, hidden: {} } })
    await openForm('locations.create', { lock: { parent_id: 'u-aru' }, title: 'New location under Arusha' })
    expect(calls).toEqual([{ path: '/locations/create/check', query: { lock: { parent_id: 'u-aru' }, hide: {} } }])
    const context = opened[0].props.context as { locked: Record<string, { label: string }>; title: string }
    expect(context.locked.parent_id.label).toBe('Arusha Branch')
    expect(context.title).toBe('New location under Arusha')
    expect(contextBody(context as never)).toEqual({ context: { lock: { parent_id: 'u-aru' }, hide: {} } })
    expect(serializeForm(openFormState.current)['lock[parent_id]']).toBe('u-aru')
  })

  it('opens the plain form and says why when the server refuses the settings', async () => {
    answer = async () => {
      throw new ApiError(403, "This form can't be opened for that Parent: it isn't one you can see.")
    }
    await openForm('locations.create', { lock: { parent_id: 'u-elsewhere' }, title: 'New location under Elsewhere' })
    await flushPromises()
    expect(toasts).toEqual(["That form's settings were refused"])
    const context = opened[0].props.context as { lock: object; title: string }
    expect(context.lock).toEqual({})
    expect(context.title).toBe('')
  })

  it('a form without fixed fields asks nothing and sends nothing extra', async () => {
    await openForm('locations.create', { prefill: { code: 'ARU-02' } })
    expect(calls).toEqual([])
    expect(contextBody(opened[0].props.context as never)).toEqual({})
  })
})

describe('a user who may not open the form', () => {
  const signIn = (permissions: string[], viewAs: unknown = null) => {
    const auth = useAuthStore()
    auth.permissions = permissions
    auth.profileLoaded = true
    auth.viewAs = viewAs as never
  }

  it('gets a reason and no form, and the server is not asked', async () => {
    signIn(['Locations.view'])
    await openForm('locations.create', { lock: { parent_id: 'u-aru' } })
    expect([opened.length, calls.length, toasts]).toEqual([0, 0, ["You can't open this form"]])

    signIn(['Locations.create'])
    await openForm('locations.create')
    expect(opened).toHaveLength(1)
  })

  it('opens none while viewing as someone, whatever that user may do', async () => {
    signIn(['Locations.create'], { user: { name: 'Rehema' } })
    await openForm('locations.create')
    expect([opened.length, toasts]).toEqual([0, ['Read-only while viewing as someone']])
  })

  it('following a link to the form stays on the page, and the link loses the form', async () => {
    signIn([])
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: Form }] })
    await router.push('/kilima/locations?page=2&form=locations.create&lock[parent_id]=u-aru')
    mount(defineComponent({ setup: () => (useFormDialogLink(), () => null) }), { global: { plugins: [router] } })
    await flushPromises()
    expect(opened).toHaveLength(0)
    expect(router.currentRoute.value.query).toEqual({ page: '2' })
  })
})
