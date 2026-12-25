<script setup lang="ts">
import { DocLines, type DocLine, type Lot } from '@/components/app/doc-lines'
import { createSelectLabels, provideSelectLabels, type SelectOption } from '@/app/composables/useSelectLabels'
import { ref } from 'vue'

/*
 * Documents-with-lines demo: an example catalog (picker module `catalog`, served in memory), a priced sale with a currency, the
 * same kind of sale priced VAT included (pricesIncludeVat), VAT beside the amount (vatBeside), a business without VAT (noVat), a stock transfer with lots, and the read-only
 * list a document shows once it leaves draft. A product brings its own
 * items, prices and lots through the props.
 */
const ITEMS = [
  { id: 'ci1', name: 'Printer paper A4, 500 sheets', sku: 'PAP-A4-500', unit: 'ream', units: 'reams', price: 12500 },
  { id: 'ci2', name: 'Ballpoint pens, box of 50', sku: 'PEN-BLU-50', unit: 'box', units: 'boxes', price: 18000 },
  { id: 'ci3', name: 'Toner cartridge, black', sku: 'TON-BLK-26A', unit: 'pc', units: 'pcs', price: 145000 },
  { id: 'ci4', name: 'Box files, pack of 10', sku: 'FIL-BOX-10', unit: 'pack', units: 'packs', price: 32000 },
]
const LOTS: Record<string, Lot[]> = {
  ci1: [{ id: 'lt1', code: 'L-2026-0101', qty: 40, at: '2026-08-04' }, { id: 'lt2', code: 'L-2026-0118', qty: 60, at: '2026-09-15' }],
  ci3: [{ id: 'lt3', code: 'L-2026-0097', qty: 3, at: '2026-07-22' }, { id: 'lt4', code: 'L-2026-0124', qty: 8, at: '2026-10-02' }],
}
const options: SelectOption[] = ITEMS.map((i) => ({ value: i.id, label: i.name, sub: `${i.sku} · ${i.price.toLocaleString('en-US')} per ${i.unit}`, status: 'active' }))
provideSelectLabels(
  createSelectLabels({
    fetcher: async (_module, q) => {
      const term = (q.search ?? '').toLowerCase()
      const ids = q.ids?.map(String)
      const data = options.filter((o) => (ids ? ids.includes(String(o.value)) : !term || `${o.label} ${o.sub}`.toLowerCase().includes(term)))
      return { data: ids ? [] : data, selected: ids ? data : [], meta: { has_more: false } }
    },
  }),
)
const itemOf = (id: string | number) => {
  const i = ITEMS.find((x) => x.id === id)
  return i ? { name: i.name, sku: i.sku, unit: i.unit, units: i.units } : { name: String(id) }
}
const priceOf = (id: string | number) => {
  const i = ITEMS.find((x) => x.id === id)
  return i ? { price: i.price, list: 'Standard prices' } : null
}
const lotsOf = (id: string | number) => LOTS[String(id)] ?? []
const sale = ref<DocLine[]>([
  { id: 'dl1', item: 'ci1', qty: 4, price: 12500, list: 'Standard prices', disc: 0, vat: 18 },
  { id: 'dl2', item: 'ci3', qty: 1, price: 145000, list: 'Standard prices', disc: 5, vat: 18 },
])
/* shelf prices, VAT 18% inside: the kit's worked sale (232,750 + 41,895 = 274,645) */
const saleIncl = ref<DocLine[]>([
  { id: 'di1', item: 'ci1', qty: 4, price: 14750, list: 'Shelf prices (VAT incl.)', disc: 0, vat: 18 },
  { id: 'di2', item: 'ci3', qty: 1, price: 171100, list: 'Shelf prices (VAT incl.)', disc: 5, vat: 18 },
  { id: 'di3', item: 'ci4', qty: 10, price: 5310, list: 'Shelf prices (VAT incl.)', disc: 0, vat: 18 },
])
/* a business that charges no VAT */
const saleNoVat = ref<DocLine[]>([
  { id: 'dn1', item: 'ci1', qty: 4, price: 12500, list: 'Standard prices', disc: 0, vat: 0 },
  { id: 'dn2', item: 'ci2', qty: 1, price: 18000, list: 'Standard prices', disc: 0, vat: 0 },
])
const stock = ref<DocLine[]>([
  { id: 'ds1', item: 'ci1', qty: 50, lots: [{ lot: 'lt1', qty: 40 }, { lot: 'lt2', qty: 10 }] },
  { id: 'ds2', item: 'ci3', qty: 4, lots: [{ lot: 'lt3', qty: 3 }] },
])
</script>

<template>
  <div class="grid gap-6">
    <DocLines v-model="sale" kind="sale" item-module="catalog" currency="TZS" :item-of="itemOf" :price-of="priceOf" />
    <DocLines v-model="saleIncl" kind="sale" item-module="catalog" currency="TZS" prices-include-vat :item-of="itemOf" />
    <DocLines :model-value="sale" kind="sale" readonly vat-beside currency="TZS" :item-of="itemOf" data-testid="dl-beside" />
    <DocLines v-model="saleNoVat" kind="sale" no-vat item-module="catalog" currency="TZS" :item-of="itemOf" :price-of="priceOf" data-testid="dl-novat" />
    <DocLines v-model="stock" kind="stock" lots item-module="catalog" :item-of="itemOf" :lots-of="lotsOf" />
    <DocLines :model-value="sale" kind="sale" readonly currency="TZS" :item-of="itemOf" />
  </div>
</template>
