import { flushPromises, mount } from '@vue/test-utils'
import { defineComponent, h, shallowRef } from 'vue'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { i18n } from '@/app/i18n'
import { DocLines, fifoLots, lineCalc, linesTotals, lotState, r2, type DocLine } from '@/components/app/doc-lines'
import { DropdownMenu } from '@/components/ui/dropdown-menu'

const toastSpy = vi.hoisted(() => vi.fn())
vi.mock('@/components/app/toast', () => ({ toast: toastSpy }))

const global = { plugins: [i18n] }
const ITEMS: Record<string, { name: string; sku: string; unit: string }> = {
  a: { name: 'Printer paper A4', sku: 'PAP-A4', unit: 'ream' },
  b: { name: 'Toner, black', sku: 'TON-BLK', unit: 'pc' },
}
const itemOf = (id: string | number) => ITEMS[String(id)] ?? { name: String(id), sku: '', unit: '' }
const LINES: DocLine[] = [
  { id: 'l1', item: 'a', qty: 4, price: 12500, list: 'Standard prices', disc: 0, vat: 18 },
  { id: 'l2', item: 'b', qty: 1, price: 145000, list: 'Standard prices', disc: 5, vat: 18 },
]
const body = () => document.body
const button = (text: string) => [...body().querySelectorAll('button')].find((b) => b.textContent?.trim() === text) as HTMLButtonElement | undefined

afterEach(() => {
  document.body.innerHTML = ''
  toastSpy.mockClear()
})

function typeIn(selector: string, value: string) {
  const el = document.body.querySelector(selector) as HTMLInputElement
  el.value = value
  el.dispatchEvent(new Event('input'))
}

describe('document lines maths', () => {
  it('a line: quantity × price, less the discount %, plus VAT on the net', () => {
    expect(lineCalc({ qty: 2, price: 1000, disc: 10, vat: 18 })).toEqual({ qty: 2, price: 1000, unitNet: 1000, disc: 200, net: 1800, tax: 324, total: 2124 })
    expect(lineCalc({ qty: 1, price: 100, disc: 0, vat: null }).tax).toBe(18) // no rate: the default VAT
    const T = linesTotals(LINES)
    expect([T.lines, T.qty, Math.round(T.net), Math.round(T.total)]).toEqual([2, 5, 187750, 221545])
  })

  it('lots: oldest first fills the need; picked state', () => {
    const lots = [
      { id: 'y', code: 'L-2', qty: 60, at: '2026-09-15' },
      { id: 'x', code: 'L-1', qty: 40, at: '2026-08-04' },
    ]
    expect(fifoLots(lots, 50)).toEqual([{ lot: 'x', qty: 40 }, { lot: 'y', qty: 10 }])
    expect(lotState({ qty: 50, lots: [{ lot: 'x', qty: 40 }, { lot: 'y', qty: 10 }] })).toBe('ok')
    expect(lotState({ qty: 50, lots: [{ lot: 'x', qty: 40 }] })).toBe('short')
    expect(lotState({ qty: 5, lots: [{ lot: 'x', qty: 6 }] })).toBe('over')
  })
})

describe('VAT beside the amount, and a business without VAT', () => {
  it('beside: amount before VAT and its VAT, each rounded per line, add up to the totals', () => {
    const three = [1, 2, 3].map((id) => ({ id: `t${id}`, item: 'a', qty: 1, price: 33.35, disc: 5, vat: 18 }))
    expect(lineCalc(three[0], false, 'beside')).toMatchObject({ net: 31.68, tax: 5.7, total: 37.38 })
    expect(linesTotals(three, false, 'beside')).toMatchObject({ net: 95.04, tax: 17.1, total: 112.14 }) // as the server (DocumentLineMathsTest)

    const w = mount(DocLines, { props: { modelValue: LINES, kind: 'sale', readonly: true, vatBeside: true, itemOf }, global, attachTo: document.body })
    const text = w.text()
    for (const part of ['Before discount', 'Total before VAT', '187,750', '33,795', '221,545']) expect(text).toContain(part)
    expect(text).not.toContain('59,000') // no line shows its price with VAT in it
    w.unmount()
  })

  it('none: the word VAT is nowhere, and the total is the amount', () => {
    expect(linesTotals(LINES, true, 'none')).toMatchObject({ net: 187750, tax: 0, total: 187750 })
    const w = mount(DocLines, { props: { modelValue: LINES, kind: 'sale', readonly: true, noVat: true, itemOf }, global, attachTo: document.body })
    expect(w.text()).not.toContain('VAT')
    expect(w.text()).toContain('187,750')
    w.unmount()
  })

  it('a unit reads as its quantity does', () => {
    const w = mount(DocLines, { props: { modelValue: [{ ...LINES[0], qty: 1 }, { ...LINES[1], qty: 12 }], kind: 'stock', readonly: true, itemOf: () => ({ name: 'Support', unit: 'month', units: 'months' }) }, global, attachTo: document.body })
    expect(w.text()).toMatch(/1\s*month(?!s)/)
    expect(w.text()).toMatch(/12\s*months/)
    w.unmount()
  })
})

