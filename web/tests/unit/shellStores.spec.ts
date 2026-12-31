import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { api, apiContext } from '@/app/lib/api'
import { useAuthStore, type ViewAsCurrent } from '@/app/stores/auth'
import { useMenusStore } from '@/app/stores/menus'
import { useNotificationsStore } from '@/app/stores/notifications'
import { toBanner, useViewAsStore } from '@/app/stores/viewAs'

vi.mock('@/app/lib/api', async (orig) => ({ ...(await orig<typeof import('@/app/lib/api')>()), api: vi.fn() }))
const mockApi = vi.mocked(api)

const user: ViewAsCurrent = { mode: 'user', name: 'Hamisi Swai', email: 'h@k.example', role: 'viewer', role_label: 'Viewer', custom_roles: ['Branch supervisor'], location: { uuid: 'loc1', name: 'Arusha Branch' }, started_at: '2026-10-10T09:00:00Z' }
const profile = (extra: object = {}) => ({ status: true, data: { uuid: 'u1', name: 'Amina Juma', email: 'a@k.example', permissions: ['Forms.list', 'Users.impersonate'], view_as: null, two_factor_confirmed_at: '2026-01-01T00:00:00Z', ...extra } })
const menusResponse = { data: [{ id: 'd', title: 'Dashboard', route: '', icon: 'LayoutDashboard', mode: null, permission: null, visible: true, children: [] }] }

beforeEach(() => {
  localStorage.clear()
  apiContext.token = 'tok'
  apiContext.organization = 'kilima'
  mockApi.mockReset()
  setActivePinia(createPinia())
})

describe('profile: view as, two-step, organization', () => {
  it('keeps the open View as session, the two-step state and the organization the permissions belong to', async () => {
    mockApi.mockResolvedValueOnce(profile({ view_as: user }))
    const auth = useAuthStore()
    await auth.loadProfile()
    expect(auth.viewAs).toEqual(user)
    expect(auth.twoFactorOn).toBe(true)
    expect(auth.can('Users.impersonate')).toBe(true)
    expect(auth.profileOrg).toBe('kilima')
    mockApi.mockResolvedValueOnce(profile({ two_factor_confirmed_at: null }))
    await auth.loadProfile()
    expect(auth.viewAs).toBeNull()
    expect(auth.twoFactorOn).toBe(false)
  })

  it('clearing the session forgets it all', async () => {
    mockApi.mockResolvedValueOnce(profile({ view_as: user }))
    const auth = useAuthStore()
    await auth.loadProfile()
    auth.clear()
    expect(auth.viewAs).toBeNull()
    expect(auth.profileOrg).toBeNull()
    expect(auth.permissions).toEqual([])
  })
})

describe('menus store', () => {
  it('loads GET /menus/mine for the organization and decides access from the effective permissions', async () => {
    mockApi.mockResolvedValueOnce(profile())
    const auth = useAuthStore()
    await auth.loadProfile()
    mockApi.mockResolvedValueOnce({
      data: [
        ...menusResponse.data,
        { id: 'f', title: 'Forms', route: 'forms', icon: 'ClipboardList', mode: null, permission: 'Forms.list', visible: true, children: [] },
        { id: 'r', title: 'Roles', route: 'roles', icon: 'Shield', mode: null, permission: 'Roles.list', visible: false, children: [] },
      ],
    })
    const menus = useMenusStore()
    await menus.load()
    expect(mockApi).toHaveBeenLastCalledWith('/menus/mine')
    expect(menus.loadedFor).toBe('kilima')
    expect(menus.nodes.map((n) => n.route)).toEqual(['/', '/forms', '/roles'])
    expect(menus.access('forms').kind).toBe('ok')
    expect(menus.access('roles').kind).toBe('denied')
    expect(menus.access('x').kind).toBe('unknown')
    menus.clear()
    expect(menus.loaded).toBe(false)
  })
})

