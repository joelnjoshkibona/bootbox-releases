<script setup lang="ts">
import { formatQuantity } from '@/app/lib/numbers'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import Sheet from '@/components/ui/Sheet.vue'
import { Icon } from '@/components/ui/icon'
import { formatNumber, lineCalc, linesSummary, linesTotals, vatOf, type CatalogItem, type DocLine, type LinesModel } from './lines'

/**
 * A document with lines, on a phone: the lines bar, sticky at the bottom of the catalog (lines, units, total). It opens the document's lines
 * in a sheet; a line opens the quantity sheet to change or remove it. VAT beside the amount: each line's amount before VAT
 * with its own VAT, and totals of total before VAT, VAT, total; no VAT: the amounts and the total only.
 */
const props = withDefaults(defineProps<{ lines: LinesModel; items: CatalogItem[]; priced?: boolean; title?: string; pricesIncludeVat?: boolean; vatBeside?: boolean; noVat?: boolean; discountAmount?: boolean; vatRate?: number }>(), { priced: true, title: '', pricesIncludeVat: false, vatBeside: false, noVat: false, vatRate: 18 })
const emit = defineEmits<{ edit: [item: CatalogItem] }>()
const { t } = useI18n()
const open = ref(false)
const vat = computed(() => vatOf(props))
/** A line with its own VAT rate, else the document's. */
const rated = (l: DocLine) => ({ ...l, vat: l.vat ?? props.vatRate })
const calc = (l: DocLine) => lineCalc(rated(l), vat.value.inc, vat.value.mode, vat.value.money)
const sums = computed(() => linesTotals(props.lines.state.lines.map(rated), vat.value.inc, vat.value.mode, vat.value.money))
/** The bar's and the sheet's total: with VAT beside or no VAT, the document's total as the server works it out. */
const total = computed(() => (vat.value.mode ? sums.value.total : props.lines.total.value))
const itemOf = (id: string) => props.items.find((i) => i.id === id)
function edit(id: string) {
  const it = itemOf(id)
  if (!it) return
  open.value = false
  emit('edit', it)
}
</script>

<template>
  <div v-if="lines.state.lines.length" class="sticky bottom-0 z-10 px-3 pb-3 pt-2">
    <button type="button" class="press flex h-14 w-full items-center gap-3 rounded-xl bg-primary px-4 text-left text-primary-foreground shadow-lg" @click="open = true">
      <Icon name="ClipboardList" :size="20" />
      <span class="min-w-0 flex-1 text-sm font-medium">{{ linesSummary(t, lines.state.lines.length, lines.units.value) }}</span>
      <span v-if="priced" class="text-right tabular-nums"><span class="block text-base font-bold">{{ formatNumber(total) }}</span><span v-if="vat.inc" class="block text-[11px] opacity-80">{{ t('phone.lines.inclVat') }}</span></span>
      <Icon name="ChevronUp" :size="18" />
    </button>
  </div>
  <Sheet :open="open" :title="title || t('phone.lines.title')" :sub="linesSummary(t, lines.state.lines.length, lines.units.value)" @close="open = false">
    <div class="px-4 pb-4">
      <button v-for="l in lines.state.lines" :key="l.id" type="button" class="press flex w-full items-center gap-3 border-b py-3 text-left last:border-b-0" @click="edit(l.id)">
        <span class="min-w-0 flex-1"><span class="block break-words text-sm font-semibold">{{ itemOf(l.id)?.name ?? l.id }}</span><span v-if="priced" class="block text-xs text-muted-foreground tabular-nums">{{ formatQuantity(l.qty) }} × {{ formatNumber(l.price) }}</span></span>
        <span class="text-right tabular-nums"><span class="block text-sm font-semibold" data-line-amount>{{ priced ? formatNumber(vat.inc ? calc(l).total : calc(l).net) : formatQuantity(l.qty) }}</span><span v-if="priced && vat.mode === 'beside'" class="block text-xs text-muted-foreground" data-line-vat>{{ t('phone.lines.vatBeside', { rate: formatNumber(calc(l).vat), n: formatNumber(calc(l).tax) }) }}</span></span>
      </button>
    </div>
    <template v-if="priced" #footer>
      <div class="grid gap-0.5 pb-1 tabular-nums" data-lines-totals>
        <template v-if="vat.inc || vat.mode === 'beside'">
          <div class="flex justify-between text-xs text-muted-foreground"><span>{{ vat.inc ? t('phone.lines.subtotalExcl') : t('phone.lines.beforeVat') }}</span><span>{{ formatNumber(sums.net) }}</span></div>
          <div class="flex justify-between text-xs text-muted-foreground"><span>{{ t('phone.lines.vat') }}</span><span>{{ formatNumber(sums.tax) }}</span></div>
        </template>
        <div class="flex items-center justify-between"><span class="text-sm text-muted-foreground">{{ vat.inc ? t('phone.lines.totalIncl') : vat.mode ? t('phone.lines.total') : t('phone.lines.title') }}</span><span class="text-lg font-bold" data-testid="lines-bar-total">{{ formatNumber(total) }}</span></div>
      </div>
    </template>
  </Sheet>
</template>
