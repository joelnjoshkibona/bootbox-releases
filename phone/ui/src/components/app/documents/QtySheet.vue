<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { formatQuantity } from '@/app/lib/numbers'
import Sheet from '@/components/ui/Sheet.vue'
import Btn from '@/components/ui/Btn.vue'
import { Icon } from '@/components/ui/icon'
import { formatNumber, lineCalc, lineLimit, typedQty, vatOf, type CatalogItem, type LinesModel } from './lines'

/**
 * A document with lines, on a phone: the quantity sheet. The item, its price and stock, a large quantity with − / + and quick steps, the line
 * total live, Add (or Update / Remove for an item already in the document). It never adds past a limit and says which one.
 * An item with no price of its own takes the line's price here, as the web's line form does
 * (left empty, the line is at 0: a free item). VAT beside the amount shows the line's amount before VAT and its own VAT;
 * no VAT shows none. A line's own VAT rate wins over `vatRate`.
 */
const props = withDefaults(defineProps<{ open: boolean; item: CatalogItem | null; lines: LinesModel; priced?: boolean; maxBy?: 'stock' | null; room?: number | null; pricesIncludeVat?: boolean; vatBeside?: boolean; noVat?: boolean; discountAmount?: boolean; vatRate?: number }>(), { priced: true, pricesIncludeVat: false, vatBeside: false, noVat: false, vatRate: 18, maxBy: null, room: null })
const emit = defineEmits<{ close: [] }>()
const { t } = useI18n()
const qty = ref(0)
const typedPrice = ref('')
/** What the quantity field shows: commas, and the point while it is typed. */
const qtyText = ref('0')
watch(qty, (n) => (qtyText.value = formatQuantity(n)), { flush: 'sync' })
const had = computed(() => (props.item ? props.lines.qty(props.item.id) : 0))
/** The line's price is typed when the item has none (a priced document only). */
const askPrice = computed(() => props.priced && props.item !== null && props.item.price === undefined)
watch(
  () => [props.open, props.item?.id],
  () => {
    qty.value = had.value || 1
    const kept = props.item ? props.lines.price(props.item.id) : undefined
    typedPrice.value = had.value && kept ? String(kept) : ''
  },
  { immediate: true },
)
const unitPrice = computed(() => (askPrice.value ? Math.max(0, Number(typedPrice.value.replace(/,/g, '')) || 0) : (props.item?.price ?? 0)))
const others = computed(() => props.lines.total.value - (props.item ? had.value * (props.lines.price(props.item.id) ?? props.item.price ?? 0) : 0))
const limit = computed(() => (props.item ? lineLimit({ item: props.item, maxBy: props.maxBy, room: props.room, otherLinesTotal: others.value }) : { max: Infinity, reason: null }))
const over = computed(() => qty.value > limit.value.max)
const vat = computed(() => vatOf(props))
const own = computed(() => (props.item ? props.lines.line(props.item.id) : undefined))
const calc = computed(() => lineCalc({ qty: qty.value, price: unitPrice.value, disc: own.value?.disc, vat: own.value?.vat ?? props.vatRate }, vat.value.inc, vat.value.mode, vat.value.money))
/** What the line comes to as the document shows it: the price paid when prices include VAT, else the amount before VAT. */
const lineTotal = computed(() => (vat.value.inc ? calc.value.total : calc.value.net))
/** To thousandths: 0.1 + 0.2 is 0.3. */
const step = (n: number) => (qty.value = Math.round(Math.max(0, Math.min(qty.value + n, Number.isFinite(limit.value.max) ? Math.max(limit.value.max, 0) : qty.value + n)) * 1000) / 1000)
function typed(e: Event) {
  const el = e.target as HTMLInputElement
  const now = typedQty(el.value, props.item?.parts)
  qty.value = now.qty
  el.value = qtyText.value = now.text
}
function save() {
  if (!props.item || qty.value <= 0 || over.value) return
  props.lines.set(props.item.id, qty.value, unitPrice.value)
  emit('close')
}
function remove() {
  if (props.item) props.lines.remove(props.item.id)
  emit('close')
}
</script>

