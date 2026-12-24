import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { api, apiContext, ApiError } from '@/app/lib/api'
import { DEVICE_KEY, onBeforeLogout, TOKEN_KEY, useAuthStore } from '@/app/stores/auth'
import { useOrgStore } from '@/app/stores/org'

vi.mock('@/app/lib/api', async (orig) => ({ ...(await orig<typeof import('@/app/lib/api')>()), api: vi.fn() }))
const mockApi = vi.mocked(api)

const user = { uuid: 'u1', name: 'Amina Juma', username: 'amina.j', email: 'a@k.example', phone: null }
const session = (extra: object = {}) => ({ token: 'tok', expires_at: '2030-01-01T00:00:00Z', user, open_org: null, ...extra })

beforeEach(() => {
  localStorage.clear()
  sessionStorage.clear()
  apiContext.token = null
  apiContext.organization = null
  mockApi.mockReset()
  setActivePinia(createPinia())
})

describe('auth store', () => {
  it('login: a second step is kept as the pending step; nothing is stored yet', async () => {
    mockApi.mockResolvedValueOnce({ next: 'email_otp', login_token: 'lt', masked_email: 'a•••@k.example' })
    const auth = useAuthStore()
    const out = await auth.login('amina.j', 'pw', true)
    expect(out.kind).toBe('step')
    expect(auth.pending).toEqual({ login_token: 'lt', next: 'email_otp', masked_email: 'a•••@k.example', remember: true })
    expect(mockApi).toHaveBeenCalledWith('/auth/login', { method: 'POST', body: { username: 'amina.j', password: 'pw', remember: true } })
    expect(auth.signedIn).toBe(false)
  })

  it('login sends the saved device token, and a trusted device comes straight back with a session', async () => {
    localStorage.setItem(DEVICE_KEY, 'dev1')
    mockApi.mockResolvedValueOnce(session({ open_org: 'kilima' }))
    const auth = useAuthStore()
    const out = await auth.login('amina.j', 'pw', true)
    expect(mockApi.mock.calls[0][1]).toMatchObject({ body: { device_token: 'dev1' } })
    expect(out).toEqual({ kind: 'session', open_org: 'kilima' })
    expect(auth.signedIn).toBe(true)
    expect(apiContext.token).toBe('tok')
  })

  it('confirm: keep me signed in puts the token in localStorage, else sessionStorage; remember device stores the device token', async () => {
    mockApi.mockResolvedValueOnce({ next: 'totp', login_token: 'lt' }).mockResolvedValueOnce(session({ device_token: 'dev9', open_org: 'k' }))
    const auth = useAuthStore()
    await auth.login('amina.j', 'pw', false)
    const open = await auth.confirm({ code: '123456', remember_device: true })
    expect(open).toBe('k')
    expect(mockApi).toHaveBeenLastCalledWith('/auth/otp/confirm', { method: 'POST', body: { login_token: 'lt', code: '123456', remember_device: true } })
    expect(localStorage.getItem(TOKEN_KEY)).toBeNull()
    expect(sessionStorage.getItem(TOKEN_KEY)).toBe('tok')
    expect(localStorage.getItem(DEVICE_KEY)).toBe('dev9')
    expect(auth.pending).toBeNull()
    expect(auth.user?.name).toBe('Amina Juma')
  })

  it('confirm without remember device does not store a device token; a recovery code is sent as recovery_code', async () => {
    mockApi.mockResolvedValueOnce({ next: 'totp', login_token: 'lt' }).mockResolvedValueOnce(session({ device_token: 'dev9' }))
    const auth = useAuthStore()
    await auth.login('amina.j', 'pw', true)
    await auth.confirm({ recovery_code: 'abcd-1234', remember_device: false })
    expect(mockApi.mock.calls[1][1]).toMatchObject({ body: { recovery_code: 'abcd-1234', remember_device: false } })
    expect(localStorage.getItem(DEVICE_KEY)).toBeNull()
    expect(localStorage.getItem(TOKEN_KEY)).toBe('tok')
  })

  it('a wrong code leaves the pending step so the user can try again', async () => {
    mockApi.mockResolvedValueOnce({ next: 'totp', login_token: 'lt' }).mockRejectedValueOnce(new ApiError(422, 'Invalid code'))
    const auth = useAuthStore()
    await auth.login('amina.j', 'pw', true)
    await expect(auth.confirm({ code: '000000', remember_device: true })).rejects.toBeInstanceOf(ApiError)
    expect(auth.pending?.login_token).toBe('lt')
  })

  it('resend posts the login token', async () => {
    mockApi.mockResolvedValueOnce({ next: 'email_otp', login_token: 'lt' }).mockResolvedValueOnce({})
    const auth = useAuthStore()
    await auth.login('a', 'b', true)
    await auth.resend()
    expect(mockApi).toHaveBeenLastCalledWith('/auth/otp/resend', { method: 'POST', body: { login_token: 'lt' } })
  })

  it('starts signed in from a stored token (local, then session)', () => {
    sessionStorage.setItem(TOKEN_KEY, 'from-session')
    expect(useAuthStore().token).toBe('from-session')
    expect(apiContext.token).toBe('from-session')
  })

  it('loadProfile reads the permissions of the current organization', async () => {
    mockApi.mockResolvedValueOnce({ ...user, permissions: ['Forms.list'] })
    const auth = useAuthStore()
    await auth.loadProfile()
    expect(auth.can('Forms.list')).toBe(true)
    expect(auth.can('Forms.delete')).toBe(false)
    expect(auth.user?.uuid).toBe('u1')
  })

  it('logout calls the API, then clears the token, the user and the organization context even if the call fails', async () => {
    mockApi.mockResolvedValueOnce({ next: 'totp', login_token: 'lt' }).mockResolvedValueOnce(session()).mockRejectedValueOnce(new ApiError(401, 'Unauthenticated'))
    const auth = useAuthStore()
    await auth.login('a', 'b', true)
    await auth.confirm({ code: '123456', remember_device: false })
    useOrgStore().setCurrent('kilima')
    await auth.logout()
    expect(auth.signedIn).toBe(false)
    expect(auth.user).toBeNull()
    expect(localStorage.getItem(TOKEN_KEY)).toBeNull()
    expect(apiContext.token).toBeNull()
    expect(apiContext.organization).toBeNull()
  })

  it('logout waits for each module clean-up while still signed in, and a failing one does not stop it', async () => {
    mockApi.mockResolvedValueOnce({ next: 'totp', login_token: 'lt' }).mockResolvedValueOnce(session()).mockResolvedValueOnce({})
    const auth = useAuthStore()
    await auth.login('a', 'b', true)
    await auth.confirm({ code: '123456', remember_device: false })
    const seen: string[] = []
    const off1 = onBeforeLogout(async () => {
      await new Promise((r) => setTimeout(r, 5))
      seen.push(`first, token ${apiContext.token ? 'still there' : 'gone'}`)
    })
    const off2 = onBeforeLogout(() => {
      throw new Error('a module failed')
    })
    const off3 = onBeforeLogout(() => seen.push('third'))
    await auth.logout()
    expect(seen).toEqual(['first, token still there', 'third'])
    expect(auth.signedIn).toBe(false)
    off1()
    off2()
    off3()
  })
})

