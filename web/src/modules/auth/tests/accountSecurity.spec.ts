import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { i18n } from '@/app/i18n'

/* Sign-in security: changing how the user signs in (a code to a new email or phone, the password for a username), setting up an authenticator app on Profile, forgetting trusted devices, and the page a sign-in
   email's links open, which asks before it signs anything out. */
const calls: [string, { method?: string; body?: unknown } | undefined][] = []
const answers: Record<string, unknown> = {}
vi.mock('@/app/lib/api', async (orig) => {
  const real = await orig<typeof import('@/app/lib/api')>()
  return {
    ...real,
    api: vi.fn(async (path: string, opts?: { method?: string; body?: unknown }) => {
      calls.push([path, opts])
      if (path === '/profile/two-factor/confirm' && (opts?.body as { code?: string })?.code === '111111') {
        throw new real.ApiError(422, 'The given data was invalid.', { code: ['That code is not right.'] })
      }
      return { data: answers[path] ?? {} }
    }),
  }
})

const { useAuthStore } = await import('@/app/stores/auth')
const TwoStepCard = (await import('@/modules/auth/components/TwoStepCard.vue')).default
const TrustedDevicesCard = (await import('@/modules/auth/components/TrustedDevicesCard.vue')).default
const SignInAlertPage = (await import('@/modules/auth/pages/SignInAlertPage.vue')).default
const SignInDetails = (await import('@/modules/auth/components/SignInDetails.vue')).default

function signedIn(hasTwoFactor = false) {
  const auth = useAuthStore()
  auth.user = { uuid: 'u1', name: 'Amina Juma', username: 'amina', email: 'amina@example.com', phone: null, has_two_factor: hasTwoFactor }
  vi.spyOn(auth, 'loadProfile').mockImplementation(async () => {
    auth.user = { ...auth.user!, has_two_factor: !hasTwoFactor }
  })
  return auth
}

beforeEach(() => {
  setActivePinia(createPinia())
  calls.length = 0
  for (const k of Object.keys(answers)) delete answers[k]
  i18n.global.locale.value = 'en'
})

describe('Two-step verification on Profile', () => {
  it('sets up an app with its first code and shows the recovery codes once', async () => {
    const auth = signedIn(false)
    answers['/profile/two-factor'] = { secret: 'ABCD2345', otpauth_url: 'otpauth://totp/x', qr_svg: 'data:image/svg+xml;base64,AA==' }
    answers['/profile/two-factor/confirm'] = { recovery_codes: ['aaaa-bbbb', 'cccc-dddd'] }
    const w = mount(TwoStepCard, { global: { plugins: [i18n] } })
    expect(w.text()).toContain('Code by email')

    await w.find('button').trigger('click')
    await flushPromises()
    expect(w.find('img').attributes('src')).toBe('data:image/svg+xml;base64,AA==')
    expect(w.text()).toContain('ABCD2345')

    await w.find('#two-step-code').setValue('111111')
    await w.find('form').trigger('submit')
    await flushPromises()
    expect(w.text()).toContain('That code is not right.')

    await w.find('#two-step-code').setValue('123456')
    await w.find('form').trigger('submit')
    await flushPromises()
    expect(calls.at(-1)).toEqual(['/profile/two-factor/confirm', { method: 'POST', body: { code: '123456' } }])
    expect(auth.user?.has_two_factor).toBe(true)
    expect(w.find('[data-testid="recovery-codes"]').text()).toContain('cccc-dddd')
    expect(w.text()).toContain('Authenticator app')
  })

  it('turns the app off with the password', async () => {
    const auth = signedIn(true)
    const w = mount(TwoStepCard, { global: { plugins: [i18n] } })
    await w.find('#two-step-password').setValue('Old!Passw0rd')
    await w.findAll('button').find((b) => b.text() === 'Stop using the app')!.trigger('click')
    await flushPromises()
    expect(calls.at(-1)).toEqual(['/profile/two-factor/disable', { method: 'POST', body: { password: 'Old!Passw0rd' } }])
    expect(auth.user?.has_two_factor).toBe(false)
  })
  it('offers no way to stop the app while the organization asks every user to use one, and says why', async () => {
    const auth = signedIn(true)
    auth.user = { ...auth.user!, require_2fa: true }
    const w = mount(TwoStepCard, { global: { plugins: [i18n] } })
    expect(w.findAll('button').some((b) => b.text() === 'Stop using the app')).toBe(false)
    expect(w.findAll('button').some((b) => b.text() === 'New recovery codes')).toBe(true)
    expect(w.find('[data-testid="two-step-required"]').text()).toContain('asks every user to use an authenticator app, so it stays on')
  })
})

