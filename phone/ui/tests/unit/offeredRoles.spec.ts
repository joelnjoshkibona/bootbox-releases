import { flushPromises, mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import type { Component } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { i18n } from '@/app/i18n'
import InviteSheet from '@/modules/users/screens/InviteSheet.vue'
import MainRoleSheet from '@/modules/users/screens/MainRoleSheet.vue'
import type { UserRow } from '@/modules/users/pages/types'

const api = vi.hoisted(() => vi.fn())
vi.mock('@/app/lib/api', async (load) => ({ ...(await load<object>()), api }))
vi.mock('@/app/lib/selectRows', () => ({ selectRows: async () => [{ value: 'l1', label: 'Head Office' }] }))

/*
 * The main roles a user may be given come from the server on the phone too: a product's own, with their names, without the
 * ones the product leaves out; an invitation starts with the role the server says, and a user keeps a role left out.
 */
const role = (key: string, name: string, o = {}) => ({ key, name, description: `What a ${name} does`, owner_only: key === 'owner', offered: true, invite: false, ...o })
const ROLES = [role('owner', 'Owner'), role('admin', 'Admin'), role('editor', 'Editor', { offered: false }), role('viewer', 'Viewer'), role('coordinator', 'Coordinator', { invite: true })]
const stubs = { Sheet: { template: '<div><slot /><slot name="footer" /></div>' }, DraftBanner: true }
const show = (c: Component, props: object) => mount(c as never, { props: { open: false, ...props } as never, global: { plugins: [i18n, createPinia()], stubs } })
const open = async (w: ReturnType<typeof show>) => {
  await w.setProps({ open: true } as never)
  await flushPromises()
}

beforeEach(() => {
  api.mockReset()
  api.mockImplementation(async (path: string) => (path === '/roles/main' ? { data: ROLES } : { data: { delivery: 'email', user: {} } }))
})

describe('the main roles on the phone', () => {
  it('invites with the role the product starts with, and never offers one it leaves out', async () => {
    const w = show(InviteSheet, { isOwner: false })
    await open(w)
    expect(w.findAll('[role=tab]').map((x) => x.text())).toEqual(['Admin', 'Viewer', 'Coordinator'])
    await w.find('input').setValue('new@example.com')
    await w.findAll('button').at(-1)!.trigger('click')
    await flushPromises()
    expect(api).toHaveBeenCalledWith('/users/invite', expect.objectContaining({ body: expect.objectContaining({ main_role: 'coordinator' }) }))
  })

  it('a user who holds a role left out still sees it, and one who does not is not offered it', async () => {
    const user = (key: string, label: string) => ({ uuid: key, name: 'Rehema Mrema', main_role: { key, label } }) as unknown as UserRow
    const offered = async (u: UserRow) => {
      const w = show(MainRoleSheet, { isOwner: true, user: u })
      await open(w)
      return w.findAll('[role=radio]').map((x) => x.attributes('data-role'))
    }
    expect(await offered(user('editor', 'Editor'))).toEqual(['owner', 'admin', 'editor', 'viewer', 'coordinator'])
    expect(await offered(user('viewer', 'Viewer'))).toEqual(['owner', 'admin', 'viewer', 'coordinator'])
  })
})
