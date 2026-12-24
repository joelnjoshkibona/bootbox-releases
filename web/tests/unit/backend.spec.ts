import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { backend, defineBackend, kitBackend, setBackend } from '@/app/backend'
import { browserDraftsClient, defaultDraftsClient, apiDraftsClient } from '@/app/composables/useDraft'
import { defaultListFetcher } from '@/app/composables/useListQuery'
import { i18n } from '@/app/i18n'
import { api, apiContext, ApiError, apiHeaders } from '@/app/lib/api'
import { useAuthStore } from '@/app/stores/auth'
import { useMenusStore } from '@/app/stores/menus'
import { useOrgStore } from '@/app/stores/org'
import { NoAccess } from '@/components/app/states'

/*
 * the web app reaches its backend through one adapter. The kit's own API stays the default (the other suites
 * prove nothing changed); these tests hold the seam itself.
 */

const user = { uuid: 'u1', name: 'Amina Juma', username: 'amina.j', email: null, phone: null }

beforeEach(() => {
  localStorage.clear()
  apiContext.token = null
  apiContext.organization = null
  apiContext.locationId = null
  setActivePinia(createPinia())
})

afterEach(() => {
  setBackend(null)
  vi.unstubAllGlobals()
})

describe('defineBackend', () => {
  it('keeps the kit backend by default', () => {
    expect(backend()).toBe(kitBackend)
    expect(backend().capabilities.serverDrafts).toBe(true)
  })

  it('replaces only the parts a product gives, capabilities included', () => {
    const menus = vi.fn(async () => [])
    const b = defineBackend({ menus, capabilities: { search: false } })
    expect(b.menus).toBe(menus)
    expect(b.login).toBe(kitBackend.login)
    expect(b.capabilities.search).toBe(false)
    expect(b.capabilities.notifications).toBe(true)
  })
})

describe('the API client hooks', () => {
  it('sends the backend context headers in place of X-Organization', () => {
    apiContext.token = 'tok'
    apiContext.organization = 'kilima'
    expect(apiHeaders()).toMatchObject({ Authorization: 'Bearer tok', 'X-Organization': 'kilima' })

    setBackend(defineBackend({ contextHeaders: (ctx) => ({ 'X-Org-Key': ctx.organization ?? 'all' }) }))
    const headers = apiHeaders()
    expect(headers).toMatchObject({ Authorization: 'Bearer tok', 'X-Org-Key': 'kilima' })
    expect(headers).not.toHaveProperty('X-Organization')
  })

  it('turns a 200 the backend reports as failed into an ApiError', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({ status: false, message: 'Task already closed' }), { status: 200 })))
    setBackend(defineBackend({ check: (_status, json) => ((json as { status?: boolean })?.status === false ? new ApiError(422, 'Task already closed') : null) }))
    await expect(api('/anything')).rejects.toMatchObject({ status: 422, message: 'Task already closed' })
  })

  it('leaves 200 answers alone without a check', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({ status: false }), { status: 200 })))
    await expect(api('/anything')).resolves.toEqual({ status: false })
  })
})

describe('stores go through the backend', () => {
  it('sign-in: a shorter code with no recovery codes is kept on the step', async () => {
    const login = vi.fn(async () => ({ next: 'email_otp' as const, login_token: 'who', masked_email: 'a•••@x', code_length: 4 }))
    const confirm = vi.fn(async () => ({ token: 'tok', user, open_org: 'hq' }))
    setBackend(defineBackend({ login, confirm }))
    const auth = useAuthStore()
    const out = await auth.login('amina.j', 'pw', false)
    expect(login).toHaveBeenCalledWith({ username: 'amina.j', password: 'pw', remember: false })
    expect(out.kind).toBe('step')
    expect(auth.pending?.code_length).toBe(4)
    await expect(auth.confirm({ code: '1000', remember_device: false })).resolves.toBe('hq')
    expect(confirm).toHaveBeenCalledWith(expect.objectContaining({ login_token: 'who' }), { code: '1000', remember_device: false })
    expect(apiContext.token).toBe('tok')
  })

  it('profile, organizations, menus and lists come from the backend', async () => {
    setBackend(
      defineBackend({
        profile: async () => ({ user, permissions: ['Worker.Index'], view_as: null }),
        organizations: async () => [{ uuid: 'hq', name: 'Head office', slug: 'hq', initial: 'H', accent: 'blue', role: 'viewer' as const, last_used_at: null }],
        menus: async () => [{ id: 1, title: 'Workers', route: 'workers', permission: 'Worker.Index' }],
        list: async <T,>() => ({ data: [{ id: 7 }] as T[], meta: { total: 1 } }),
      }),
    )
    const auth = useAuthStore()
    await auth.loadProfile()
    expect(auth.can('Worker.Index')).toBe(true)
    expect((await useOrgStore().fetchMine())[0].slug).toBe('hq')
    const menus = useMenusStore()
    await menus.load()
    expect(menus.tree[0].title).toBe('Workers')
    const page = await defaultListFetcher<{ id: number }>('/workers/list', {}, new AbortController().signal)
    expect(page.data[0].id).toBe(7)
  })
})

describe('drafts without a drafts backend', () => {
  const key = { module: 'Workers', module_group: 'Custom', form_type: 'create' as const, record_key: 'k1' }

  it('keep to this browser', async () => {
    const { uuid } = await browserDraftsClient.save({ ...key, payload: { name: 'Omari' }, title: 'New worker' })
    expect((await browserDraftsClient.find(key))?.payload).toEqual({ name: 'Omari' })
    await browserDraftsClient.save({ ...key, payload: { name: 'Omari K' } })
    const mine = await browserDraftsClient.mine()
    expect(mine).toHaveLength(1)
    expect(mine[0]).toMatchObject({ uuid, title: 'New worker' })
    expect(mine[0]).not.toHaveProperty('payload')
    expect(await browserDraftsClient.forContext({ module: 'Workers', module_group: 'Custom' })).toHaveLength(1)
    await browserDraftsClient.discard(uuid)
    expect(await browserDraftsClient.mine()).toEqual([])
  })

  it('are chosen when the backend keeps none', () => {
    expect(defaultDraftsClient()).toBe(apiDraftsClient)
    setBackend(defineBackend({ capabilities: { serverDrafts: false } }))
    expect(defaultDraftsClient()).toBe(browserDraftsClient)
  })
})

describe('shell parts the backend lacks', () => {
  it('No access offers Request access only when the backend takes requests', () => {
    const props = { page: 'Workers', permission: 'Worker.Index' }
    expect(mount(NoAccess, { props, global: { plugins: [i18n] } }).text()).toContain('Request access')
    expect(mount(NoAccess, { props: { ...props, canRequest: false }, global: { plugins: [i18n] } }).text()).not.toContain('Request access')
  })
})
