<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import Card from '@/components/ui/Card.vue'
import { formatNumber, linesTotals, lineCalc, type SavedLine } from '@/components/app/documents/lines'

/*
 * a document's lines on its record page, read-only: each item with its quantity and price, then the totals.
 * The totals are the record's own when it has them (the server's, after a sync), else worked out here (on the phone).
 */
const props = withDefaults(defineProps<{ lines: SavedLine[]; priced?: boolean; pricesIncludeVat?: boolean; itemLabel?: string; totals?: { subtotal?: unknown; tax?: unknown; total?: unknown } | null }>(), { priced: true, pricesIncludeVat: false, itemLabel: 'name', totals: null })
const { t } = useI18n()
const sums = computed(() => {
  const own = props.totals
  if (own && own.total !== null && own.total !== undefined && own.total !== '') return { net: Number(own.subtotal ?? 0), tax: Number(own.tax ?? 0), total: Number(own.total) }
  return linesTotals(props.lines, props.pricesIncludeVat)
})
const name = (l: SavedLine) => String(l.item?.[props.itemLabel] ?? l.item_id)
</script>

<template>
  <Card :title="t('phone.lines.title')" icon="ListOrdered">
    <div data-testid="lines-card">
      <p v-if="!lines.length" class="py-2 text-sm text-muted-foreground">{{ t('phone.lines.empty') }}</p>
      <div v-for="(l, i) in lines" :key="l.uuid ?? l.id ?? i" class="flex items-center gap-3 border-b py-2.5 last:border-b-0" data-line>
        <span class="min-w-0 flex-1"><span class="block truncate text-sm font-medium">{{ name(l) }}</span><span v-if="priced" class="block text-xs text-muted-foreground tabular-nums">{{ formatNumber(Number(l.qty)) }} × {{ formatNumber(Number(l.price ?? 0)) }}</span></span>
        <span class="text-sm font-semibold tabular-nums">{{ priced ? formatNumber(lineCalc(l, pricesIncludeVat).total) : formatNumber(Number(l.qty)) }}</span>
      </div>
      <div v-if="priced && lines.length" class="mt-2 grid gap-0.5 tabular-nums" data-lines-totals>
        <div class="flex justify-between text-xs text-muted-foreground"><span>{{ t('phone.lines.subtotalExcl') }}</span><span>{{ formatNumber(sums.net) }}</span></div>
        <div class="flex justify-between text-xs text-muted-foreground"><span>{{ t('phone.lines.vat') }}</span><span>{{ formatNumber(sums.tax) }}</span></div>
        <div class="flex items-center justify-between"><span class="text-sm text-muted-foreground">{{ t('phone.lines.totalIncl') }}</span><span class="text-lg font-bold" data-testid="lines-total">{{ formatNumber(sums.total) }}</span></div>
      </div>
    </div>
  </Card>
</template>
