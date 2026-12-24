import { afterEach, describe, expect, it, vi } from 'vitest'
import { defineComponent } from 'vue'
import { defineBackend, setBackend } from '@/app/backend'
import { kitLogsClient, logsClient, logsTabs } from '@/app/lib/logs'
import { kitQueueClient, queueClient } from '@/app/lib/queue'
import { collectLogsTabs } from '@/app/modules'
import { apiSelectFetcher } from '@/app/composables/useSelectLabels'
import { api } from '@/app/lib/api'
import { checkDelete } from '@/components/app/delete-dialog/deleteCheck'
import { kitLocationsClient, locationsClient } from '@/modules/locations/pages/lib'
import { kitRolesClient, rolesClient } from '@/modules/roles/pages/roles'
import { kitUsersClient, usersClient } from '@/modules/users/pages/client'

vi.mock('@/app/lib/api', async (orig) => ({ ...(await orig<typeof import('@/app/lib/api')>()), api: vi.fn() }))

/* core screens on another backend: module clients, replaced modules, extra Logs tabs, Home parts by capability. */

afterEach(() => setBackend(null))

describe('module clients', () => {
  it('are the kit API by default', () => {
    expect(logsClient().error).toBe(kitLogsClient.error)
    expect(queueClient().runs).toBe(kitQueueClient.runs)
    expect(logsTabs()).toEqual(['errors', 'requests', 'activity', 'live', 'archives'])
  })

  it('take the parts a backend supplies and keep the rest', () => {
    const error = vi.fn()
    const retry = vi.fn()
    setBackend(defineBackend({ modules: { Logs: { error, streamPath: null, archivePath: null }, Queue: { retry } } }))
    expect(logsClient().error).toBe(error)
    expect(logsClient().timeline).toBe(kitLogsClient.timeline)
    expect(queueClient().retry).toBe(retry)
    expect(queueClient().stats).toBe(kitQueueClient.stats)
    expect(logsTabs()).toEqual(['errors', 'requests', 'activity'])
  })
})

describe('product modules', () => {
  it('collects extra Logs tabs and refuses one that clashes', () => {
    const Tab = defineComponent({ render: () => null })
    const tabs = collectLogsTabs([{ key: 'X', logsTabs: [{ key: 'logins', label: 'x.logins', component: Tab, permission: 'Logs.list' }] }])
    expect(tabs).toEqual([{ key: 'logins', label: 'x.logins', component: Tab, permission: 'Logs.list' }])
    expect(() => collectLogsTabs([{ key: 'X', logsTabs: [{ key: 'errors', label: 'x', component: Tab }] }])).toThrow(/twice/)
  })
})

describe('users screens on another backend', () => {
  it('Locations, Users and Roles take the parts a backend supplies', () => {
    const view = vi.fn()
    const mainRoles = vi.fn()
    const catalog = vi.fn()
    expect(locationsClient().view).toBe(kitLocationsClient.view)
    setBackend(defineBackend({ modules: { Locations: { view }, Users: { mainRoles }, Roles: { catalog } } }))
    expect(locationsClient().view).toBe(view)
    expect(locationsClient().users).toBe(kitLocationsClient.users)
    expect(usersClient().mainRoles).toBe(mainRoles)
    expect(usersClient().list).toBe(kitUsersClient.list)
    expect(rolesClient().catalog).toBe(catalog)
    expect(rolesClient().view).toBe(kitRolesClient.view)
  })

  it('without GET /roles/main the main roles are the platform four; only an owner gives owner', async () => {
    vi.mocked(api).mockRejectedValueOnce(new Error('offline'))
    const roles = await kitUsersClient.mainRoles()
    expect(roles.map((r) => r.key)).toEqual(['owner', 'admin', 'editor', 'viewer'])
    expect(roles.find((r) => r.key === 'owner')?.ownerOnly).toBe(true)
  })

  it('GET /roles/main adds a product main role, named and described as its module declares it', async () => {
    const row = (key: string, name: string, extra = {}) => ({ key, name, description: '', product: false, owner_only: key === 'owner', previewable: key !== 'owner', ...extra })
    vi.mocked(api).mockResolvedValueOnce({
      data: [row('owner', 'Owner'), row('admin', 'Admin'), row('editor', 'Editor'), row('viewer', 'Viewer'), row('field_officer', 'Field officer', { description: 'Reviews and closes tasks.', product: true })],
    })
    const roles = await kitUsersClient.mainRoles()
    expect(roles.map((r) => r.key)).toEqual(['owner', 'admin', 'editor', 'viewer', 'field_officer'])
    expect(roles[4]).toMatchObject({ label: 'Field officer', description: 'Reviews and closes tasks.', ownerOnly: false, previewable: true })
    expect(vi.mocked(api)).toHaveBeenCalledWith('/roles/main')
  })

  it('pickers ask the backend when it answers them', async () => {
    const select = vi.fn(async () => ({ data: [{ value: 1, label: 'Head office' }], selected: [], meta: { has_more: false } }))
    setBackend(defineBackend({ select }))
    expect((await apiSelectFetcher('Locations', { search: 'he' })).data[0].label).toBe('Head office')
    expect(select).toHaveBeenCalledWith('Locations', { search: 'he' }, undefined)
  })

  it('delete checks go to the backend own address for a module', async () => {
    const mockApi = vi.mocked(api)
    mockApi.mockResolvedValueOnce({ data: { relationships: [], can_delete: true } })
    setBackend(defineBackend({ modulePaths: { roles: 'permission-groups' } }))
    await checkDelete('roles', '12')
    expect(mockApi).toHaveBeenCalledWith('/permission-groups/12/delete/check', { signal: undefined })
  })
})
