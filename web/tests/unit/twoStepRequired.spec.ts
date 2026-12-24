import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { flushPromises } from '@vue/test-utils'
import { setBackend } from '@/app/backend'
import { api } from '@/app/lib/api'
import { router } from '@/app/router'
import { TOKEN_KEY, useAuthStore } from '@/app/stores/auth'

/*
 * An organization that asks every user to use an authenticator app: a user without one meets the setup step before
 * any page of it, the page they asked for waits behind it, and once the app is set up the step goes on into the
 * organization. Switched on while the user is working, the server's refusal (403 two_step_required) brings the step.
 */
const server = { owed: false }

function json(status: number, body: unknown) {
  return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } })
}

function stubServer() {
  vi.stubGlobal('fetch', vi.fn(async (url: string) => {
    const path = new URL(url, 'http://web').pathname.replace(/^\/api/, '')
    if (path === '/organizations/mine') return json(200, { data: [{ uuid: 'o1', name: 'Kilima Retail', slug: 'kilima-retail', initial: 'K', accent: 'teal', role: 'viewer', last_used_at: null, opens_at_start: true }] })
    if (path === '/profile') return json(200, { data: { user: { uuid: 'u3', name: 'Rehema Mrema', username: 'rehema.m', email: null, phone: null, has_two_factor: !server.owed, require_2fa: true, two_step_owed: server.owed }, permissions: [] } })
    if (server.owed) return json(403, { status: false, code: 403, reason: 'two_step_required', message: 'Set up an authenticator app first.', data: null })
    if (path === '/menus/mine') return json(200, { data: [] })
    return json(200, { data: [] })
  }))
}

const here = () => router.currentRoute.value

describe('an organization that requires an authenticator app', () => {
  beforeEach(async () => {
    setBackend(null)
    localStorage.clear()
    localStorage.setItem(TOKEN_KEY, '1|token')
    setActivePinia(createPinia())
    vi.spyOn(window, 'scrollTo').mockImplementation(() => {}) // the curtain scrolls to the top after each page change
    server.owed = true
    stubServer()
    await router.replace('/orgs')
  })
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
  })

  it('shows the step before any of its pages, then goes on to the page asked for once the app is set up', async () => {
    await router.push('/kilima-retail/profile')
    expect(here().name).toBe('two-step-required')
    expect(here().params.org).toBe('kilima-retail')
    expect(here().query.redirect).toBe('/kilima-retail/profile')

    // another page of the organization still waits behind the step
    await router.push('/kilima-retail/profile?tab=security')
    expect(here().name).toBe('two-step-required')

    // the app is set up: the profile no longer owes it, and the step itself goes on into the organization
    server.owed = false
    await useAuthStore().loadProfile()
    await router.push('/kilima-retail/two-step?redirect=/kilima-retail/profile')
    expect(here().fullPath).toBe('/kilima-retail/profile')
    await router.push('/kilima-retail/two-step')
    expect(here().path).toBe('/kilima-retail')
  })

  it('brings the step back when the server refuses a request because the requirement was switched on meanwhile', async () => {
    server.owed = false
    await router.push('/kilima-retail/profile')
    expect(here().name).toBe('profile')

    server.owed = true
    await expect(api('/users')).rejects.toMatchObject({ status: 403 })
    await flushPromises()
    await vi.waitFor(() => expect(here().name).toBe('two-step-required'))
    expect(here().query.redirect).toBe('/kilima-retail/profile')
  })
})
