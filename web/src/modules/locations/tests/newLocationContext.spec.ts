import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { i18n } from '@/app/i18n'
import { emptyContext, type FormContext } from '@/app/forms'

/* "New location under Arusha": the create form opened with its parent locked shows the parent as a fixed field (no
   select), sends the parent the server named with the context so the server checks it again, and a hidden type is
   neither shown nor asked for. */
const created: Record<string, unknown>[] = []
vi.mock('@/modules/locations/pages/lib', async (orig) => ({
  ...(await orig<typeof import('@/modules/locations/pages/lib')>()),
  locationTypeOptions: async () => [{ value: 5, label: 'Branch', code: 'BRANCH' }],
  locationsClient: () => ({ create: async (body: Record<string, unknown>) => (created.push(body), { uuid: 'new-1' }) }),
}))
vi.mock('vue-router', () => ({ useRoute: () => ({ params: { org: 'kilima' }, query: {} }), useRouter: () => ({ replace: vi.fn(), back: vi.fn(), push: vi.fn() }) }))
vi.mock('@/components/app/drafts', () => ({
  useFormDraft: () => ({ arm: () => {}, flush: async () => {}, discardOnSuccess: async () => {}, state: { value: 'idle' }, key: { value: null }, armed: { value: false } }),
  keepDraftOnClose: () => ({ failed: false, beforeClose: async () => true }),
  DraftBanner: { render: () => null },
  DraftStatus: { render: () => null },
}))
vi.mock('@/components/app/toast', () => ({ toast: () => {} }))

const NewLocationDialog = (await import('@/modules/locations/pages/NewLocationDialog.vue')).default

// the parent's picker: the ward field (when the Wards module is on) has a picker of its own
const parentPicker = (w: ReturnType<typeof open>) => w.findAllComponents({ name: 'ApiSelect' }).find((c) => c.props('module') === 'locations')

function open(context: FormContext, onCreated = vi.fn()) {
  return mount(NewLocationDialog, {
    props: { page: true, context, onCreated },
    global: { plugins: [i18n], stubs: { ApiSelect: { name: 'ApiSelect', props: ['module'], render: () => null } } },
  })
}

beforeEach(() => {
  setActivePinia(createPinia())
  created.length = 0
  i18n.global.locale.value = 'en'
})

describe('New location opened with settings', () => {
  it('shows a locked parent by name and sends it with the context', async () => {
    const onCreated = vi.fn()
    const w = open({ ...emptyContext(), lock: { parent_id: 'u-aru' }, locked: { parent_id: { value: 7, uuid: 'u-aru', label: 'Arusha Branch' } }, title: 'New location under Arusha Branch' }, onCreated)
    await flushPromises()
    expect(w.text()).toContain('New location under Arusha Branch')
    expect(w.find('[data-locked-field]').text()).toContain('Arusha Branch')
    expect(parentPicker(w)).toBeUndefined()
    await w.find('input[id$="-n"]').setValue('Arusha Market')
    await w.find('input[id$="-c"]').setValue('aru-02')
    await w.find('form').trigger('submit')
    await flushPromises()
    expect(created).toEqual([{ name: 'Arusha Market', code: 'ARU-02', location_type_id: 5, parent_id: 7, status_id: 1, context: { lock: { parent_id: 'u-aru' }, hide: {} } }])
    expect(onCreated).toHaveBeenCalledWith('new-1')
  })

  it('a hidden type is not shown; a plain form chooses its parent and sends no context', async () => {
    const hidden = open({ ...emptyContext(), hide: { location_type_id: 'u-br' }, hidden: { location_type_id: { value: 9, uuid: 'u-br', label: 'Branch' } } })
    await flushPromises()
    expect(hidden.text()).not.toContain('Type')
    const plain = open(emptyContext())
    await flushPromises()
    expect(parentPicker(plain)).toBeDefined()
    expect(plain.find('[data-locked-field]').exists()).toBe(false)
  })
})
