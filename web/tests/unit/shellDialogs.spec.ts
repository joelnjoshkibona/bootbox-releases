import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { NotificationSettingsSheet } from '@/components/app/approvals'
import { NewOrgDialog } from '@/components/app/org-switcher'
import { ViewAsDialog, type ViewAsLoaders } from '@/components/app/view-as'
import { i18n } from '@/app/i18n'

const body = () => document.body
const byText = (text: string, selector = 'button') => [...body().querySelectorAll<HTMLElement>(selector)].find((b) => b.textContent?.trim() === text)
const type = async (el: HTMLInputElement, value: string) => {
  el.value = value
  el.dispatchEvent(new Event('input'))
  await flushPromises()
}
const create = () => byText(i18n.global.t('newOrg.submit')) as HTMLButtonElement
const address = () => body().querySelector('#no-s') as HTMLInputElement

beforeEach(() => vi.useFakeTimers())
afterEach(() => {
  vi.useRealTimers()
  document.body.innerHTML = ''
})

describe('NewOrgDialog (prototype NewOrgDialog)', () => {
  const mountIt = async (props: Record<string, unknown> = {}) => {
    const w = mount(NewOrgDialog, { props: { open: true, ...props }, attachTo: document.body, global: { plugins: [i18n] } })
    await flushPromises()
    return w
  }

  it('generates the address from the name until the user edits the address', async () => {
    const w = await mountIt()
    expect(create().disabled).toBe(true)
    await type(body().querySelector('#no-n') as HTMLInputElement, 'Kilima Logistics Ltd!')
    expect(address().value).toBe('kilima-logistics-ltd')
    await type(address(), 'My Address 2')
    expect(address().value).toBe('my-address-2') // slugified as typed
    await type(body().querySelector('#no-n') as HTMLInputElement, 'Something else')
    expect(address().value).toBe('my-address-2') // edited: no longer generated
    w.unmount()
  })

  it('checks the address after a pause, flags a used one and keeps Create off', async () => {
    const checkSlug = vi.fn(async (s: string) => s !== 'taken')
    const w = await mountIt({ checkSlug })
    await type(body().querySelector('#no-n') as HTMLInputElement, 'Taken')
    expect(checkSlug).not.toHaveBeenCalled() // debounced
    expect(create().disabled).toBe(true) // still checking
    await vi.advanceTimersByTimeAsync(400)
    expect(checkSlug).toHaveBeenCalledTimes(1)
    expect(checkSlug).toHaveBeenCalledWith('taken')
    expect(body().textContent).toContain('That address is already used. Try another.')
    expect(create().disabled).toBe(true)
    await type(body().querySelector('#no-n') as HTMLInputElement, 'Free name')
    await vi.advanceTimersByTimeAsync(400)
    expect(body().textContent).not.toContain('That address is already used')
    expect(create().disabled).toBe(false)
    w.unmount()
  })

  it('needs a name of two characters, emits the chosen color and shows a server error', async () => {
    const w = await mountIt({ error: 'Slug is reserved.' })
    await type(body().querySelector('#no-n') as HTMLInputElement, 'K')
    await vi.advanceTimersByTimeAsync(400)
    expect(create().disabled).toBe(true)
    await type(body().querySelector('#no-n') as HTMLInputElement, 'Kilima')
    await vi.advanceTimersByTimeAsync(400)
    ;(body().querySelector('[aria-label="Rose"]') as HTMLButtonElement).click()
    await flushPromises()
    expect(body().textContent).toContain('Slug is reserved.')
    ;(body().querySelector('#new-org-form') as HTMLFormElement).dispatchEvent(new Event('submit', { cancelable: true }))
    expect(w.emitted('create')).toEqual([[{ name: 'Kilima', slug: 'kilima', accent: 'rose' }]])
    w.unmount()
  })

  it('does not submit while the page is creating the organization', async () => {
    const w = await mountIt({ submitting: true })
    await type(body().querySelector('#no-n') as HTMLInputElement, 'Kilima')
    await vi.advanceTimersByTimeAsync(400)
    expect(create().disabled).toBe(true)
    w.unmount()
  })
})

