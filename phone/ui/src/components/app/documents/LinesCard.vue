<script setup lang="ts">
import { formatQuantity } from '@/app/lib/numbers'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import Card from '@/components/ui/Card.vue'
import { formatNumber, linesTotals, lineCalc, vatOf, type SavedLine } from '@/components/app/documents/lines'

/*
 * a document's lines on its record page, read-only: each item with its quantity and price, then the totals.
 * The totals are the record's own when it has them (the server's, after a sync), else worked out here (on the phone).
 * VAT beside the amount: each line's amount before VAT with its own VAT under it, and totals of total before VAT, VAT,
 * total; no VAT: the amounts and the total only.
 */
const props = withDefaults(defineProps<{ lines: SavedLine[]; priced?: boolean; pricesIncludeVat?: boolean; vatBeside?: boolean; noVat?: boolean; discountAmount?: boolean; itemLabel?: string; totals?: { subtotal?: unknown; tax?: unknown; total?: unknown } | null }>(), { priced: true, pricesIncludeVat: false, vatBeside: false, noVat: false, itemLabel: 'name', totals: null })
const { t } = useI18n()
const vat = computed(() => vatOf(props))
const beside = computed(() => vat.value.mode === 'beside')
const calc = (l: SavedLine) => lineCalc(l, vat.value.inc, vat.value.mode, vat.value.money)
const sums = computed(() => {
  const own = props.totals
  if (own && own.total !== null && own.total !== undefined && own.total !== '') return { net: Number(own.subtotal ?? 0), tax: Number(own.tax ?? 0), total: Number(own.total) }
  return linesTotals(props.lines, vat.value.inc, vat.value.mode, vat.value.money)
})
const name = (l: SavedLine) => String(l.item?.[props.itemLabel] ?? l.item_id)
</script>

<template>
  <Card :title="t('phone.lines.title')" icon="ListOrdered">
    <div data-testid="lines-card">
      <p v-if="!lines.length" class="py-2 text-sm text-muted-foreground">{{ t('phone.lines.empty') }}</p>
      <div v-for="(l, i) in lines" :key="l.uuid ?? l.id ?? i" class="flex items-center gap-3 border-b py-2.5 last:border-b-0" data-line>
        <span class="min-w-0 flex-1"><span class="block break-words text-sm font-medium">{{ name(l) }}</span><span v-if="priced" class="block text-xs text-muted-foreground tabular-nums">{{ formatQuantity(Number(l.qty)) }} × {{ formatNumber(Number(l.price ?? 0)) }}</span></span>
        <span class="text-right tabular-nums">
          <span class="block text-sm font-semibold" data-line-amount>{{ priced ? formatNumber(beside ? calc(l).net : calc(l).total) : formatQuantity(Number(l.qty)) }}</span>
          <span v-if="priced && beside" class="block text-xs text-muted-foreground" data-line-vat>{{ t('phone.lines.vatBeside', { rate: formatNumber(calc(l).vat), n: formatNumber(calc(l).tax) }) }}</span>
        </span>
      </div>
      <div v-if="priced && lines.length" class="mt-2 grid gap-0.5 tabular-nums" data-lines-totals>
        <template v-if="vat.mode !== 'none'">
          <div class="flex justify-between text-xs text-muted-foreground"><span>{{ beside ? t('phone.lines.beforeVat') : t('phone.lines.subtotalExcl') }}</span><span>{{ formatNumber(sums.net) }}</span></div>
          <div class="flex justify-between text-xs text-muted-foreground"><span>{{ t('phone.lines.vat') }}</span><span>{{ formatNumber(sums.tax) }}</span></div>
        </template>
        <div class="flex items-center justify-between"><span class="text-sm text-muted-foreground">{{ vat.mode ? t('phone.lines.total') : t('phone.lines.totalIncl') }}</span><span class="text-lg font-bold" data-testid="lines-total">{{ formatNumber(sums.total) }}</span></div>
      </div>
    </div>
  </Card>
</template>
