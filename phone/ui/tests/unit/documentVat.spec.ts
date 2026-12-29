import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createI18n } from 'vue-i18n'
import { messages } from '../../src/app/i18n'

/*
 * A document's VAT on a phone, as the web's DocLines and the server's LineMaths have it: VAT beside
 * the amount shows each line's amount before VAT with its own VAT, rounded per line, so the columns add up to the totals
 * the server works out; a business without VAT shows no VAT and saves its lines with VAT 0.
 */
const products = [{ id: 1, uuid: 'p-1', name: 'Printer paper', price: 1000 }]
vi.mock('@/app/data', async (orig) => {
  const real = await orig<typeof import('@/app/data')>()
  return { ...real, data: { ...real.data, list: async () => ({ data: products, meta: { total: 1 } }) } }
})
const { default: LinesField } = await import('../../src/components/app/documents/LinesField.vue')
const { default: LinesCard } = await import('../../src/components/app/documents/LinesCard.vue')
const { documentTop, linesTotals } = await import('../../src/components/app/documents/lines')

const i18n = createI18n({ legacy: false, locale: 'en', messages })
const t = i18n.global.t as (key: string) => string
const layers = () => {
  if (document.getElementById('phone-layers')) return
  const el = document.createElement('div')
  el.id = 'phone-layers'
  document.body.appendChild(el)
}
const button = (text: string) => [...document.querySelectorAll('button')].find((b) => b.textContent?.includes(text))!
const sheets = () => [...document.querySelectorAll('[role=dialog]')].map((s) => s.textContent ?? '').join(' ')
afterEach(() => {
  document.body.innerHTML = ''
})

/** Three lines whose VAT rounds differently per line: the server's LineMaths gives 26.76, 4.83, 31.59 with VAT beside. */
const cents = [
  { item_id: 1, qty: 1, price: 10.03, vat: 18 },
  { item_id: 1, qty: 1, price: 10.03, vat: 18 },
  { item_id: 2, qty: 3, price: 2.35, disc: 5, vat: null },
]

describe('a quote with VAT beside the amount', () => {
  it('its totals are what the server computes: each line rounded first, so the VAT column adds up', () => {
    expect(linesTotals(cents, false, 'beside')).toEqual({ qty: 5, net: 26.76, tax: 4.83, total: 31.59 })
    expect(linesTotals(cents)).toEqual({ qty: 5, net: 26.76, tax: 4.82, total: 31.57 }) // added on top, rounded once
    // a discount of money, as the server works it out: (2 × 27,500 − 5,000) + 18%
    expect(linesTotals([{ qty: 2, price: 27500, disc: 5000, vat: 18 }], false, '', true).total).toBe(59000)
    expect(documentTop(t, { lines: cents }, { vatBeside: true })).toEqual({ label: 'Total', amount: '31.59' })
  })

  it('made on the phone: the quantity sheet and the lines show each amount before VAT and its VAT', async () => {
    layers()
    const w = mount(LinesField, { props: { modelValue: [], itemModule: 'Products', itemPrice: 'price', label: 'Lines', vatBeside: true, 'onUpdate:modelValue': (v: unknown) => w.setProps({ modelValue: v as never }) }, global: { plugins: [i18n] }, attachTo: document.body })
    await flushPromises()
    button('Add lines').click()
    await flushPromises()
    ;(document.querySelector('[data-testid=catalog-item]') as HTMLElement).click()
    await flushPromises()
    const qty = document.querySelector<HTMLInputElement>('input[inputmode=numeric]')!
    qty.value = '2'
    qty.dispatchEvent(new Event('input'))
    await flushPromises()
    const beside = document.querySelector('[data-vat-beside]')!.textContent!
    expect(beside).toContain('Before VAT 2,000')
    expect(beside).toContain('VAT 18% · 360')
    button('Add ·').click()
    await flushPromises()
    expect(w.text()).toContain('2,360') // the field's total, with VAT
    button('1 line').click() // the lines bar opens the lines
    await flushPromises()
    const lines = sheets()
    expect(lines).toContain('VAT 18% · 360')
    expect(lines).toContain('Total before VAT2,000')
    expect(lines).toContain('VAT360')
    expect(lines).toContain('Total2,360')
    w.unmount()
  })

  it('on its record page: amounts and their VAT, then total before VAT, VAT, total', () => {
    const saved = [
      { item_id: 1, qty: 2, price: 1000, vat: 18, item: { name: 'Printer paper' } },
      { item_id: 2, qty: 1, price: 250, vat: null, item: { name: 'Toner' } },
    ]
    const w = mount(LinesCard, { props: { lines: saved, vatBeside: true }, global: { plugins: [i18n] } })
    expect(w.findAll('[data-line-amount]').map((x) => x.text())).toEqual(['2,000', '250'])
    expect(w.findAll('[data-line-vat]').map((x) => x.text())).toEqual(['VAT 18% · 360', 'VAT 18% · 45'])
    expect(w.find('[data-lines-totals]').text()).toBe('Total before VAT2,250VAT405Total2,655')
  })
})

