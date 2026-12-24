<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import Sheet from '@/components/ui/Sheet.vue'
import { Icon } from '@/components/ui/icon'
import { formatNumber, linesSummary, type CatalogItem, type LinesModel } from './lines'

/**
 * A document with lines, on a phone: the lines bar, sticky at the bottom of the catalog (lines, units, total). It opens the document's lines
 * in a sheet; a line opens the quantity sheet to change or remove it.
 */
const props = withDefaults(defineProps<{ lines: LinesModel; items: CatalogItem[]; priced?: boolean; title?: string; pricesIncludeVat?: boolean; vatRate?: number }>(), { priced: true, title: '', pricesIncludeVat: false, vatRate: 18 })
const emit = defineEmits<{ edit: [item: CatalogItem] }>()
const { t } = useI18n()
const open = ref(false)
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
      <span v-if="priced" class="text-right tabular-nums"><span class="block text-base font-bold">{{ formatNumber(lines.total.value) }}</span><span v-if="pricesIncludeVat" class="block text-[11px] opacity-80">{{ t('phone.lines.inclVat') }}</span></span>
      <Icon name="ChevronUp" :size="18" />
    </button>
  </div>
  <Sheet :open="open" :title="title || t('phone.lines.title')" :sub="linesSummary(t, lines.state.lines.length, lines.units.value)" @close="open = false">
    <div class="px-4 pb-4">
      <button v-for="l in lines.state.lines" :key="l.id" type="button" class="press flex w-full items-center gap-3 border-b py-3 text-left last:border-b-0" @click="edit(l.id)">
        <span class="min-w-0 flex-1"><span class="block truncate text-sm font-semibold">{{ itemOf(l.id)?.name ?? l.id }}</span><span v-if="priced" class="block text-xs text-muted-foreground tabular-nums">{{ formatNumber(l.qty) }} × {{ formatNumber(l.price) }}</span></span>
        <span class="text-sm font-semibold tabular-nums">{{ priced ? formatNumber(l.qty * l.price) : formatNumber(l.qty) }}</span>
      </button>
    </div>
    <template v-if="priced" #footer>
      <div class="grid gap-0.5 pb-1 tabular-nums" data-lines-totals>
        <template v-if="pricesIncludeVat">
          <div class="flex justify-between text-xs text-muted-foreground"><span>{{ t('phone.lines.subtotalExcl') }}</span><span>{{ formatNumber(lines.total.value - lines.vatIn(vatRate)) }}</span></div>
          <div class="flex justify-between text-xs text-muted-foreground"><span>{{ t('phone.lines.vat') }}</span><span>{{ formatNumber(lines.vatIn(vatRate)) }}</span></div>
        </template>
        <div class="flex items-center justify-between"><span class="text-sm text-muted-foreground">{{ pricesIncludeVat ? t('phone.lines.totalIncl') : t('phone.lines.title') }}</span><span class="text-lg font-bold">{{ formatNumber(lines.total.value) }}</span></div>
      </div>
    </template>
  </Sheet>
</template>
