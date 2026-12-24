import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { i18n } from '@/app/i18n'
import { emptyContext, type FormContext } from '@/app/forms'

/* The forms drawn through FormHost read their settings: New role starts from a prefilled name and sends the context
   with its body. */
const createdRoles: Record<string, unknown>[] = []
vi.mock('@/modules/roles/pages/roles', async (orig) => ({
  ...(await orig<typeof import('@/modules/roles/pages/roles')>()),
  loadAllRoles: async () => [],
  createRole: async (body: Record<string, unknown>) => (createdRoles.push(body), { uuid: 'r-1', name: body.name, perms_count: 1 }),
}))
vi.mock('vue-router', () => ({ useRoute: () => ({ params: { org: 'kilima' }, query: {} }), useRouter: () => ({ replace: vi.fn(), back: vi.fn(), push: vi.fn() }) }))
vi.mock('@/components/app/drafts', () => ({
  useFormDraft: () => ({ arm: () => {}, flush: async () => {}, discardOnSuccess: async () => {}, state: { value: 'idle' }, key: { value: null }, armed: { value: false } }),
  keepDraftOnClose: () => ({ failed: false, beforeClose: async () => true }),
  DraftBanner: { render: () => null },
  DraftStatus: { render: () => null },
}))
vi.mock('@/components/app/toast', () => ({ toast: () => {} }))

const NewRoleDialog = (await import('@/modules/roles/pages/NewRoleDialog.vue')).default

const global = { plugins: [i18n], stubs: { CopyField: { name: 'CopyField', props: ['value'], template: '<code>{{ value }}</code>' }, DatePicker: { render: () => null } } }

beforeEach(() => {
  setActivePinia(createPinia())
  createdRoles.length = 0
  i18n.global.locale.value = 'en'
})

describe('Forms drawn through FormHost', () => {
  it('New role starts from a prefill, takes the context title and sends the context', async () => {
    const onCreated = vi.fn()
    const context: FormContext = { ...emptyContext(), prefill: { name: 'Auditor' }, lock: { description: 'x' }, locked: { description: { value: 'Reads the books', label: 'Reads the books' } }, title: 'New auditor role' }
    const w = mount(NewRoleDialog, { props: { page: true, context, onCreated }, global })
    await flushPromises()
    expect(w.text()).toContain('New auditor role')
    expect((w.find('#nr-name').element as HTMLInputElement).value).toBe('Auditor')
    await w.findAll('[data-dialog-actions] button').at(-1)!.trigger('click')
    await flushPromises()
    expect(createdRoles[0]).toMatchObject({ name: 'Auditor', description: 'Reads the books', context: { lock: { description: 'x' }, hide: {} } })
    expect(onCreated).toHaveBeenCalled()
  })
})