describe('ViewAsDialog (prototype ViewAsDialog)', () => {
  const loaders = (): ViewAsLoaders => ({
    users: vi.fn(async (q: string) => [{ uuid: 'p1', name: 'Neema Kimaro', sub: 'Admin' }, { uuid: 'p2', name: 'Baraka Mushi', sub: 'Editor', locations: [{ value: 'nz', label: 'Northern Zone' }, { value: 'aru', label: 'Arusha Branch' }] }].filter((p) => !q || p.name.toLowerCase().includes(q.toLowerCase()))),
    roles: vi.fn(async () => [{ value: 'sup', label: 'Branch supervisor' }]),
    locations: vi.fn(async () => [{ value: 'aru', label: 'Arusha Branch' }]),
    preview: vi.fn(async () => ({ perms_count: 12, scope_label: 'Kilima Retail', menus: ['Dashboard', 'Forms'] })),
  })
  const mountIt = async (l = loaders()) => {
    const w = mount(ViewAsDialog, { props: { open: true, loaders: l }, attachTo: document.body, global: { plugins: [i18n] } })
    await vi.advanceTimersByTimeAsync(50)
    await flushPromises()
    return { w, l }
  }
  const start = () => byText('Start viewing') as HTMLButtonElement
  const user = (name: string) => [...body().querySelectorAll<HTMLElement>('[role=radio]')].find((r) => r.textContent?.includes(name))!

  it('lists users, keeps Start off until one is picked, then emits the user', async () => {
    const { w } = await mountIt()
    expect(user('Neema Kimaro')).toBeTruthy()
    expect(start().disabled).toBe(true)
    user('Neema Kimaro').click()
    await flushPromises()
    expect(start().disabled).toBe(false)
    start().click()
    expect(w.emitted('start')).toEqual([[{ mode: 'user', user_uuid: 'p1' }]])
    w.unmount()
  })

  it('offers "Start at location" only for a user with more than one, and sends the chosen one', async () => {
    const { w } = await mountIt()
    user('Neema Kimaro').click()
    await flushPromises()
    expect(body().textContent).not.toContain(i18n.global.t('viewAs.dialog.startAt'))
    user('Baraka Mushi').click()
    await flushPromises()
    expect(body().textContent).toContain(i18n.global.t('viewAs.dialog.startAt'))
    start().click()
    expect(w.emitted('start')).toEqual([[{ mode: 'user', user_uuid: 'p2', location_uuid: 'nz' }]])
    w.unmount()
  })

  it('the role tab loads roles and locations once, shows the summary and emits a role preview', async () => {
    const { w, l } = await mountIt()
    ;(byText('A role', '[role=tab]') as HTMLElement).click()
    await vi.advanceTimersByTimeAsync(300)
    await flushPromises()
    expect(l.roles).toHaveBeenCalledTimes(1)
    expect(l.locations).toHaveBeenCalledTimes(1)
    expect(l.preview).toHaveBeenLastCalledWith({ main_role: 'viewer' }, expect.anything())
    expect(body().textContent).toContain('12 permissions')
    expect(body().textContent).toContain('Menu: Dashboard, Forms')
    ;(byText('Preview role') as HTMLButtonElement).click()
    expect(w.emitted('start')).toEqual([[{ mode: 'role', main_role: 'viewer' }]])
    w.unmount()
  })

  it('does not start while a start is already running', async () => {
    const w = mount(ViewAsDialog, { props: { open: true, loaders: loaders(), starting: true }, attachTo: document.body, global: { plugins: [i18n] } })
    await vi.advanceTimersByTimeAsync(50)
    await flushPromises()
    user('Neema Kimaro').click()
    await flushPromises()
    expect(start().disabled).toBe(true)
    w.unmount()
  })
})

describe('NotificationSettingsSheet (prototype NotifPrefsSheet)', () => {
  const mountIt = async (props: Record<string, unknown> = {}) => {
    const w = mount(NotificationSettingsSheet, { props: { open: true, email: 'a@k.example', phone: '+255 700 046 102', hasPush: true, ...props }, attachTo: document.body, global: { plugins: [i18n] } })
    await flushPromises()
    return w
  }
  const sw = (label: string) => body().querySelector(`[role=switch][aria-label="${label}"]`) as HTMLButtonElement | null

  it('In-app has no switch (locked); the others switch locally and report the change', async () => {
    const w = await mountIt()
    expect(sw('In-app')).toBeNull()
    expect(sw('Email')!.getAttribute('aria-checked')).toBe('true')
    sw('Email')!.click()
    await flushPromises()
    expect(sw('Email')!.getAttribute('aria-checked')).toBe('false')
    expect(w.emitted('change')).toEqual([['email', false]])
    w.unmount()
  })

  it('prefs (GET /my-notification-settings) seed the switches', async () => {
    const w = await mountIt({ prefs: { email: false, sms: true, push: false } })
    expect(sw('Email')!.getAttribute('aria-checked')).toBe('false')
    expect(sw('Push')!.getAttribute('aria-checked')).toBe('false')
    expect(sw('SMS (NJIWA)')!.getAttribute('aria-checked')).toBe('true')
    w.unmount()
  })

  it('SMS needs a phone number and Push needs the app', async () => {
    const w = await mountIt({ phone: null, hasPush: false })
    expect(body().textContent).toContain('Add a phone number first')
    expect(sw('SMS (NJIWA)')!.disabled).toBe(true)
    expect(body().textContent).toContain('Install the app to get push')
    w.unmount()
  })
})
