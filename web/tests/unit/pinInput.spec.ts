import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import PinInput from '@/components/app/pin-input/PinInput.vue'
import { i18n } from '@/app/i18n'

const mountPin = (props = {}) => mount(PinInput, { props, global: { plugins: [i18n] }, attachTo: document.body })

function paste(el: Element, text: string) {
  const ev = new Event('paste', { bubbles: true, cancelable: true })
  Object.defineProperty(ev, 'clipboardData', { value: { getData: () => text } })
  el.dispatchEvent(ev)
  return ev
}

describe('PinInput', () => {
  it('fills every box from a paste and auto-submits', async () => {
    const w = mountPin()
    const ev = paste(w.findAll('input')[2].element, ' 12 34-56 ')
    await w.vm.$nextTick()
    expect(ev.defaultPrevented).toBe(true)
    expect(w.findAll('input').map((i) => (i.element as HTMLInputElement).value)).toEqual(['1', '2', '3', '4', '5', '6'])
    expect(w.emitted('update:modelValue')?.at(-1)).toEqual(['123456'])
    expect(w.emitted('complete')).toEqual([['123456']])
    w.unmount()
  })

  it('advances on each digit, ignores letters and goes back on Backspace', async () => {
    const w = mountPin({ length: 4 })
    const inputs = w.findAll('input')
    expect(inputs).toHaveLength(4)
    expect(inputs[0].attributes('inputmode')).toBe('numeric')
    await inputs[0].setValue('7')
    await w.vm.$nextTick()
    expect(document.activeElement).toBe(inputs[1].element)
    await inputs[1].setValue('x')
    expect((inputs[1].element as HTMLInputElement).value).toBe('')
    await inputs[1].trigger('keydown', { key: 'Backspace' })
    await w.vm.$nextTick()
    expect(document.activeElement).toBe(inputs[0].element)
    expect(w.emitted('update:modelValue')?.at(-1)).toEqual([''])
    expect(w.emitted('complete')).toBeUndefined()
    w.unmount()
  })

  it('accepts one-time-code autofill into the first box', async () => {
    const w = mountPin()
    await w.findAll('input')[0].setValue('654321')
    expect(w.emitted('complete')).toEqual([['654321']])
    w.unmount()
  })
})