describe('org store', () => {
  const mine = [
    { uuid: 'o1', name: 'Kilima Retail', slug: 'kilima-retail', initial: 'K', accent: 'teal', role: 'owner', last_used_at: null },
    { uuid: 'o2', name: 'Pwani Agro', slug: 'pwani-agro', initial: 'P', accent: 'blue', role: 'viewer', last_used_at: '2026-10-01T00:00:00Z' },
  ]

  it('fetchMine loads GET /organizations/mine once and maps to the switcher shape', async () => {
    mockApi.mockResolvedValueOnce({ data: mine })
    const orgs = useOrgStore()
    await orgs.fetchMine()
    await orgs.fetchMine()
    expect(mockApi).toHaveBeenCalledTimes(1)
    expect(orgs.orgs).toHaveLength(2)
    expect(orgs.switcherOrgs[1]).toEqual({ id: 'o2', name: 'Pwani Agro', slug: 'pwani-agro', initial: 'P', accent: 'blue', role: 'viewer', roleName: null })
  })

  it('setCurrent sets the organization every request carries (X-Organization)', async () => {
    mockApi.mockResolvedValueOnce({ data: mine })
    const orgs = useOrgStore()
    await orgs.fetchMine()
    orgs.setCurrent('pwani-agro')
    expect(apiContext.organization).toBe('pwani-agro')
    expect(orgs.current?.name).toBe('Pwani Agro')
    orgs.setCurrent(null)
    expect(apiContext.organization).toBeNull()
  })

  it('enter posts slug and open_last, then makes it current', async () => {
    mockApi.mockResolvedValueOnce({ data: mine }).mockResolvedValueOnce({})
    const orgs = useOrgStore()
    await orgs.fetchMine()
    await orgs.enter('kilima-retail', true)
    expect(mockApi).toHaveBeenLastCalledWith('/organizations/enter', { method: 'POST', body: { slug: 'kilima-retail', open_last: true } })
    expect(orgs.slug).toBe('kilima-retail')
    expect(orgs.orgs[0].last_used_at).not.toBeNull()
  })

  it('create posts name, slug and accent and adds the organization; slugAvailable reads { available }', async () => {
    const created = { uuid: 'o3', name: 'New Co', slug: 'new-co', initial: 'N', accent: 'rose', role: 'owner', last_used_at: null }
    mockApi.mockResolvedValueOnce(created).mockResolvedValueOnce({ available: false })
    const orgs = useOrgStore()
    await orgs.create({ name: 'New Co', slug: 'new-co', accent: 'rose' })
    expect(mockApi).toHaveBeenCalledWith('/organizations/create', { method: 'POST', body: { name: 'New Co', slug: 'new-co', accent: 'rose' } })
    expect(orgs.orgs.map((o) => o.slug)).toEqual(['new-co'])
    expect(await orgs.slugAvailable('taken')).toBe(false)
    expect(mockApi).toHaveBeenLastCalledWith('/organizations/slug-available', { query: { slug: 'taken' } })
  })
})
