import { readdirSync, readFileSync, statSync } from 'node:fs'
import path from 'node:path'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError, apiContext, apiHooks } from '@/app/lib/api'
import { backend, defineBackend, has, kitBackend, setBackend } from '../../src/app/backend'
import { connected, mediaFiles } from '../../src/app/data'

/** the phone reaches its backend only through the adapter; a second backend changes what the shell shows. */
const SRC = path.resolve(__dirname, '../../src')

const answer = (data: unknown, status = 200) => new Response(JSON.stringify(data), { status, headers: { 'Content-Type': 'application/json' } })
let calls: { path: string; method: string; body: unknown }[] = []
let reply: (p: string) => Response = () => answer({ status: true, data: null })

beforeEach(() => {
  setActivePinia(createPinia())
  calls = []
  vi.stubGlobal('fetch', vi.fn(async (url: string, init: RequestInit = {}) => {
    const p = new URL(url, 'http://phone').pathname.replace(/^\/api/, '')
    calls.push({ path: p, method: init.method ?? 'GET', body: typeof init.body === 'string' ? JSON.parse(init.body) : null })
    return reply(p)
  }))
})
afterEach(() => {
  setBackend(null)
  apiContext.token = null
  vi.unstubAllGlobals()
})

/** A second backend: an SMS code after the password, one organization, flags for permissions, errors inside a 200. */
const other = () =>
  defineBackend({
    async login(input) {
      return input.password === 'right' ? { next: 'sms_code', login_token: 'op-7', masked_phone: '•••• 120', code_length: 4 } : Promise.reject(new ApiError(422, 'Wrong username or password', { password: ['Wrong username or password'] }))
    },
    async confirm(_step, input) {
      if (input.code !== '4821') throw new ApiError(422, 'Wrong code', { code: ['Wrong code'] })
      return { token: 'tok-1', user: { uuid: '7', name: 'Operator', username: 'op', email: null, phone: null }, open_org: 'main' }
    },
    async profile() {
      return { user: { uuid: '7', name: 'Operator', username: 'op', email: null, phone: null }, permissions: ['Orders.list', 'Orders.create'], view_as: null }
    },
    async organizations() {
      return [{ uuid: 'main', name: 'Main store', slug: 'main', initial: 'M', accent: 'orange', role: 'editor' as const, last_used_at: null, opens_at_start: true }]
    },
    async list<T>(_endpoint: string, query: Record<string, unknown>) {
      // the backend answers { items, totalItems, currentPage, pageSize }; the adapter maps it to the list contract
      const raw = { items: [{ no: 'A1' }, { no: 'A2' }], totalItems: 42, currentPage: (query.params as { page?: number })?.page ?? 1, pageSize: 2 }
      return { data: raw.items as T[], meta: { current_page: raw.currentPage, last_page: Math.ceil(raw.totalItems / raw.pageSize), per_page: raw.pageSize, total: raw.totalItems, from: 1, to: 2 } }
    },
    check(status, json) {
      const j = json as { status?: boolean; message?: string; errors?: Record<string, string[]> }
      return status === 200 && j && j.status === false ? new ApiError(422, j.message ?? 'Refused', j.errors ?? {}) : null
    },
    capabilities: { organizations: false, serverMenus: false, notifications: false, approvals: false, push: false, sync: false, forgotPassword: false },
  })