describe('prices including VAT', () => {
  /* the kit's worked priced document: prices with VAT 18% inside */
  const PRICED_INCL: DocLine[] = [
    { id: 'i1', item: 'a', qty: 4, price: 14750, disc: 0, vat: 18 },
    { id: 'i2', item: 'b', qty: 1, price: 171100, disc: 5, vat: 18 },
    { id: 'i3', item: 'a', qty: 10, price: 5310, disc: 0, vat: 18 },
  ]

  it('takes the VAT out of each line: 162,545 incl. at 18% has 24,795 inside', () => {
    const c = lineCalc(PRICED_INCL[1]!, true)
    expect([c.total, c.tax, c.net, c.disc, c.unitNet]).toEqual([162545, 24795, 137750, 8555, 145000])
  })

  it('totals read subtotal excl. VAT + VAT = total incl. VAT: 232,750 + 41,895 = 274,645', () => {
    const t = linesTotals(PRICED_INCL, true)
    expect([t.net, t.tax, t.total]).toEqual([232750, 41895, 274645])
  })

  it('rounds each figure to 2 decimals, half away from zero, and leaves the default unchanged', () => {
    expect(r2(0.025)).toBe(0.03)
    expect(r2(-0.025)).toBe(-0.03)
    expect(lineCalc({ qty: 1, price: 10.05, vat: 18 }, true)).toMatchObject({ net: 8.52, tax: 1.53, total: 10.05 })
    expect(lineCalc({ qty: 1, price: 100, vat: 18 })).toMatchObject({ net: 100, tax: 18, total: 118, unitNet: 100 })
  })

  it('DocLines shows Excl. VAT and Incl. VAT columns and the inclusive totals', async () => {
    Object.defineProperty(HTMLElement.prototype, 'clientWidth', { configurable: true, get: () => 1100 })
    const w = mount(DocLines, { props: { modelValue: PRICED_INCL, itemOf, currency: 'TZS', pricesIncludeVat: true }, attachTo: body(), global })
    await flushPromises()
    const totals = w.find('[data-doclines-totals]').text()
    expect(totals).toContain('Subtotal excl. VAT')
    expect(totals).toContain('Total incl. VAT')
    expect(totals).toContain('41,895')
    // The inclusive price and its excl. figure, both in the quantity × price cell
    expect(w.findAll('[data-line]')[0].text()).toMatch(/× 14,750\s*incl\. VAT/)
    expect(w.findAll('[data-line]')[0].text()).toContain('12,500 excl. VAT')
    w.unmount()
    // @ts-expect-error restore the default
    delete HTMLElement.prototype.clientWidth
  })
})

