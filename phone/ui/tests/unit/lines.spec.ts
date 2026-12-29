import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import { messages } from '../../src/app/i18n'
import QtySheet from '../../src/components/app/documents/QtySheet.vue'
import { lineLimit, useLines, vatInside, type CatalogItem } from '../../src/components/app/documents/lines'

/** A document with lines, on a phone: the quantity sheet never adds past the stock or the money ceiling, and says which stopped it. */
const paper: CatalogItem = { id: 'u', name: 'Printer paper', price: 1000, stock: 30 }

describe('line limits', () => {
  it('caps at the stock when the kind limits by stock', () => {
    expect(lineLimit({ item: paper, maxBy: 'stock' })).toEqual({ max: 30, reason: 'stock' })
    expect(lineLimit({ item: paper })).toEqual({ max: Infinity, reason: null })
  })
  it('caps at what is left of a money ceiling, less the other lines', () => {
    expect(lineLimit({ item: paper, room: 12_500 })).toEqual({ max: 12, reason: 'room' })
    expect(lineLimit({ item: paper, room: 12_500, otherLinesTotal: 5_000 })).toEqual({ max: 7, reason: 'room' })
    // the tighter of the two wins
    expect(lineLimit({ item: paper, maxBy: 'stock', room: 100_000 })).toEqual({ max: 30, reason: 'stock' })
  })
  it('the same item never gets a second line; 0 removes it', () => {
    const c = useLines()
    c.set('u', 3, 1000)
    c.set('u', 5, 1000)
    expect(c.state.lines).toEqual([{ id: 'u', qty: 5, price: 1000 }])
    expect(c.total.value).toBe(5000)
    c.set('u', 0)
    expect(c.state.lines).toEqual([])
  })
})

describe('the quantity sheet', () => {
  const i18n = createI18n({ legacy: false, locale: 'en', messages })
  const host = () => {
    const el = document.createElement('div')
    el.id = 'phone-layers'
    document.body.appendChild(el)
  }

  it('refuses a quantity over the stock and names the limit', async () => {
    host()
    const lines = useLines()
    const w = mount(QtySheet, { props: { open: true, item: paper, lines, maxBy: 'stock' }, global: { plugins: [i18n] }, attachTo: document.body })
    const input = document.querySelector<HTMLInputElement>('input[inputmode=numeric]')!
    input.value = '45'
    input.dispatchEvent(new Event('input'))
    await w.vm.$nextTick()
    expect(document.body.textContent).toContain('Only 30 in stock.')
    const add = [...document.querySelectorAll('button')].find((b) => b.textContent?.includes('Add'))!
    expect(add.disabled).toBe(true)
    input.value = '30'
    input.dispatchEvent(new Event('input'))
    await w.vm.$nextTick()
    add.click()
    expect(lines.qty('u')).toBe(30)
    w.unmount()
  })

  it('takes the line\'s price when the item has none, as the web\'s line form does', async () => {
    // found rebuilding the V1 demo: a document made on the phone had lines with no amount
    host()
    const lines = useLines()
    const labor: CatalogItem = { id: 't', name: 'Labor' }
    const w = mount(QtySheet, { props: { open: true, item: labor, lines }, global: { plugins: [i18n] }, attachTo: document.body })
    const price = document.querySelector<HTMLInputElement>('[data-testid=line-price]')!
    const add = () => [...document.querySelectorAll('button')].find((b) => b.textContent?.includes('Add'))!
    expect(add().textContent).toContain('Add · 0') // empty: at 0, as before (a free item)
    price.value = '15,000'
    price.dispatchEvent(new Event('input'))
    await w.vm.$nextTick()
    expect(add().textContent).toContain('15,000')
    add().click()
    expect(lines.price('t')).toBe(15_000)
    expect(lines.total.value).toBe(15_000)
    w.unmount()
  })

  it('stops at the money ceiling', async () => {
    host()
    const lines = useLines()
    const w = mount(QtySheet, { props: { open: true, item: paper, lines, room: 4_500 }, global: { plugins: [i18n] }, attachTo: document.body })
    const input = document.querySelector<HTMLInputElement>('input[inputmode=numeric]')!
    input.value = '6'
    input.dispatchEvent(new Event('input'))
    await w.vm.$nextTick()
    expect(document.body.textContent).toContain('Only 4 fit in what is left of the limit.')
    w.unmount()
  })
})

describe('prices including VAT', () => {
  const i18n = createI18n({ legacy: false, locale: 'en', messages })
  it('the VAT inside a total is total × rate / (100 + rate), to 2 decimals', () => {
    expect(vatInside(162_545, 18)).toBe(24_795)
    expect(vatInside(10.05, 18)).toBe(1.53)
    const lines = useLines([{ id: 'a', qty: 4, price: 14_750 }, { id: 'b', qty: 10, price: 5_310 }])
    expect(lines.vatIn(18)).toBe(9_000 + 8_100)
  })
  it('the quantity sheet shows the excl. figure and the VAT inside', async () => {
    const lamp: CatalogItem = { id: 's', name: 'Desk lamp', price: 11_800, stock: 9 }
    const w = mount(QtySheet, { props: { open: true, item: lamp, lines: useLines(), pricesIncludeVat: true }, global: { plugins: [i18n] }, attachTo: document.body })
    await w.vm.$nextTick()
    const vat = document.querySelector('[data-vat-inside]')!.textContent!
    expect(vat).toContain('Excl. VAT 10,000')
    expect(vat).toContain('VAT 1,800 inside')
    w.unmount()
  })
})

describe('typing a quantity', () => {
  const i18n = createI18n({ legacy: false, locale: 'en', messages })
  async function typed(item: CatalogItem, keys: string) {
    const lines = useLines()
    const w = mount(QtySheet, { props: { open: true, item, lines }, global: { plugins: [i18n] }, attachTo: document.body })
    await w.vm.$nextTick()
    const field = document.querySelector('input[aria-label="Quantity"]') as HTMLInputElement
    field.value = ''
    for (const k of keys) {
      field.value += k
      field.dispatchEvent(new Event('input'))
      await w.vm.$nextTick()
    }
    const shown = field.value
    ;[...document.querySelectorAll('button')].find((b) => b.textContent?.trim().startsWith('Add'))!.click()
    w.unmount()
    return [lines.qty(item.id), shown]
  }
  it('2.5 is 2.5 for an item sold in parts and 2 for a whole one, never 25', async () => {
    expect(await typed({ id: 'r', name: 'Rice, loose', price: 3_000, parts: true }, '2.5')).toEqual([2.5, '2.5'])
    expect((await typed({ id: 's', name: 'Desk lamp', price: 3_000 }, '2.5'))[0]).toBe(2)
  })
  it('thousands show their commas and are kept as the number', async () => {
    expect(await typed({ id: 's', name: 'Desk lamp', price: 10 }, '12500')).toEqual([12_500, '12,500'])
  })
})