describe('a document with no VAT', () => {
  it('shows no VAT while its lines are added, and saves them with VAT 0', async () => {
    layers()
    let value: Record<string, unknown>[] = []
    const w = mount(LinesField, { props: { modelValue: [], itemModule: 'Products', itemPrice: 'price', label: 'Lines', noVat: true, 'onUpdate:modelValue': (v: unknown) => ((value = v as never), w.setProps({ modelValue: v as never })) }, global: { plugins: [i18n] }, attachTo: document.body })
    await flushPromises()
    button('Add lines').click()
    await flushPromises()
    ;(document.querySelector('[data-testid=catalog-item]') as HTMLElement).click()
    await flushPromises()
    expect(sheets()).not.toContain('VAT')
    button('Add ·').click()
    await flushPromises()
    expect(value).toEqual([expect.objectContaining({ item_id: 1, qty: 1, price: 1000, vat: 0 })])
    expect(w.text()).toContain('1,000') // no 18% on top
    button('1 line').click()
    await flushPromises()
    expect(sheets()).not.toContain('VAT')
    expect(sheets()).toContain('Total1,000')
    w.unmount()
  })

  it('a document whose lines came with VAT shows none on its record page', () => {
    const w = mount(LinesCard, { props: { lines: [{ item_id: 1, qty: 2, price: 1000, vat: 18, item: { name: 'Printer paper' } }], noVat: true }, global: { plugins: [i18n] } })
    expect(w.text()).not.toContain('VAT')
    expect(w.find('[data-testid=lines-total]').text()).toBe('2,000')
    expect(documentTop(t, { lines: [{ item_id: 1, qty: 2, price: 1000, vat: 18 }] }, { noVat: true, pricesIncludeVat: true })).toEqual({ label: 'Total', amount: '2,000' })
  })
})

describe('a document made on the web, changed on the phone', () => {
  it('a line keeps its own VAT rate and discount when its quantity changes', async () => {
    // found adding the VAT modes: the phone sent the line back without them, so an exempt line came back at 18%
    layers()
    let value: Record<string, unknown>[] = []
    const exempt = { uuid: 'l-1', item_id: 1, qty: 1, price: 1000, disc: 10, vat: 0, item: { name: 'Printer paper' } }
    const w = mount(LinesField, { props: { modelValue: [exempt], itemModule: 'Products', itemPrice: 'price', label: 'Lines', 'onUpdate:modelValue': (v: unknown) => ((value = v as never), w.setProps({ modelValue: v as never })) }, global: { plugins: [i18n] }, attachTo: document.body })
    await flushPromises()
    button('Change the lines').click()
    await flushPromises()
    ;(document.querySelector('[data-testid=catalog-item]') as HTMLElement).click()
    await flushPromises()
    const qty = document.querySelector<HTMLInputElement>('input[inputmode=numeric]')!
    qty.value = '3'
    qty.dispatchEvent(new Event('input'))
    await flushPromises()
    button('Update').click()
    await flushPromises()
    expect(value).toEqual([expect.objectContaining({ uuid: 'l-1', qty: 3, price: 1000, disc: 10, vat: 0 })])
    expect(linesTotals(value as never).total).toBe(2700)
    w.unmount()
  })
})