describe('notifications store: the bell', () => {
  const row = (uuid: string, read: boolean) => ({ uuid, title: uuid, body: null, url: `approvals/${uuid}`, read_at: read ? '2026-10-10T09:00:00Z' : null, created_at: '2026-10-10T09:00:00Z' })

  it('loads the six newest with the unread count, marks one read at once and tells the server', async () => {
    mockApi.mockResolvedValueOnce({ unread: 12, data: [row('n1', false), row('n2', true)] })
    const n = useNotificationsStore()
    await n.load()
    expect(mockApi).toHaveBeenCalledWith('/my-notifications?limit=6', { signal: undefined })
    expect(n.unread).toBe(12)
    expect(n.items).toHaveLength(2)
    mockApi.mockResolvedValueOnce({ data: row('n1', true) })
    const done = n.markRead('n1')
    expect(n.unread).toBe(11) // before the network answers
    expect(n.items[0].read_at).not.toBeNull()
    await done
    expect(mockApi).toHaveBeenLastCalledWith('/notifications/n1/mark-read', { method: 'PUT', quiet: true })
    await n.markRead('n1') // already read: the count never goes down twice
    expect(n.unread).toBe(11)
  })

  it('survives a failing read, and reloads soon after a write once loaded', async () => {
    vi.useFakeTimers()
    try {
      mockApi.mockResolvedValueOnce({ unread: 1, data: [row('n1', false)] })
      const n = useNotificationsStore()
      await n.load()
      mockApi.mockRejectedValueOnce(new Error('offline'))
      await n.markRead('n1')
      expect(n.unread).toBe(0)
      mockApi.mockResolvedValue({ unread: 3, data: [] })
      n.refreshSoon()
      n.refreshSoon()
      await vi.advanceTimersByTimeAsync(1600)
      expect(mockApi.mock.calls.filter((c) => c[0] === '/my-notifications?limit=6')).toHaveLength(2)
      expect(n.unread).toBe(3)
    } finally {
      vi.useRealTimers()
    }
  })
})

describe('view as store', () => {
  /** The server: start/exit change what the profile says; the menus and the bell answer. */
  const serve = () => {
    let viewing = false
    mockApi.mockImplementation(async (path: string) => {
      if (path === '/view-as/start') {
        viewing = true
        return { data: user }
      }
      if (path === '/view-as/exit') {
        viewing = false
        return { data: {} }
      }
      if (path === '/profile') return profile({ view_as: viewing ? user : null })
      if (path === '/menus/mine') return menusResponse
      if (path === '/alerts/bell') return { unread: 0, items: [] }
      return {}
    })
  }

  it('start posts the user, remembers where the admin was and reloads the profile and menus', async () => {
    serve()
    const store = useViewAsStore()
    const current = await store.start({ mode: 'user', user_uuid: 'usr_hamisi' }, '/kilima/templates')
    expect(current.name).toBe('Hamisi Swai')
    expect(mockApi.mock.calls[0]).toEqual(['/view-as/start', { method: 'POST', body: { mode: 'user', user_uuid: 'usr_hamisi' } }])
    expect(mockApi.mock.calls.map((c) => c[0])).toEqual(expect.arrayContaining(['/profile', '/menus/mine']))
    expect(store.back).toBe('/kilima/templates')
    expect(useAuthStore().viewAs).toEqual(user)
  })

  it('exit posts, reloads and returns the page the admin came from, once', async () => {
    serve()
    const store = useViewAsStore()
    await store.start({ mode: 'role', main_role: 'viewer', role_uuid: 'r1', location_uuid: 'l1' }, '/kilima')
    mockApi.mockClear()
    const back = await store.exit()
    expect(mockApi.mock.calls[0]).toEqual(['/view-as/exit', { method: 'POST' }])
    expect(back).toBe('/kilima')
    expect(useAuthStore().viewAs).toBeNull()
    expect(await store.exit()).toBeNull()
    expect(store.busy).toBe(false)
  })

  it('a failed start leaves nothing half open', async () => {
    const store = useViewAsStore()
    mockApi.mockRejectedValueOnce(new Error('422'))
    await expect(store.start({ mode: 'user', user_uuid: 'x' }, '/kilima')).rejects.toThrow('422')
    expect(store.busy).toBe(false)
    expect(store.back).toBeNull()
  })

  it('maps the profile object to the banner', () => {
    expect(toBanner(null)).toBeNull()
    expect(toBanner(user)).toEqual({ kind: 'user', name: 'Hamisi Swai', email: 'h@k.example', role: 'viewer', roleName: 'Viewer', rolesHere: 'Branch supervisor', location: 'Arusha Branch' })
    expect(toBanner({ ...user, mode: 'role', email: null, custom_roles: [], location: null })).toMatchObject({ kind: 'role', email: undefined, rolesHere: undefined, location: undefined })
  })
})
