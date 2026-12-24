<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { Select } from '@/components/ui/select'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { AGGREGATES, defaultColumns, isNumeric, moveColumn, toggleColumn, togglePin, type Aggregate, type ColumnState, type ReportDefinition, type ReportField } from '@/modules/reports/pages/report'

/*
 * Columns (prototype's column chooser): tick to show, move up or down, pin to the left, and choose each number
 * column's total. Changes apply as they are made; Reset goes back to the report's own columns.
 */
const props = defineProps<{ open: boolean; def: ReportDefinition; modelValue: ColumnState }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; 'update:modelValue': [value: ColumnState] }>()
const { t } = useI18n()

const set = (s: ColumnState) => emit('update:modelValue', s)
const byKey = computed(() => new Map(props.def.fields.map((f) => [f.key, f])))
/* Shown columns in their order, then the hidden ones in the report's order. */
const rows = computed<ReportField[]>(() => [
  ...props.modelValue.cols.map((k) => byKey.value.get(k)).filter((f): f is ReportField => !!f),
  ...props.def.fields.filter((f) => !props.modelValue.cols.includes(f.key)),
])
/* The select cannot hold an empty value: "No total" is 'none' here and '' in the column state. */
const aggOptions = computed(() => [{ value: 'none', label: t('reports.agg.none') }, ...AGGREGATES.map((a) => ({ value: a, label: t(`reports.agg.${a}`) }))])
const setAgg = (key: string, v: string | number) => set({ ...props.modelValue, aggs: { ...props.modelValue.aggs, [key]: v === 'none' ? '' : (String(v) as Aggregate) } })
const shown = (key: string) => props.modelValue.cols.includes(key)
const pinned = (key: string) => props.modelValue.pinned.includes(key)
</script>

<template>
  <AppDialog :open="open" :close-label="t('reports.chooser.done')" :title="t('reports.chooser.title')" :description="t('reports.chooser.text')" @update:open="emit('update:open', $event)">
    <ul class="grid min-w-0 gap-1" data-testid="columns-dialog">
      <li v-for="f in rows" :key="f.key" class="flex min-w-0 items-center gap-1.5 rounded-md border px-2 py-1.5 sm:gap-2 sm:px-2.5 sm:py-2">
        <Checkbox :model-value="shown(f.key)" :aria-label="t('reports.chooser.show', { field: f.label })" @update:model-value="set(toggleColumn(modelValue, f.key))" />
        <span class="min-w-0 flex-1 truncate text-sm">{{ f.label }}</span>
        <Select v-if="isNumeric(f)" class="w-[6.25rem] shrink-0 sm:w-[7.5rem]" size="sm" :aria-label="t('reports.chooser.totalOf', { field: f.label })" :model-value="modelValue.aggs[f.key] || 'none'" :options="aggOptions" @update:model-value="setAgg(f.key, $event)" />
        <Button variant="ghost" size="icon-sm" :aria-label="t(pinned(f.key) ? 'reports.chooser.unpin' : 'reports.chooser.pin', { field: f.label })" :disabled="!shown(f.key)" @click="set(togglePin(modelValue, f.key))"><Icon :name="pinned(f.key) ? 'PinOff' : 'Pin'" :size="14" :class="pinned(f.key) && 'text-primary'" /></Button>
        <Button variant="ghost" size="icon-sm" :aria-label="t('reports.chooser.up', { field: f.label })" :disabled="!shown(f.key)" @click="set(moveColumn(modelValue, f.key, -1))"><Icon name="ArrowUp" :size="14" /></Button>
        <Button variant="ghost" size="icon-sm" :aria-label="t('reports.chooser.down', { field: f.label })" :disabled="!shown(f.key)" @click="set(moveColumn(modelValue, f.key, 1))"><Icon name="ArrowDown" :size="14" /></Button>
      </li>
    </ul>
    <template #footer>
      <Button variant="outline" @click="set(defaultColumns(def))">{{ t('reports.chooser.reset') }}</Button>
    </template>
  </AppDialog>
</template>