describe('the default adapter is the kit API', () => {
  it('signs in, confirms and reads the profile on the kit paths', async () => {
    reply = (p) => answer(p === '/auth/login' ? { data: { next: 'email_otp', login_token: 'lt', masked_email: 'a•••@x.example' } } : p === '/profile' ? { data: { user: { uuid: 'u', name: 'A' }, permissions: ['Tasks.list'], view_as: null } } : { data: { token: 't', user: { uuid: 'u' }, open_org: 'kilima' } })
    expect(await kitBackend.login({ username: 'a', password: 'b', remember: true })).toMatchObject({ next: 'email_otp', login_token: 'lt' })
    await kitBackend.confirm({ login_token: 'lt', next: 'email_otp', remember: true }, { code: '123456', remember_device: false })
    expect((await kitBackend.profile()).permissions).toEqual(['Tasks.list'])
    expect(calls.map((c) => `${c.method} ${c.path}`)).toEqual(['POST /auth/login', 'POST /auth/otp/confirm', 'GET /profile'])
    expect(calls[1].body).toMatchObject({ login_token: 'lt', code: '123456' })
  })

  it('resets a forgotten password by code: the code to the email or phone, then the code with the new password', async () => {
    reply = (p) => answer(p === '/auth/forgot-password' ? { data: { code_length: 6, password_min_length: 10 } } : { data: { success: true } })
    expect(await kitBackend.sendResetCode!('a@x.example')).toEqual({ code_length: 6, password_min_length: 10 })
    await kitBackend.sendResetCode!('0700 011 707')
    await kitBackend.resetPassword!('a@x.example', '123456', 'N3w!Password')
    expect(calls.map((c) => `${c.method} ${c.path}`)).toEqual(['POST /auth/forgot-password', 'POST /auth/forgot-password', 'POST /auth/reset-password'])
    expect(calls[0].body).toEqual({ channel: 'email', recovery_identifier: 'a@x.example' })
    expect(calls[1].body).toMatchObject({ channel: 'phone' })
    expect(calls[2].body).toEqual({ recovery_identifier: 'a@x.example', code: '123456', password: 'N3w!Password', password_confirmation: 'N3w!Password' })
  })

  it('has every capability, and defineBackend keeps what a product leaves out', () => {
    expect(Object.values(kitBackend.capabilities).every(Boolean)).toBe(true)
    const b = defineBackend({ capabilities: { notifications: false } })
    expect(b.capabilities.notifications).toBe(false)
    expect(b.capabilities.organizations).toBe(true)
    expect(b.menus).toBe(kitBackend.menus)
  })
})

describe('a second backend', () => {
  it('takes an SMS code step of its own length', async () => {
    setBackend(other())
    const { useAuthStore } = await import('../../src/app/stores/auth')
    const auth = useAuthStore()
    const out = await auth.login('op', 'right', true)
    expect(out.kind).toBe('step')
    expect(auth.pending).toMatchObject({ next: 'sms_code', masked_phone: '•••• 120', code_length: 4 })
    await expect(auth.confirm({ code: '0000', remember_device: false })).rejects.toMatchObject({ status: 422, errors: { code: ['Wrong code'] } })
    expect(await auth.confirm({ code: '4821', remember_device: false })).toBe('main')
    expect(auth.signedIn).toBe(true)
    expect(calls).toEqual([]) // the kit's API was never asked
  })

  it('reads one organization and the permissions it maps', async () => {
    setBackend(other())
    const { useOrgStore } = await import('../../src/app/stores/org')
    const { useAuthStore } = await import('../../src/app/stores/auth')
    expect((await useOrgStore().fetchMine()).map((o) => o.slug)).toEqual(['main'])
    await useAuthStore().loadProfile()
    expect(useAuthStore().can('Orders.create')).toBe(true)
    expect(useAuthStore().can('Users.list')).toBe(false)
  })

  it('maps its own pagination to the list contract', async () => {
    setBackend(other())
    const page = await backend().list<{ no: string }>('/orders', { params: { page: 3 } }, new AbortController().signal)
    expect(page.data.map((r) => r.no)).toEqual(['A1', 'A2'])
    expect(page.meta).toMatchObject({ current_page: 3, last_page: 21, total: 42 })
  })

  it('turns a refusal inside a 200 into an ApiError with field errors', async () => {
    setBackend(other())
    expect(apiHooks.check).toBeTypeOf('function')
    const err = apiHooks.check!(200, { status: false, message: 'Phone is wrong', errors: { phone: ['Enter 10 digits'] } })
    expect(err).toBeInstanceOf(ApiError)
    expect(err?.errors).toEqual({ phone: ['Enter 10 digits'] })
    expect(apiHooks.check!(200, { status: true })).toBeNull()
  })

  it('hides what it cannot serve', async () => {
    setBackend(other())
    for (const part of ['organizations', 'serverMenus', 'notifications', 'approvals', 'push', 'sync', 'forgotPassword'] as const) expect(has(part)).toBe(false)
    const { defineModule, loadModules } = await import('../../src/app/modules')
    const { hasModule } = await import('../../src/app/modules')
    expect(loadModules({ a: { default: defineModule({ key: 'Notifications' }) } }, 'connected').length).toBe(1)
    expect(hasModule('Notifications')).toBe(false)
    expect(hasModule('Approvals')).toBe(false)
    const { useMenusStore } = await import('../../src/app/stores/menus')
    await useMenusStore().load()
    expect(useMenusStore().tree).toEqual([]) // the drawer is the modules' own links
    const { useNotificationsStore } = await import('../../src/app/stores/notifications')
    await useNotificationsStore().load()
    expect(calls).toEqual([])
  })

  it('a 401 clears the session', async () => {
    const { useAuthStore } = await import('../../src/app/stores/auth')
    const auth = useAuthStore()
    auth.clear()
    let ended = false
    apiHooks.onUnauthorized = () => {
      auth.clear()
      ended = true
    }
    apiContext.token = 'tok'
    auth.$patch({ token: 'tok' })
    reply = () => answer({ message: 'Unauthenticated.' }, 401)
    await expect(kitBackend.profile()).rejects.toMatchObject({ status: 401 })
    expect(ended).toBe(true)
    expect(auth.signedIn).toBe(false)
    apiHooks.onUnauthorized = null
  })
})

