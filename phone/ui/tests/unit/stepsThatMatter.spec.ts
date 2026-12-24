import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

/* Steps that matter on the phone: press and hold, the amount pad, and a swipe that decides. */
const { i18n } = await import('@/app/i18n')
const { answer, ask: askFirst, confirmState } = await import('@/app/lib/confirm')
const Confirm = (await import('@/components/ui/Confirm.vue')).default
const { nextAmount } = await import('@/app/lib/numbers')
const HoldBtn = (await import('@/components/ui/HoldBtn.vue')).default
const AmountPad = (await import('@/components/ui/AmountPad.vue')).default
const AmountField = (await import('@/components/ui/AmountField.vue')).default
const SwipeRow = (await import('@/components/ui/SwipeRow.vue')).default
const global = { plugins: [i18n] }

const pointer = (type: string, x = 0) => Object.defineProperty(new MouseEvent(type, { clientX: x, clientY: 0, button: 0, bubbles: true }), 'pointerId', { value: 1 })

describe('HoldBtn', () => {
  const ask = { title: 'Pay 30,000?', text: 'From the cash drawer.', action: 'Pay' }
  const make = (more = {}) => {
    answer(false)
    const w = mount(HoldBtn, { props: { label: 'Hold to pay 30,000', ask, ...more }, global })
    const b = w.find('button').element
    b.getBoundingClientRect = () => ({ left: 0, right: 100, top: -10, bottom: 10 }) as DOMRect
    const click = () => b.dispatchEvent(new MouseEvent('click', { bubbles: true }))
    const press = (ms: number, x = 0, clicks = true) => {
      b.dispatchEvent(pointer('pointerdown'))
      vi.advanceTimersByTime(ms)
      b.dispatchEvent(pointer('pointerup', x))
      if (clicks) click()
      vi.advanceTimersByTime(200)
    }
    return { w, click, press }
  }
  beforeEach(() => void vi.useFakeTimers())
  afterEach(() => void vi.useRealTimers())

  it('a full hold is done once and asks nothing', () => {
    const { w, press } = make()
    press(900)
    expect([w.emitted('done')?.length, confirmState.open]).toEqual([1, false])
  })

  it.each([['a tap', 40, true], ['letting go early', 600, true], ['letting go early on a phone that sends no click', 600, false]])('%s asks, and only a yes is done', async (_, ms, clicks) => {
    const { w, press } = make()
    press(ms as number, 0, clicks as boolean)
    expect([w.emitted('done'), confirmState.open, confirmState.options?.title]).toEqual([undefined, true, 'Pay 30,000?'])
    answer(false)
    await flushPromises()
    expect(w.emitted('done')).toBeUndefined()
    press(ms as number, 0, clicks as boolean)
    answer(true)
    await flushPromises()
    expect(w.emitted('done')).toHaveLength(1)
  })

  it('a key or a screen reader (a click with no press) asks, also right after sliding off, which does nothing', () => {
    const { w, click, press } = make()
    press(300, 500, false)
    expect([w.emitted('done'), confirmState.open]).toEqual([undefined, false])
    click()
    expect([w.emitted('done'), confirmState.open]).toEqual([undefined, true])
  })

  it('an amount that changes ends the hold and closes the dialog, so the new amount is never confirmed', async () => {
    const { w, click } = make()
    w.find('button').element.dispatchEvent(pointer('pointerdown'))
    vi.advanceTimersByTime(300)
    await w.setProps({ label: 'Hold to pay 3,000' })
    vi.advanceTimersByTime(900)
    expect([w.emitted('done'), confirmState.open]).toEqual([undefined, false])
    w.find('button').element.dispatchEvent(pointer('pointerup'))
    vi.advanceTimersByTime(200)
    click()
    expect(confirmState.open).toBe(true)
    await w.setProps({ ask: { ...ask, title: 'Pay 3,000?' } })
    await flushPromises()
    expect([w.emitted('done'), confirmState.open]).toEqual([undefined, false])
    w.unmount()
  })

  it('disabled, it neither asks nor is done', () => {
    const { w, press } = make({ disabled: true })
    press(1000)
    expect([w.emitted('done'), confirmState.open]).toEqual([undefined, false])
  })
})

