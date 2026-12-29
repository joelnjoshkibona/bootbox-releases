<script setup lang="ts">
import { computed, onMounted, ref, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { data, linkOf } from '@/app/data'
import { Icon } from '@/components/ui/icon'
import Btn from '@/components/ui/Btn.vue'
import Label from '@/components/ui/Label.vue'
import Sheet from '@/components/ui/Sheet.vue'
import ItemCatalog from '@/components/app/documents/ItemCatalog.vue'
import { formatNumber, linesSummary, linesTotals, useLines, vatOf, type CatalogItem, type SavedLine } from '@/components/app/documents/lines'

/*
 * a document's lines in its form. The lines so far, their count and total, and a button that opens the item
 * catalog (the item module's records through the data layer, so it works in every data mode): tap an item for its
 * quantity sheet; the lines bar opens the lines to change or remove one. The value is the lines as the API takes them,
 * each keeping its uuid, its VAT rate and discount, and linking its item by id, or by uuid for an item made on the phone.
 * `itemParts` names the item's yes/no field that says it is sold in parts (by weight or length), so its quantity takes
 * decimals. `vatBeside` and `noVat` are the web's DocLines props; with `noVat` every line goes with VAT 0.
 */
const props = withDefaults(defineProps<{ modelValue: SavedLine[]; itemModule: string; itemPrice?: string | null; itemLabel?: string; itemParts?: string | null; priced?: boolean; pricesIncludeVat?: boolean; vatBeside?: boolean; noVat?: boolean; discountAmount?: boolean; disabled?: boolean; label: string }>(), { itemPrice: null, itemLabel: 'name', itemParts: null, priced: true, pricesIncludeVat: false, vatBeside: false, noVat: false, disabled: false })
const emit = defineEmits<{ 'update:modelValue': [lines: SavedLine[]] }>()
const { t } = useI18n()

type Item = Record<string, unknown> & { id?: unknown; uuid: string }
const records = shallowRef<Item[]>([])
const items = computed<CatalogItem[]>(() => records.value.map((r) => ({ id: String(linkOf(r)), name: String(r[props.itemLabel] ?? r.uuid), price: props.itemPrice ? Number(r[props.itemPrice] ?? 0) : undefined, ...(props.itemParts && Number(r[props.itemParts] ?? 0) ? { parts: true } : {}) })))
onMounted(async () => {
  const page = await data.list<Item>(props.itemModule, { params: { page: 1, per_page: 100, sort: props.itemLabel, order: 'asc' } })
  records.value = page.data
})

// the lines kept by item: a line's own uuid and its item (id, uuid and name: what the record page shows offline) go back with it
const kept = new Map(props.modelValue.map((l) => [String(l.item_id), l]))
const lines = useLines(props.modelValue.map((l) => ({ id: String(l.item_id), qty: Number(l.qty), price: Number(l.price ?? 0), ...(l.vat !== undefined ? { vat: l.vat } : {}), ...(l.disc !== undefined ? { disc: l.disc } : {}) })))
watch(
  () => lines.state.lines.map((l) => `${l.id}:${l.qty}:${l.price}`).join('|'),
  () =>
    emit(
      'update:modelValue',
      lines.state.lines.map((l) => {
        const before = kept.get(l.id)
        const item = records.value.find((r) => String(linkOf(r)) === l.id)
        const vat = props.noVat ? { vat: 0 } : l.vat !== undefined ? { vat: l.vat } : {}
        return { id: l.id, ...(before?.uuid ? { uuid: before.uuid } : {}), item_id: /^\d+$/.test(l.id) ? Number(l.id) : l.id, qty: l.qty, price: l.price, ...(l.disc !== undefined ? { disc: l.disc } : {}), ...vat, item: item ? { id: item.id, uuid: item.uuid, [props.itemLabel]: item[props.itemLabel] } : (before?.item ?? null) }
      }),
    ),
)
const open = ref(false)
const vat = computed(() => vatOf(props))
const total = computed(() => linesTotals(props.modelValue, vat.value.inc, vat.value.mode, vat.value.money).total)
</script>

<template>
  <div data-testid="lines-field">
    <Label>{{ label }}</Label>
    <div class="rounded-xl border p-3">
      <p v-if="!modelValue.length" class="text-sm text-muted-foreground">{{ t('phone.lines.empty') }}</p>
      <p v-else class="flex items-center justify-between text-sm"><span>{{ linesSummary(t, modelValue.length, lines.units.value) }}</span><span v-if="priced" class="font-semibold tabular-nums">{{ formatNumber(total) }}</span></p>
      <Btn v="outline" size="md" full class="mt-2" :disabled="disabled" @click="open = true"><Icon :name="modelValue.length ? 'Pencil' : 'Plus'" :size="16" />{{ modelValue.length ? t('phone.lines.change') : t('phone.lines.addLines') }}</Btn>
    </div>
    <Sheet :open="open" :title="label" tall @close="open = false">
      <ItemCatalog :items="items" :lines="lines" :priced="priced" :prices-include-vat="pricesIncludeVat" :vat-beside="vatBeside" :no-vat="noVat" :discount-amount="discountAmount" :lines-title="label" />
      <template #footer><Btn full @click="open = false">{{ t('phone.common.done') }}</Btn></template>
    </Sheet>
  </div>
</template>
