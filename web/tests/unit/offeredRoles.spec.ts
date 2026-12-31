import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { i18n } from '@/app/i18n'
import { offeredRoles, type MainRoleOption } from '@/modules/users/pages/client'

const api = vi.hoisted(() => vi.fn())
vi.mock('@/app/lib/api', async (load) => ({ ...(await load<object>()), api }))

/* A product may leave the platform's Editor out of the role pickers and choose the role an invitation starts with. */
const role = (key: string, name: string, o = {}) => ({ key, name, description: '', owner_only: key === 'owner', previewable: key !== 'owner', offered: true, invite: false, ...o })

beforeEach(() => {
  setActivePinia(createPinia())
  api.mockReset()
  api.mockImplementation(async (path: string) => (path === '/roles/main' ? { data: [role('owner', 'Owner'), role('admin', 'Admin'), role('editor', 'Editor', { offered: false }), role('viewer', 'Viewer'), role('coordinator', 'Coordinator', { invite: true })] } : { data: [] }))
})

describe('the main roles offered', () => {
  it('Invite starts with the role the product chose and does not offer the one it leaves out', async () => {
    const { default: InviteUserDialog } = await import('@/modules/users/pages/InviteUserDialog.vue')
    const Select = { name: 'Select', props: ['modelValue', 'options'], template: '<div />' }
    const w = mount(InviteUserDialog, { props: { page: true }, global: { plugins: [i18n], stubs: { FormHost: { template: '<div><slot /></div>' }, Select, ApiSelect: true, DraftBanner: true, DraftStatus: true } } })
    await flushPromises()
    const pick = w.findComponent(Select)
    expect(pick.props('modelValue')).toBe('coordinator')
    expect((pick.props('options') as { value: string }[]).map((o) => o.value)).toEqual(['owner', 'admin', 'viewer', 'coordinator'])
  })

  it('a user who holds a role left out still sees it as theirs', () => {
    const all = [{ key: 'admin', label: 'Admin' }, { key: 'editor', label: 'Editor', offered: false }] as MainRoleOption[]
    expect(offeredRoles(all, 'editor').map((r) => r.key)).toEqual(['admin', 'editor'])
    expect(offeredRoles(all, 'admin').map((r) => r.key)).toEqual(['admin'])
  })
})
