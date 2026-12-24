import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { kitBackend, setBackend } from '../../src/app/backend'
import { apiContext } from '../../src/app/lib/api'
import { detailsChanges, detailsErrors, deviceRows, keyGroups, othersOf, passwordRules } from '../../src/modules/auth/pages/account'

/*
 * The user's own account on the phone (Profile › Your details, Password, Two-step verification, Trusted devices): what
 * a change asks for before it is sent, which trusted device is this phone, and the server's paths and fields.
 */
const answer = (data: unknown) => new Response(JSON.stringify(data), { status: 200, headers: { 'Content-Type': 'application/json' } })
let calls: { path: string; method: string; body: unknown }[] = []
let reply: (p: string) => unknown = () => ({ data: null })

beforeEach(() => {
  setActivePinia(createPinia())
  localStorage.clear()
  calls = []
  vi.stubGlobal('fetch', vi.fn(async (url: string, init: RequestInit = {}) => {
    const p = new URL(url, 'http://phone').pathname.replace(/^\/api/, '')
    calls.push({ path: p, method: init.method ?? 'GET', body: typeof init.body === 'string' ? JSON.parse(init.body) : null })
    return answer(reply(p))
  }))
})
afterEach(() => {
  setBackend(null)
  apiContext.token = null
  vi.unstubAllGlobals()
})

const rehema = { name: 'Rehema Mrema', username: 'rehema.m', email: 'rehema.mrema@kilimaretail.example', phone: '+255700012844' }

describe('your details', () => {
  it('a new name saves without the password; a new username, email or phone asks for it first', () => {
    const name = detailsChanges(rehema, { ...rehema, name: 'Rehema A. Mrema' })
    expect(name).toMatchObject({ any: true, needsPassword: false, contact: null })
    expect(detailsErrors({ ...rehema, name: 'Rehema A. Mrema' }, name, '')).toEqual({})

    for (const now of [{ ...rehema, username: 'rehema' }, { ...rehema, email: 'rehema@kilimaretail.example' }, { ...rehema, phone: '+255700063531' }]) {
      const c = detailsChanges(rehema, now)
      expect(c.needsPassword).toBe(true)
      expect(detailsErrors(now, c, '')).toEqual({ password: 'passwordNeeded' })
      expect(detailsErrors(now, c, 'password')).toEqual({})
    }
  })

  it('a new email or phone is the one that gets a code, one at a time; the same email in capitals is no change', () => {
    expect(detailsChanges(rehema, { ...rehema, email: 'new@kilimaretail.example' }).contact).toBe('email')
    expect(detailsChanges(rehema, { ...rehema, phone: '+255700000001' }).contact).toBe('phone')
    const both = { ...rehema, email: 'new@kilimaretail.example', phone: '+255700000001' }
    expect(detailsErrors(both, detailsChanges(rehema, both), 'password')).toEqual({ form: 'oneAtATime' })
    expect(detailsChanges(rehema, { ...rehema, email: 'Rehema.Mrema@KilimaRetail.example ' }).any).toBe(false)
  })

  it('a name is needed and an email must look like one', () => {
    const now = { ...rehema, name: ' ', email: 'rehema' }
    expect(detailsErrors(now, detailsChanges(rehema, now), 'password')).toEqual({ name: 'nameNeeded', email: 'emailNeeded' })
  })
})

describe('a new password', () => {
  it('keeps every rule the server checks, at the organization’s length', () => {
    expect(passwordRules('N3w!Pass', 8).ok).toBe(true)
    expect(passwordRules('N3w!Pass', 10)).toMatchObject({ ok: false, long: false })
    expect(passwordRules('password', 6)).toMatchObject({ ok: false, cases: false, number: false, symbol: false })
  })

  it('is sent with the current one and its confirmation, as the server reads them', async () => {
    await kitBackend.account!.changePassword('password', 'N3w!Passw0rd')
    expect(calls).toEqual([{ path: '/profile/password', method: 'PUT', body: { current_password: 'password', password: 'N3w!Passw0rd', password_confirmation: 'N3w!Passw0rd' } }])
  })
})

describe('two-step verification', () => {
  it('shows the setup key in groups of four and gives back the recovery codes once the app’s code turns it on', async () => {
    expect(keyGroups('JBSWY3DPEHPK3PXP')).toBe('JBSW Y3DP EHPK 3PXP')
    reply = (p) => (p === '/profile/two-factor' ? { data: { secret: 'JBSWY3DPEHPK3PXP', otpauth_url: 'otpauth://totp/Bootbox:r?secret=JBSWY3DPEHPK3PXP', qr_svg: 'data:image/svg+xml;base64,' } } : { data: { recovery_codes: ['aaaa-bbbb', 'cccc-dddd'] } })
    expect((await kitBackend.account!.startTwoFactor()).otpauth_url).toMatch(/^otpauth:\/\//)
    expect(await kitBackend.account!.confirmTwoFactor('123456')).toEqual(['aaaa-bbbb', 'cccc-dddd'])
    expect(calls.map((c) => `${c.method} ${c.path}`)).toEqual(['POST /profile/two-factor', 'POST /profile/two-factor/confirm'])
  })
})

describe('trusted devices', () => {
  const devices = [
    { id: 4, device_name: 'Chrome on Windows', ip: '196.249.97.14', last_used_at: '2026-12-21T16:02:00Z', expires_at: null },
    { id: 7, device_name: 'Chrome on Android', ip: '41.59.84.20', last_used_at: '2026-12-20T08:00:00Z', expires_at: null },
    { id: 9, device_name: 'Firefox on macOS', ip: '41.222.180.7', last_used_at: '2026-12-03T10:00:00Z', expires_at: null },
  ]

  it('marks this phone, first, and Forget all others never forgets it', () => {
    const rows = deviceRows(devices, 7)
    expect(rows.map((d) => [d.id, d.mine])).toEqual([[7, true], [4, false], [9, false]])
    expect(othersOf(rows)).toEqual([4, 9])
    // a phone that was not remembered has no row of its own: every device is another one
    expect(othersOf(deviceRows(devices, null))).toEqual([4, 7, 9])
  })

  it('this phone knows its row from the sign-in that remembered it, and forgets it with the row', async () => {
    const { useAuthStore } = await import('../../src/app/stores/auth')
    const auth = useAuthStore()
    reply = () => ({ data: { token: 't-1', device_token: 'dev-xyz', device_id: 7, user: { uuid: 'u', name: 'Rehema Mrema' }, open_org: 'kilima-retail' } })
    auth.pending = { login_token: 'lt', next: 'email_otp', remember: true }
    await auth.confirm({ code: '123456', remember_device: true })
    expect([auth.deviceToken(), auth.deviceId()]).toEqual(['dev-xyz', 7])

    await kitBackend.account!.forgetDevice(7)
    auth.forgetThisDevice()
    expect([auth.deviceToken(), auth.deviceId()]).toEqual([null, null])
    await kitBackend.account!.forgetDevice()
    expect(calls.slice(-2).map((c) => `${c.method} ${c.path}`)).toEqual(['DELETE /profile/trusted-devices/7', 'DELETE /profile/trusted-devices'])
  })
})
