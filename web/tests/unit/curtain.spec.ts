import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { curtain, CURTAIN_CLOSE_MS, CURTAIN_OPEN_MS, CURTAIN_SETTLE_MS, resetCurtain } from '@/app/composables/useCurtain'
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
})