describe("a second backend's records", () => {
  it('lists, views, saves, removes and acts through its own data parts, and keeps the kit API for a part it leaves out', async () => {
    const seen: string[] = []
    setBackend(
      defineBackend({
        data: {
          list: async <T>(module: string) => (seen.push(`list ${module}`), { data: [{ uuid: 'o-1' }] as T[], meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 } }),
          view: async <T>(module: string, id: string) => (seen.push(`view ${module} ${id}`), { uuid: id } as T),
          save: async <T>(module: string, record: Record<string, unknown>, id?: string) => (seen.push(`save ${module} ${id ?? 'new'}`), { uuid: id ?? 'o-2', ...record } as T),
          action: async <T>(module: string, name: string, id: string) => (seen.push(`${name} ${module} ${id}`), { uuid: id } as T),
        },
        media: { put: async (file) => (seen.push(`put ${file.name}`), 'their-file-9'), url: async (value) => `https://files.example/${value}` },
      }),
    )
    expect((await connected.list<{ uuid: string }>('Orders')).data[0].uuid).toBe('o-1')
    expect(await connected.view<{ uuid: string }>('Orders', 'o-1')).toEqual({ uuid: 'o-1' })
    expect(await connected.save<{ uuid: string; total: number }>('Orders', { total: 4 })).toEqual({ uuid: 'o-2', total: 4 })
    await connected.action('Orders', 'approve', 'o-1')
    expect(await mediaFiles.put({ name: 'slip.jpg', mime: 'image/jpeg', base64: '' })).toBe('their-file-9')
    expect(await mediaFiles.url('their-file-9')).toBe('https://files.example/their-file-9')
    expect(seen).toEqual(['list Orders', 'view Orders o-1', 'save Orders new', 'approve Orders o-1', 'put slip.jpg'])
    expect(calls).toEqual([])

    apiContext.token = 'tok'
    reply = () => answer({ status: true, data: null })
    await connected.remove('Orders', 'o-1') // not given: the kit's API
    expect(calls).toEqual([{ path: '/orders/o-1/delete', method: 'DELETE', body: null }])
  })
})

describe('only the adapter knows API paths', () => {
  /** Files allowed to call the HTTP client: the adapter, the data layer, the phone's own Laravel, and the kit modules'
   *  own record data (their screens on the kit API; a backend without them turns their capability off). */
  const ALLOWED = [
    'app/backend/',
    'backend/', // a product's own adapter (src/backend/)
    'app/data/',
    'app/lock/api.ts',
    'modules/approvals/',
    'modules/notifications/',
    'modules/home/screens/HomePage.vue',
    'modules/users/',
    'modules/settings/',
    'modules/locations/',
  ]
  const files = (dir: string): string[] => readdirSync(dir).flatMap((f) => {
    const p = path.join(dir, f)
    return statSync(p).isDirectory() ? files(p) : /\.(vue|ts)$/.test(f) ? [p] : []
  })

  it('no store, composable, shell part or auth screen calls api() with a path', () => {
    const found: string[] = []
    for (const f of files(SRC)) {
      const rel = path.relative(SRC, f).split(path.sep).join('/')
      if (ALLOWED.some((a) => rel.startsWith(a))) continue
      const text = readFileSync(f, 'utf8')
      if (/\bapi(<[^>]*>)?\(\s*['"`]/.test(text) || /notificationsApi\./.test(text)) found.push(rel)
    }
    expect(found).toEqual([])
  })
})
