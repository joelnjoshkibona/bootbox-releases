import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { i18n } from '@/app/i18n'

/* Other ways to sign in (Google): the button shows only when the server is set up for one and keeps where the user
   was going; back from the provider, the one-time code becomes the session with no second step, and a refusal says
   why in words. */
const calls: [string, { method?: string; body?: unknown } | undefined][] = []
let methods: { key: string; label: string }[] = []
let exchangeFails = false
vi.mock('@/app/lib/api', async (orig) => {
  const real = await orig<typeof import('@/app/lib/api')>()
  return {
    ...real,
    api: vi.fn(async (path: string, opts?: { method?: string; body?: unknown }) => {
      calls.push([path, opts])
      if (path === '/auth/methods') return { data: methods }
      if (path === '/auth/google/exchange') {
        if (exchangeFails) throw new real.ApiError(422, 'This sign-in did not work.', {})
        return { data: { token: 't-1', user: { uuid: 'u1', name: 'Amina Juma' }, open_org: 'kilima-retail' } }
      }
      return { data: {} }
    }),
  }
})

const { useAuthStore } = await import('@/app/stores/auth')
const SignInMethods = (await import('@/modules/auth/pages/SignInMethods.vue')).default
const SignInMethodPage = (await import('@/modules/auth/pages/SignInMethodPage.vue')).default

function router(at: string) {
  const r = createRouter({ history: createMemoryHistory(), routes: [
    { path: '/login', name: 'login', component: { render: () => null } },
    { path: '/login/:method', name: 'sign-in-method', component: { render: () => null } },
    { path: '/:org/:rest(.*)*', component: { render: () => null } },
  ] })
  void r.push(at)
  return r
}

beforeEach(() => {
  localStorage.clear()
  sessionStorage.clear()
  setActivePinia(createPinia())
  calls.length = 0
  methods = []
  exchangeFails = false
  i18n.global.locale.value = 'en'
  window.history.replaceState(null, '', '/login/google')
})

describe('sign-in methods', () => {
  it('shows nothing when the server has no method, and Continue with Google when it has', async () => {
    const r = router('/login?redirect=/kilima-retail/users')
    await r.isReady()
    const none = mount(SignInMethods, { global: { plugins: [i18n, r] } })
    await flushPromises()
    expect(none.find('button').exists()).toBe(false)

    methods = [{ key: 'google', label: 'Continue with Google' }]
    const assign = vi.fn()
    vi.stubGlobal('location', { ...window.location, assign })
    const w = mount(SignInMethods, { global: { plugins: [i18n, r] } })
    await flushPromises()
    const button = w.find('button[data-method="google"]')
    expect(button.text()).toContain('Continue with Google')
    await button.trigger('click')
    expect(assign).toHaveBeenCalledWith('/api/auth/google/redirect?redirect=%2Fkilima-retail%2Fusers')
    vi.unstubAllGlobals()
  })

  it('swaps the code for the session and opens the organization, with no second step', async () => {
    window.history.replaceState(null, '', '/login/google#code=abc')
    const r = router('/login/google')
    await r.isReady()
    mount(SignInMethodPage, { global: { plugins: [i18n, r] } })
    await flushPromises()
    expect(calls).toContainEqual(['/auth/google/exchange', { method: 'POST', body: { code: 'abc' } }])
    expect(useAuthStore().token).toBe('t-1')
    expect(r.currentRoute.value.fullPath).toBe('/kilima-retail')
    expect(window.location.hash).toBe('') // the code leaves the address
  })

  it('says why it was refused, and a code that no longer works is a failure', async () => {
    window.history.replaceState(null, '', '/login/google#error=not_invited&email=s%E2%80%A2%E2%80%A2%E2%80%A2%40gmail.com')
    const r = router('/login/google')
    await r.isReady()
    const w = mount(SignInMethodPage, { global: { plugins: [i18n, r] } })
    await flushPromises()
    expect(w.text()).toContain('This Google account (s•••@gmail.com) has not been invited.')
    await w.find('button').trigger('click')
    await flushPromises()
    expect(r.currentRoute.value.name).toBe('login')

    exchangeFails = true
    window.history.replaceState(null, '', '/login/google#code=used')
    const r2 = router('/login/google')
    await r2.isReady()
    const again = mount(SignInMethodPage, { global: { plugins: [i18n, r2] } })
    await flushPromises()
    expect(again.text()).toContain('Google sign-in did not work.')
    expect(useAuthStore().token).toBeNull()
  })
})