<template>
  <Sheet :open="open && !!item" :title="item?.name ?? ''" :sub="item?.sku" @close="emit('close')">
    <div v-if="item" class="grid gap-4 px-5 pb-4">
      <div class="flex gap-3 text-sm text-muted-foreground">
        <span v-if="priced && item.price !== undefined">{{ t('phone.lines.price') }} <b class="text-foreground tabular-nums">{{ formatNumber(item.price) }}</b></span>
        <span v-if="priced && vat.inc && item.price !== undefined">{{ t('phone.lines.inclVat') }}</span>
        <span v-if="item.stock !== undefined">{{ t('phone.lines.inStock') }} <b class="text-foreground tabular-nums">{{ formatQuantity(item.stock) }}</b></span>
      </div>
      <label v-if="askPrice" class="grid gap-1 text-sm font-medium">
        {{ t('phone.lines.price') }}
        <input v-model="typedPrice" inputmode="decimal" :aria-label="t('phone.lines.price')" data-testid="line-price" class="h-12 rounded-xl border bg-transparent px-3 text-lg tabular-nums outline-none" />
      </label>
      <div class="flex items-center gap-2">
        <button type="button" class="press grid h-14 w-14 place-items-center rounded-xl border" :aria-label="t('phone.lines.less')" @click="step(-1)"><Icon name="Minus" :size="22" /></button>
        <input :value="qtyText" :inputmode="item.parts ? 'decimal' : 'numeric'" :aria-label="t('phone.lines.quantity')" :class="['h-14 w-0 min-w-0 flex-1 rounded-xl border bg-transparent text-center text-3xl font-bold tabular-nums outline-none', over && 'border-destructive text-destructive']" @input="typed" @blur="qtyText = formatQuantity(qty)" />
        <button type="button" class="press grid h-14 w-14 place-items-center rounded-xl border" :aria-label="t('phone.lines.more')" :disabled="qty >= limit.max" @click="step(1)"><Icon name="Plus" :size="22" /></button>
      </div>
      <div class="grid grid-cols-4 gap-2"><button v-for="n in [10, 20, 50, 100]" :key="n" type="button" class="press h-11 rounded-lg border text-sm font-semibold" @click="step(n)">+{{ n }}</button></div>
      <p v-if="priced && vat.inc && qty > 0" class="flex justify-between text-xs text-muted-foreground tabular-nums" data-vat-inside>
        <span>{{ t('phone.lines.exclVat', { n: formatNumber(calc.net) }) }}</span><span>{{ t('phone.lines.vatInside', { n: formatNumber(calc.tax) }) }}</span>
      </p>
      <p v-if="priced && vat.mode === 'beside' && qty > 0" class="flex justify-between text-xs text-muted-foreground tabular-nums" data-vat-beside>
        <span>{{ t('phone.lines.beforeVatN', { n: formatNumber(calc.net) }) }}</span><span>{{ t('phone.lines.vatBeside', { rate: formatNumber(calc.vat), n: formatNumber(calc.tax) }) }}</span>
      </p>
      <p v-if="over || (qty === limit.max && limit.reason)" :class="['text-sm', over ? 'text-destructive' : 'text-muted-foreground']" role="status">
        {{ limit.reason === 'room' ? t('phone.lines.roomLeft', { n: formatQuantity(Math.max(0, limit.max)) }) : t('phone.lines.stockLeft', { n: formatQuantity(Math.max(0, limit.max)) }) }}
      </p>
    </div>
    <template #footer>
      <div :class="['grid gap-2', had ? 'grid-cols-[auto_1fr]' : '']">
        <Btn v-if="had" v="destructive-outline" :aria-label="t('phone.lines.remove')" @click="remove"><Icon name="Trash2" :size="18" /></Btn>
        <Btn full :disabled="qty <= 0 || over" @click="save">{{ had ? t('phone.lines.update') : t('phone.lines.add') }}<template v-if="priced"> · {{ formatNumber(lineTotal) }}</template></Btn>
      </div>
    </template>
  </Sheet>
</template>