describe('the yes-or-no dialog', () => {
  it('takes the focus, keeps Tab inside and gives the focus back; the pad behind it takes no keys', async () => {
    const from = document.body.appendChild(document.createElement('button'))
    from.focus()
    const pad = mount(AmountPad, { props: { modelValue: 12 }, global })
    const w = mount(Confirm, { attachTo: document.body, global: { plugins: [i18n], stubs: { Teleport: true, transition: false } } })
    void askFirst({ title: 'Pay?', text: 'Now.', action: 'Pay' })
    await flushPromises()
    expect(document.activeElement?.getAttribute('role')).toBe('alertdialog')
    const tab = (shiftKey = false) => {
      document.activeElement?.dispatchEvent(new KeyboardEvent('keydown', { key: 'Tab', shiftKey, bubbles: true }))
      return document.activeElement?.textContent?.trim()
    }
    expect([tab(true), tab()]).toEqual(['Pay', 'Keep it']) // back from the dialog to its last button, on from there to its first
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Backspace' }))
    expect(pad.emitted('update:modelValue')).toBeUndefined()
    pad.unmount()
    answer(false)
    await flushPromises()
    expect(document.activeElement).toBe(from)
    w.unmount()
    from.remove()
  })
})

describe('the amount pad', () => {
  it('appends digits and 000, deletes the last one, drops a leading zero, keeps whole amounts and twelve digits', () => {
    expect([nextAmount(0, '0'), nextAmount(0, '5'), nextAmount(12, '000'), nextAmount(12000, 'del'), nextAmount(7, 'del'), nextAmount(null, '000')]).toEqual([0, 5, 12000, 1200, 0, 0])
    expect(nextAmount(999_999_999_999, '9')).toBe(999_999_999_999)
    expect(nextAmount(12.5, '3')).toBe(123)
  })

  it('types on its keys and a keyboard, and says so above max', async () => {
    const w = mount(AmountPad, { props: { modelValue: 12, max: 1000, 'onUpdate:modelValue': (v: number) => w.setProps({ modelValue: v }) }, attachTo: document.body, global })
    await w.find('[aria-label="000"]').trigger('click')
    expect(w.emitted('update:modelValue')?.at(-1)).toEqual([12000])
    expect(w.find('[data-testid="amount-pad-over"]').exists()).toBe(true)
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Backspace' }))
    await w.vm.$nextTick()
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Backspace' }))
    await w.vm.$nextTick()
    expect(w.emitted('update:modelValue')?.at(-1)).toEqual([120])
    expect(w.find('[data-testid="amount-pad-over"]').exists()).toBe(false)
    w.unmount()
  })

  it('a form field opens the pad and takes the amount only on Use this amount, never above max', async () => {
    const w = mount(AmountField, { props: { modelValue: 0, label: 'Amount', max: 5000, 'onUpdate:modelValue': (v: number) => w.setProps({ modelValue: v }) }, global: { plugins: [i18n], stubs: { Teleport: true } } })
    await w.find('button').trigger('click')
    await w.find('[aria-label="5"]').trigger('click')
    await w.find('[aria-label="000"]').trigger('click')
    expect(w.emitted('update:modelValue')).toBeUndefined()
    await w.find('[data-testid="amount-use"]').trigger('click')
    expect(w.emitted('update:modelValue')).toEqual([[5000]])
    expect(w.find('button').text()).toContain('5,000')
    await w.find('button').trigger('click')
    await w.find('[aria-label="0"]').trigger('click')
    expect(w.find('[data-testid="amount-use"]').attributes('disabled')).toBeDefined()
  })
})

describe('a swipe that decides', () => {
  const swipe = (w: ReturnType<typeof mount>, to: number) => {
    const row = w.find('.bg-background').element
    for (const [t, x] of [['pointerdown', 0], ['pointermove', to / 6], ['pointermove', to], ['pointerup', to]] as const) row.dispatchEvent(pointer(t, x))
  }
  it('a decision side only asks for its sheet; an action side runs', () => {
    vi.useFakeTimers()
    const w = mount(SwipeRow, { props: { left: { label: 'Approve', icon: 'Check', tone: 'success', decides: true }, right: { label: 'Archive', icon: 'Archive' } }, slots: { default: '<div>row</div>' }, global })
    swipe(w, 120)
    vi.advanceTimersByTime(200)
    expect([w.emitted('decide'), w.emitted('swipe')]).toEqual([[['left']], undefined])
    swipe(w, -120)
    vi.advanceTimersByTime(200)
    expect([w.emitted('decide')?.length, w.emitted('swipe')]).toEqual([1, [['right']]])
    swipe(w, 60)
    vi.advanceTimersByTime(200)
    expect([w.emitted('decide')?.length, w.emitted('swipe')?.length]).toEqual([1, 1])
    vi.useRealTimers()
  })
})