describe('DocLines', () => {
  it('read-only: View only, no Add', () => {
    const w = mount(DocLines, { props: { modelValue: LINES, itemOf, readonly: true }, attachTo: body(), global })
    expect(w.find('[aria-label="Line 1 actions"]').exists()).toBe(false)
    expect(w.find('[data-doclines-add]').exists()).toBe(false)
    expect(w.find('[aria-label^="View line 1"]').exists()).toBe(true) // the row itself opens the line
    w.unmount()
  })

  it('the row opens View; Edit saves the line in its modal', async () => {
    const w = mount(DocLines, { props: { modelValue: LINES, itemOf }, attachTo: body(), global })
    await w.find('[data-line] button').trigger('click')
    await flushPromises()
    expect(body().querySelector('[data-doclines-modal]')?.textContent).toContain('Line total')
    button('Edit')!.click()
    await flushPromises()
    const qty = body().querySelector('#dl-qty') as HTMLInputElement
    qty.value = '6'
    qty.dispatchEvent(new Event('input'))
    await flushPromises()
    ;(body().querySelector('#doclines-form') as HTMLFormElement).requestSubmit()
    await flushPromises()
    const saved = w.emitted('update:modelValue')![0][0] as DocLine[]
    expect(saved[0].qty).toBe(6)
    expect(saved[1]).toEqual(LINES[1])
    expect(toastSpy).toHaveBeenCalledWith('Line updated', 'Printer paper A4', 'Pencil')
    w.unmount()
  })

  it('Delete asks once (no YES gate) and drops the line', async () => {
    const w = mount(DocLines, { props: { modelValue: LINES, itemOf }, attachTo: body(), global })
    w.findAllComponents(DropdownMenu)[1].vm.$emit('select', { id: 'delete' })
    await flushPromises()
    expect(body().textContent).toContain('Delete line 2?')
    expect(body().querySelector('[data-doclines-modal]')).toBeNull()
    expect([...body().querySelectorAll('input')].some((i) => i.placeholder === 'YES')).toBe(false)
    button('Delete line')!.click()
    await flushPromises()
    expect((w.emitted('update:modelValue')![0][0] as DocLine[]).map((l) => l.id)).toEqual(['l1'])
    w.unmount()
  })

  it('an edit and a delete reach a document that keeps its lines in a shallowRef', async () => {
    const lines = shallowRef<DocLine[]>(LINES)
    const Page = defineComponent(() => () => h(DocLines, { modelValue: lines.value, 'onUpdate:modelValue': (v: DocLine[]) => (lines.value = v), itemOf }))
    const w = mount(Page, { attachTo: body(), global })
    await w.find('[data-line] button').trigger('click')
    await flushPromises()
    button('Edit')!.click()
    await flushPromises()
    const qty = body().querySelector('#dl-qty') as HTMLInputElement
    qty.value = '6'
    qty.dispatchEvent(new Event('input'))
    ;(body().querySelector('#doclines-form') as HTMLFormElement).requestSubmit()
    await flushPromises()
    expect(lines.value.map((l) => l.qty)).toEqual([6, 1])
    w.findAllComponents(DropdownMenu)[1].vm.$emit('select', { id: 'delete' })
    await flushPromises()
    button('Delete line')!.click()
    await flushPromises()
    expect(lines.value.map((l) => l.id)).toEqual(['l1'])
    w.unmount()
  })

  it('a quantity and a price typed with commas are saved as the numbers they are', async () => {
    const w = mount(DocLines, { props: { modelValue: LINES, itemOf }, attachTo: body(), global })
    await w.find('[data-line] button').trigger('click')
    await flushPromises()
    button('Edit')!.click()
    await flushPromises()
    typeIn('#dl-qty', '12,500')
    typeIn('#dl-price', '1,250.50')
    await flushPromises()
    ;(body().querySelector('#doclines-form') as HTMLFormElement).requestSubmit()
    await flushPromises()
    const saved = (w.emitted('update:modelValue')![0][0] as DocLine[])[0]
    expect([saved.qty, saved.price]).toEqual([12_500, 1250.5])
    w.unmount()
  })

  it('a barcode scanned into the quantity is refused: the one before stays, and its Enter does not save the line', async () => {
    const w = mount(DocLines, { props: { modelValue: LINES, itemOf, refuseQty: (v: string) => (v.length > 9 ? 'That is a barcode.' : '') }, attachTo: body(), global })
    await w.find('[data-line] button').trigger('click')
    await flushPromises()
    button('Edit')!.click()
    await flushPromises()
    const qty = body().querySelector('#dl-qty') as HTMLInputElement
    const old = qty.value
    qty.focus()
    typeIn('#dl-qty', '6001234567890')
    qty.dispatchEvent(new Event('change'))
    ;(body().querySelector('#doclines-form') as HTMLFormElement).requestSubmit()
    await flushPromises()
    expect(qty.value).toBe(old)
    expect(body().textContent).toContain('That is a barcode.')
    expect(w.emitted('update:modelValue')).toBeUndefined()
    w.unmount()
  })

  it('Add refuses an empty line and says why', async () => {
    const w = mount(DocLines, { props: { modelValue: [], itemOf }, attachTo: body(), global })
    await w.find('[data-doclines-add]').trigger('click')
    await flushPromises()
    ;(body().querySelector('#doclines-form') as HTMLFormElement).requestSubmit()
    await flushPromises()
    expect(body().textContent).toContain('Choose the item.')
    expect(w.emitted('update:modelValue')).toBeUndefined()
    w.unmount()
  })
})

describe('the amounts of a document', () => {
  it('shows the cents of every line, so the lines add up to the total on the page', () => {
    const lines: DocLine[] = [
      { id: 'l1', item: 'a', qty: 3, price: 1250.5, disc: 0, vat: 0 },
      { id: 'l2', item: 'b', qty: 1, price: 1000.25, disc: 0, vat: 0 },
      { id: 'l3', item: 'b', qty: 2, price: 500, disc: 0, vat: 0 },
    ]
    const page = mount(DocLines, { props: { modelValue: lines, itemOf, itemModule: 'Items', kind: 'sale' }, global }).text()
    for (const amount of ['3,751.50', '1,000.25', '5,751.75']) expect(page).toContain(amount)
    expect(page).toContain('1,000')
    expect(page).not.toContain('1,000.00')
  })
})
