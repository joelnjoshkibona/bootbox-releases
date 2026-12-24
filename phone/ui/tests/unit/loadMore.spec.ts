import { afterEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

vi.mock('vue-i18n', () => ({ useI18n: () => ({ t: (k: string) => k }) }))

import LoadMore from '@/components/ui/LoadMore.vue'

/** A stand-in IntersectionObserver the test drives: `fire(true)` says the end came within reach. */
let fire: (near: boolean) => void = () => undefined
const observed: Element[] = []
class FakeIO {
  constructor(cb: (e: { isIntersecting: boolean }[]) => void) {
    fire = (near) => cb([{ isIntersecting: near }])
  }
  observe(el: Element) {
    observed.push(el)
  }
  disconnect() {}
}

describe('LoadMore: a list keeps going by itself', () => {
  afterEach(() => {
    observed.length = 0
    vi.unstubAllGlobals()
  })

  it('watches one element for the whole list, loads when in reach, and again after each page while still in reach', async () => {
    vi.stubGlobal('IntersectionObserver', FakeIO)
    const w = mount(LoadMore, { props: { show: false, loading: true } })
    fire(true)
    expect(w.emitted('more')).toBeUndefined() // still loading the first page

    await w.setProps({ show: true, loading: false })
    await flushPromises()
    expect(w.emitted('more')).toHaveLength(1)
    expect(observed).toHaveLength(1)
    expect(observed[0]).toBe(w.element) // the same element the button now sits in

    // the page arrived and the end is still on screen: the next one, without a tap
    await w.setProps({ loading: true })
    await w.setProps({ loading: false })
    await flushPromises()
    expect(w.emitted('more')).toHaveLength(2)

    // the last page: nothing more
    await w.setProps({ loading: true })
    await w.setProps({ loading: false, show: false })
    await flushPromises()
    expect(w.emitted('more')).toHaveLength(2)
  })

  it('stops asking by itself after a failed page; the button still works', async () => {
    vi.stubGlobal('IntersectionObserver', FakeIO)
    const w = mount(LoadMore, { props: { show: true, loading: false, auto: false } })
    fire(true)
    await flushPromises()
    expect(w.emitted('more')).toBeUndefined()
    await w.find('button').trigger('click')
    expect(w.emitted('more')).toHaveLength(1)
  })
})
