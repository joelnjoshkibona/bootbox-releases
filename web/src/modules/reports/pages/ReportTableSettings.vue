<script setup lang="ts">
import { intl } from '@/app/i18n'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Icon } from '@/components/ui/icon'
import { Select } from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { AGGREGATES, defaultColumns, groupFields, isNumeric, moveColumn, toggleColumn, togglePin, type Aggregate, type ColumnState, type ReportDefinition, type ReportField } from '@/modules/reports/pages/report'

/*
 * The panel's Table part: group by one field (each choice shows how many groups it makes, counted by the server) with or
 * without the rows under the subtotals, the two kinds of totals, every row on one page, and the columns: tick to show,
 * move, pin to the left, and a number column's total. Changes apply as they are made; Reset goes back to the report's
 * own columns. Grouping never hides rows; filters do.
 */
const props = defineProps<{ def: ReportDefinition; columns: ColumnState; group: string; folded: boolean; strip: boolean; footer: boolean; all: boolean; counts: Record<string, number> | null }>()
const emit = defineEmits<{ 'update:columns': [value: ColumnState]; 'update:group': [value: string]; 'update:folded': [value: boolean]; 'update:strip': [value: boolean]; 'update:footer': [value: boolean]; 'update:all': [value: boolean] }>()
const { t } = useI18n()

/* The select cannot hold an empty value: "No grouping" is 'none' here and '' in the view. */
const groupOptions = computed(() => [
  { value: 'none', label: t('reports.group.none') },
  ...groupFields(props.def).map((f) => {
    const n = props.counts?.[f.key]
    return { value: f.key, label: n === undefined ? f.label : `${f.label} · ${t('reports.group.groups', { n: n.toLocaleString(intl()) }, n)}` }
  }),
])
const set = (s: ColumnState) => emit('update:columns', s)
const byKey = computed(() => new Map(props.def.fields.map((f) => [f.key, f])))
/* Shown columns in their order, then the hidden ones in the report's order. */
const rows = computed<ReportField[]>(() => [
  ...props.columns.cols.map((k) => byKey.value.get(k)).filter((f): f is ReportField => !!f),
  ...props.def.fields.filter((f) => !props.columns.cols.includes(f.key)),
])
/* The select cannot hold an empty value: "No total" is 'none' here and '' in the column state. */
const aggOptions = computed(() => [{ value: 'none', label: t('reports.agg.none') }, ...AGGREGATES.map((a) => ({ value: a, label: t(`reports.agg.${a}`) }))])
const setAgg = (key: string, v: string | number) => set({ ...props.columns, aggs: { ...props.columns.aggs, [key]: v === 'none' ? '' : (String(v) as Aggregate) } })
const shown = (key: string) => props.columns.cols.includes(key)
const pinned = (key: string) => props.columns.pinned.includes(key)
</script>

<template>
  <div class="grid content-start gap-3" data-testid="table-settings">
    <label v-if="groupOptions.length > 1" class="grid gap-1.5"><span class="font-medium">{{ t('reports.group.by') }}</span><Select size="sm" :model-value="group || 'none'" :options="groupOptions" :aria-label="t('reports.group.by')" data-testid="group-by" @update:model-value="(v) => emit('update:group', v === 'none' ? '' : String(v))" /></label>
    <label v-if="group" class="flex items-center justify-between gap-3"><span>{{ t('reports.group.folded') }}</span><Switch :model-value="folded" :aria-label="t('reports.group.folded')" @update:model-value="(v) => emit('update:folded', !!v)" /></label>
    <label class="flex items-center justify-between gap-3"><span>{{ t('reports.viewer.footerSwitch') }}</span><Switch :model-value="footer" :aria-label="t('reports.viewer.footerSwitch')" @update:model-value="(v) => emit('update:footer', !!v)" /></label>
    <label class="flex items-center justify-between gap-3"><span>{{ t('reports.viewer.stripSwitch') }}</span><Switch :model-value="strip" :aria-label="t('reports.viewer.stripSwitch')" @update:model-value="(v) => emit('update:strip', !!v)" /></label>
    <label v-if="!group" class="flex items-center justify-between gap-3"><span>{{ t('reports.viewer.allRowsSwitch') }}</span><Switch :model-value="all" :aria-label="t('reports.viewer.allRowsSwitch')" @update:model-value="(v) => emit('update:all', !!v)" /></label>
    <div class="grid gap-1.5 pt-1">
      <div class="flex items-start justify-between gap-2"><div><p class="font-medium">{{ t('reports.chooser.title') }}</p><p class="text-xs text-muted-foreground">{{ t('reports.chooser.text') }}</p></div><Button variant="ghost" size="sm" @click="set(defaultColumns(def))">{{ t('reports.chooser.reset') }}</Button></div>
      <ul class="grid min-w-0 gap-1" data-testid="columns-list">
        <li v-for="f in rows" :key="f.key" class="flex min-w-0 flex-wrap items-center gap-x-1.5 rounded-md border px-2.5 py-1">
          <Checkbox :model-value="shown(f.key)" :aria-label="t('reports.chooser.show', { field: f.label })" @update:model-value="set(toggleColumn(columns, f.key))" />
          <span class="min-w-[7rem] flex-1 break-words">{{ f.label }}</span>
          <Button variant="ghost" size="icon-sm" :aria-label="t(pinned(f.key) ? 'reports.chooser.unpin' : 'reports.chooser.pin', { field: f.label })" :disabled="!shown(f.key)" @click="set(togglePin(columns, f.key))"><Icon :name="pinned(f.key) ? 'PinOff' : 'Pin'" :size="14" :class="pinned(f.key) && 'text-primary'" /></Button>
          <Button variant="ghost" size="icon-sm" :aria-label="t('reports.chooser.up', { field: f.label })" :disabled="!shown(f.key)" @click="set(moveColumn(columns, f.key, -1))"><Icon name="ArrowUp" :size="14" /></Button>
          <Button variant="ghost" size="icon-sm" :aria-label="t('reports.chooser.down', { field: f.label })" :disabled="!shown(f.key)" @click="set(moveColumn(columns, f.key, 1))"><Icon name="ArrowDown" :size="14" /></Button>
          <Select v-if="shown(f.key) && isNumeric(f)" class="mb-1 ml-6 w-36" size="sm" :aria-label="t('reports.chooser.totalOf', { field: f.label })" :model-value="columns.aggs[f.key] || 'none'" :options="aggOptions" @update:model-value="setAgg(f.key, $event)" />
        </li>
      </ul>
    </div>
  </div>
</template>
