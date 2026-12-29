<script setup lang="ts">
import { formatQuantity } from '@/app/lib/numbers'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { Icon } from '@/components/ui/icon'
import { toast } from '@/components/app/toast'
import QtySheet from './QtySheet.vue'
import LinesBar from './LinesBar.vue'
import { formatNumber, type CatalogItem, type LinesModel } from './lines'

/**
 * A document with lines, on a phone: Add a line opens this catalog as the step itself. A sticky search (name, SKU, barcode) and category
 * chips; each item with its price, stock and the quantity already in the document. A tap opens the quantity sheet; an item
 * that cannot be added says why. The lines bar opens the lines. Anything in the default slot sits above the items (a credit
 * meter, a note).
 */
const props = withDefaults(defineProps<{ items: CatalogItem[]; lines: LinesModel; priced?: boolean; allowOut?: boolean; maxBy?: 'stock' | null; room?: number | null; linesTitle?: string; pricesIncludeVat?: boolean; vatBeside?: boolean; noVat?: boolean; discountAmount?: boolean; vatRate?: number }>(), {
  pricesIncludeVat: false,
  vatBeside: false,
  noVat: false,
  vatRate: 18,
  priced: true,
  allowOut: false,
  maxBy: null,
  room: null,
  linesTitle: '',
})
const emit = defineEmits<{ 'open-item': [id: string] }>()
const { t } = useI18n()
const q = ref('')
const cat = ref('')
const picked = ref<CatalogItem | null>(null)
const cats = computed(() => [...new Set(props.items.map((i) => i.category).filter((c): c is string => !!c))])
const list = computed(() => {
  const s = q.value.trim().toLowerCase()
  return props.items.filter((i) => (!cat.value || i.category === cat.value) && (!s || [i.name, i.sku, i.barcode].some((x) => x?.toLowerCase().includes(s))))
})
const out = (i: CatalogItem) => typeof i.stock === 'number' && i.stock <= 0
function tap(i: CatalogItem) {
  if (out(i) && !props.allowOut && !props.lines.qty(i.id)) {
    toast(t('phone.lines.outTitle', { item: i.name }), t('phone.lines.outBody'), 'PackageX')
    emit('open-item', i.id)
    return
  }
  picked.value = i
}
</script>

<template>
  <div class="flex min-h-full flex-col">
    <div class="sticky top-0 z-10 grid gap-2 bg-background px-3 pb-2 pt-3">
      <div class="relative"><Icon name="Search" :size="17" class="absolute left-3.5 top-1/2 -translate-y-1/2 text-muted-foreground" /><input v-model="q" type="search" :placeholder="t('phone.lines.search')" :aria-label="t('phone.lines.search')" class="h-11 w-full rounded-xl border bg-transparent pl-10 pr-3 text-[15px] outline-none" /></div>
      <div v-if="cats.length" class="scroll -mx-3 flex gap-2 overflow-x-auto px-3">
        <button type="button" :class="['press h-9 shrink-0 rounded-full border px-3.5 text-sm', !cat && 'border-primary bg-primary/10 font-semibold text-primary']" @click="cat = ''">{{ t('phone.lines.all') }}</button>
        <button v-for="c in cats" :key="c" type="button" :class="['press h-9 shrink-0 rounded-full border px-3.5 text-sm', cat === c && 'border-primary bg-primary/10 font-semibold text-primary']" @click="cat = c">{{ c }}</button>
      </div>
    </div>
    <slot />
    <div class="grid flex-1 content-start gap-2 px-3 pb-3 pt-1">
      <button v-for="i in list" :key="i.id" type="button" data-testid="catalog-item" :class="['press flex min-h-[64px] w-full items-center gap-3 rounded-xl border bg-card p-3 text-left', out(i) && !allowOut && 'opacity-60']" @click="tap(i)">
        <span class="min-w-0 flex-1"><span class="block break-words text-sm font-semibold">{{ i.name }}</span><span class="block break-words text-xs text-muted-foreground"><template v-if="priced && i.price !== undefined">{{ formatNumber(i.price) }} · </template><template v-if="i.stock !== undefined">{{ out(i) ? t('phone.lines.out') : t('phone.lines.stock', { n: formatQuantity(i.stock) }) }}</template></span></span>
        <span v-if="lines.qty(i.id)" class="grid h-8 min-w-8 place-items-center rounded-full bg-primary px-2 text-sm font-bold text-primary-foreground tabular-nums">{{ formatQuantity(lines.qty(i.id)) }}</span>
        <Icon v-else name="Plus" :size="20" class="text-primary" />
      </button>
      <p v-if="!list.length" class="py-10 text-center text-sm text-muted-foreground">{{ t('phone.lines.none', { q }) }}</p>
    </div>
    <LinesBar :lines="lines" :items="items" :priced="priced" :prices-include-vat="pricesIncludeVat" :vat-beside="vatBeside" :no-vat="noVat" :discount-amount="discountAmount" :vat-rate="vatRate" :title="linesTitle" @edit="picked = $event" />
    <QtySheet :open="!!picked" :item="picked" :lines="lines" :priced="priced" :prices-include-vat="pricesIncludeVat" :vat-beside="vatBeside" :no-vat="noVat" :discount-amount="discountAmount" :vat-rate="vatRate" :max-by="maxBy" :room="room" @close="picked = null" />
  </div>
</template>