describe('Trusted devices on Profile', () => {
  it('lists the devices and forgets one or all', async () => {
    signedIn()
    answers['/profile/trusted-devices'] = [
      { id: 7, device_name: 'Chrome on Android', ip: '41.59.0.10', last_used_at: '2026-12-01T08:00:00Z', trusted_since: null, expires_at: '2026-12-31T08:00:00Z' },
      { id: 9, device_name: 'Safari on macOS', ip: null, last_used_at: null, trusted_since: null, expires_at: '2026-12-31T08:00:00Z' },
    ]
    const w = mount(TrustedDevicesCard, { global: { plugins: [i18n] } })
    await flushPromises()
    expect(w.text()).toContain('Chrome on Android')
    expect(w.text()).toContain('41.59.0.10')

    await w.findAll('button').find((b) => b.text() === 'Forget')!.trigger('click')
    await flushPromises()
    expect(calls.some(([p, o]) => p === '/profile/trusted-devices/7' && o?.method === 'DELETE')).toBe(true)

    await w.findAll('button').find((b) => b.text() === 'Forget all devices')!.trigger('click')
    await flushPromises()
    expect(calls.some(([p, o]) => p === '/profile/trusted-devices' && o?.method === 'DELETE')).toBe(true)
  })
})

describe('The sign-in email page', () => {
  async function open(query: string) {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/sign-in-alert', component: SignInAlertPage },
        { path: '/login', name: 'login', component: { template: '<i />' } },
      ],
    })
    await router.push(`/sign-in-alert?${query}`)
    const w = mount(SignInAlertPage, { global: { plugins: [i18n, router] } })
    await flushPromises()
    return w
  }

  it('shows the sign-in and acts only when the user confirms', async () => {
    answers['/auth/sign-in-alert'] = { state: 'valid', signed_in_at: '2026-12-06T08:00:00Z', ip: '41.59.0.10', place: 'Tanzania', device_name: 'Chrome on Android', trusted: false }
    const w = await open('token=abc&do=not_me')
    expect(calls.map(([p]) => p)).toEqual(['/auth/sign-in-alert'])
    expect(w.text()).toContain('Tanzania')
    expect((w.find('input[value="not_me"]').element as HTMLInputElement).checked).toBe(true)

    await w.find('form').trigger('submit')
    await flushPromises()
    expect(calls.at(-1)).toEqual(['/auth/sign-in-alert/act', { method: 'POST', body: { token: 'abc', action: 'not_me' } }])
    expect(w.text()).toContain('Every device is signed out')
  })

  it('says when a link was already used', async () => {
    answers['/auth/sign-in-alert'] = { state: 'used' }
    const w = await open('token=abc&do=sign_out')
    expect(w.text()).toContain('This link was already used')
    expect(w.find('form').exists()).toBe(false)
  })
})

describe('How you sign in, on Profile', () => {
  function changeButton(w: ReturnType<typeof mount>, row: number) {
    return w.findAll('li')[row].findAll('button').find((b) => b.text() === 'Change')!
  }

  it('changes the email only after the code sent to the new address', async () => {
    const auth = signedIn()
    vi.spyOn(auth, 'loadProfile').mockImplementation(async () => {
      auth.user = { ...auth.user!, email: 'amina.new@example.com' }
    })
    answers['/profile/contact'] = { field: 'email', sent_to: 'a•••@example.com', expires_in_minutes: 5 }
    const w = mount(SignInDetails, { global: { plugins: [i18n] } })

    await changeButton(w, 1).trigger('click')
    await w.find('#details-email').setValue('amina.new@example.com')
    await w.find('#details-email-password').setValue('Old!Passw0rd')
    await w.find('form').trigger('submit')
    await flushPromises()
    expect(calls.at(-1)).toEqual(['/profile/contact', { method: 'POST', body: { field: 'email', value: 'amina.new@example.com', password: 'Old!Passw0rd' } }])
    expect(w.text()).toContain('We sent a 6-digit code to a•••@example.com')

    await w.find('#details-email-code').setValue('482913')
    await w.find('form').trigger('submit')
    await flushPromises()
    expect(calls.at(-1)).toEqual(['/profile/contact/confirm', { method: 'POST', body: { code: '482913' } }])
    expect(w.find('form').exists()).toBe(false)
    expect(w.text()).toContain('amina.new@example.com')
  })

  it('changes the username with the password, no code', async () => {
    signedIn()
    const w = mount(SignInDetails, { global: { plugins: [i18n] } })
    await changeButton(w, 0).trigger('click')
    await w.find('#details-username').setValue('amina.j')
    await w.find('#details-username-password').setValue('Old!Passw0rd')
    await w.find('form').trigger('submit')
    await flushPromises()
    expect(calls.at(-1)).toEqual(['/profile/username', { method: 'PUT', body: { username: 'amina.j', password: 'Old!Passw0rd' } }])
    expect(w.find('form').exists()).toBe(false)
  })
})
