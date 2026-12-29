import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, ref } from 'vue'
import { i18n } from '@/app/i18n'
import { DocLines, fromDocLines, linesTotals, toDocLines, type DocLine } from '@/components/app/doc-lines'
import { EntryRows } from '@/components/app/entry-rows'

/* What is sold is chosen by more than its name: the product's own list first, then the line form with that item fixed. The
   discount is money, the line keeps the product's own field, and what is sent and read back is the same line. */
vi.mock('@/components/app/toast', () => ({ toast: () => {} }))
const body = () => document.body
const button = (text: string) => [...body().querySelectorAll('button')].find((b) => b.textContent?.trim() === text) as HTMLButtonElement
const field = (id: string) => body().querySelector(`#${id}`) as HTMLInputElement
async function type(id: string, v: string) {
  field(id).value = v
  field(id).dispatchEvent(new Event('input'))
  await flushPromises()
}
async function submit() {
  ;(body().querySelector('#doclines-form') as HTMLFormElement).requestSubmit()
  await flushPromises()
}
afterEach(() => (body().innerHTML = ''))

describe('lines picked from the product list', () => {
  it('Add opens the list; the picked item is fixed, held to what is left, discounted by an amount, and keeps its own field', async () => {
    const lines = ref<DocLine[]>([{ id: 'l1', item: 'b1', qty: 1, price: 100, disc: 0, discAmount: true, vat: 18 }])
    const asked: { taken: unknown[]; pick: (id: string) => void }[] = []
    const w = mount(
      defineComponent({
        setup: () => () =>
          h(DocLines, {
            modelValue: lines.value,
            'onUpdate:modelValue': (v: DocLine[]) => (lines.value = v),
            discountAmount: true,
            picker: (o) => asked.push(o as never),
            itemOf: (id) => ({ name: `Batch ${id}`, facts: [['Expires', '3 Mar 2027']] }),
            priceOf: () => ({ price: 27500 }),
            limitOf: () => ({ max: 6, label: '6 in stock' }),
            units: [{ value: 'pc', label: 'piece' }],
            lineFields: { from: (_i, l) => ({ note: l?.note ?? '' }), key: (i) => i, vals: (x) => ({ note: x.note }), same: (a, b) => a === b, taken: 'That batch is on the order.' },
          }, { 'line-bottom': ({ x }: { x: Record<string, unknown> }) => h('input', { id: 'note', value: x.note, onInput: (e: Event) => (x.note = (e.target as HTMLInputElement).value) }) }),
      }),
      { attachTo: body(), global: { plugins: [i18n] } },
    )
    await w.find('[data-doclines-add]').trigger('click')
    expect(asked[0].taken).toEqual(['b1'])
    expect(body().querySelector('#doclines-form')).toBeNull()
    asked[0].pick('b2')
    await flushPromises()
    expect(body().querySelector('[data-doclines-facts]')!.textContent).toMatch(/Batch b2.*Expires.*3 Mar 2027.*Available.*6/)
    expect(field('dl-price').value).toBe('27,500')

    await type('dl-qty', '7')
    await submit()
    expect(body().textContent).toContain('Only 6 available.')
    await type('dl-qty', '2')
    await type('dl-disc', '55001')
    await submit()
    expect(body().textContent).toContain("The discount is between 0 and the line's amount.")
    expect(lines.value).toHaveLength(1)
    await type('dl-disc', '5000')
    await type('note', 'Keep cold')
    await submit()
    expect(lines.value[1]).toMatchObject({ item: 'b2', qty: 2, price: 27500, disc: 5000, discAmount: true, unit: 'pc', note: 'Keep cold' })
    expect(linesTotals([lines.value[1]]).total).toBe(59000) // (2 × 27,500 − 5,000) + 18%: the server's own test

    // what is sent and what comes back is that line
    const shape = { discountAmount: true, columns: ['unit', 'note'] }
    const sent = fromDocLines([{ ...lines.value[1], item: 2 }], new Set(), shape)[0]
    expect(sent).toMatchObject({ item_id: 2, disc: 5000, unit: 'pc', note: 'Keep cold' })
    expect(toDocLines([{ ...sent, uuid: 'u' } as never], shape)[0]).toMatchObject({ disc: 5000, discAmount: true, unit: 'pc', note: 'Keep cold' })

    // the same batch again is refused, and Back to the list asks for another
    await w.find('[data-doclines-add]').trigger('click')
    asked[1].pick('b2')
    await flushPromises()
    await submit()
    expect(body().textContent).toContain('That batch is on the order.')
    button('Back to the list').click()
    await flushPromises()
    expect(asked).toHaveLength(3)
    w.unmount()
  })
})

describe('many new records in one save', () => {
  it('rows are added with the focus in them and removed, the last one stays, and an error is under its row', async () => {
    const rows = ref<{ id: string; name: string }[]>([])
    const errors = ref<Record<string, string>>({})
    const w = mount(
      defineComponent({ setup: () => () => h(EntryRows, { modelValue: rows.value, 'onUpdate:modelValue': (v: never) => (rows.value = v), blank: () => ({ name: '' }), errors: errors.value } as never, { default: ({ row }: { row: { name: string } }) => h('input', { value: row.name, onInput: (e: Event) => (row.name = (e.target as HTMLInputElement).value) }) }) }),
      { attachTo: body(), global: { plugins: [i18n] } },
    )
    await flushPromises()
    expect(rows.value).toHaveLength(1)
    expect(w.find('[aria-label="Remove item 1"]').exists()).toBe(false)
    await w.find('input').setValue('Paper')
    await w.find('[data-entry-add]').trigger('click')
    await flushPromises()
    expect(document.activeElement).toBe(w.findAll('input')[1].element)
    await w.findAll('input')[1].setValue('Pens')
    errors.value = { [rows.value[1].id]: 'Choose a batch.' }
    await flushPromises()
    expect(w.findAll('[data-entry-row]')[1].text()).toContain('Choose a batch.')
    await w.find('[aria-label="Remove item 1"]').trigger('click')
    await flushPromises()
    expect(rows.value.map((r) => r.name)).toEqual(['Pens'])
    w.unmount()
  })
})
