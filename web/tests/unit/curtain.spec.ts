import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { curtain, CURTAIN_CLOSE_MS, CURTAIN_OPEN_MS, CURTAIN_SETTLE_MS, resetCurtain } from '@/app/composables/useCurtain'
import { arriveAtPage, pageVeil, VEIL_AFTER_MS } from '@/app/composables/usePageVeil'
import { installCurtain } from '@/app/router/curtain'

function motion(reduce: boolean) {
  Object.defineProperty(window, 'matchMedia', { configurable: true, value: () => ({ matches: reduce, addEventListener: () => {}, removeEventListener: () => {} }) })
}

beforeEach(() => {
  vi.useFakeTimers()
  motion(false)
  window.scrollTo = vi.fn() as unknown as typeof window.scrollTo
  resetCurtain('idle')
})
afterEach(() => vi.useRealTimers())

describe('when the curtain plays', () => {
  it('the router closes the curtain before the page changes and opens it after', async () => {
    const r = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/a', component: { render: () => null } },
        { path: '/b', component: { render: () => null }, meta: { label: 'curtain.pages.dashboard' } },
      ],
    })
    installCurtain(r)
    await r.push('/a') // first navigation: no curtain
    expect(curtain.state).toBe('idle')
    resetCurtain('idle')
    const nav = r.push('/b')
    await vi.advanceTimersByTimeAsync(10)
    expect(curtain.state).toBe('closing')
    await vi.advanceTimersByTimeAsync(CURTAIN_CLOSE_MS)
    await nav
    expect(r.currentRoute.value.path).toBe('/b')
    await vi.advanceTimersByTimeAsync(CURTAIN_SETTLE_MS)
    expect(curtain.state).toBe('opening')
    await vi.advanceTimersByTimeAsync(CURTAIN_OPEN_MS)
    expect(curtain.state).toBe('idle')
  })

  it('between two pages of an organization nothing waits, and only a slow page is veiled', async () => {
    arriveAtPage(false)
    let slow!: (c: object) => void
    const r = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/acme/orders', component: { render: () => null }, meta: { org: true } },
        { path: '/acme/items', component: { render: () => null }, meta: { org: true } },
        { path: '/acme/reports', component: () => new Promise<object>((ok) => (slow = ok)), meta: { org: true, label: 'curtain.pages.dashboard' } },
        { path: '/login', component: { render: () => null }, meta: { area: 'auth' } },
      ],
    })
    installCurtain(r)
    await r.push('/acme/orders')
    const before = pageVeil.arrived
    await r.push('/acme/items') // no timer runs: it is there at once
    expect([r.currentRoute.value.path, curtain.state, pageVeil.on, pageVeil.arrived - before]).toEqual(['/acme/items', 'idle', false, 1])

    const nav = r.push('/acme/reports')
    await vi.advanceTimersByTimeAsync(VEIL_AFTER_MS + 10)
    expect([pageVeil.on, pageVeil.label, r.currentRoute.value.path]).toEqual([true, 'curtain.pages.dashboard', '/acme/items'])
    void r.push('/acme/orders') // changed their mind: the menu works under the veil
    await vi.advanceTimersByTimeAsync(10)
    slow({ render: () => null })
    await nav
    expect([r.currentRoute.value.path, pageVeil.on]).toEqual(['/acme/orders', false])

    void r.push('/login') // out of the app: everything changes, so the curtain
    await vi.advanceTimersByTimeAsync(10)
    expect([curtain.state, pageVeil.on]).toEqual(['closing', false])
  })
})

describe('a page left for another, then a tab opened instead', () => {
  it('takes the veil away: the page the user stays on can be used', async () => {
    let ready = () => {}
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/:org/tasks', component: { template: '<p/>' }, meta: { org: true } },
        { path: '/:org/users', component: () => new Promise<{ template: string }>((done) => (ready = () => done({ template: '<p/>' }))), meta: { org: true } },
      ],
    })
    installCurtain(router)
    await router.push('/kilima/tasks')
    void router.push('/kilima/users')
    await vi.advanceTimersByTimeAsync(50)
    await router.replace('/kilima/tasks?tab=history')
    ready()
    await vi.advanceTimersByTimeAsync(500)
    expect(router.currentRoute.value.fullPath).toBe('/kilima/tasks?tab=history')
    expect(pageVeil.on).toBe(false)
  })
})
