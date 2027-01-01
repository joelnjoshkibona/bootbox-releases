<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Select } from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { AGGREGATES, CHART_TYPES, groupFields, numberFields, type Bucket, type ChartState, type ChartType, type ReportDefinition } from '@/modules/reports/pages/report'

/*
 * The panel's Chart part: show or hide the chart, its type (column, bar, line, area, pie, scatter, one number), the X axis
 * (a groupable field; a date by day, week or month), measures with their aggregate, a split by a series, top N and
 * values on or off. Every change shows on the chart at once, and is saved with the view.
 */
const props = defineProps<{ def: ReportDefinition; modelValue: ChartState; shown: boolean }>()
const emit = defineEmits<{ 'update:modelValue': [value: ChartState]; 'update:shown': [value: boolean] }>()
const { t } = useI18n()

const c = computed(() => props.modelValue)
const set = (patch: Partial<ChartState>) => emit('update:modelValue', { ...c.value, ...patch })
const xField = computed(() => props.def.fields.find((f) => f.key === c.value.x))
const nums = computed(() => numberFields(props.def))
const groups = computed(() => groupFields(props.def))
const isKpi = computed(() => c.value.type === 'kpi')
const canSplit = computed(() => !['pie', 'kpi', 'scatter'].includes(c.value.type))
const canAddMeasure = computed(() => !['pie', 'kpi'].includes(c.value.type) && !c.value.series && c.value.ys.length < Math.min(5, nums.value.length))

const typeLabel = (v: ChartType) => t(`reports.chart.types.${v}`)
const xOptions = computed(() => groups.value.map((f) => ({ value: f.key, label: f.label })))
const aggOptions = computed(() => AGGREGATES.map((a) => ({ value: a, label: t(`reports.agg.${a}`) })))
const numOptions = computed(() => nums.value.map((f) => ({ value: f.key, label: f.label })))
const seriesOptions = computed(() => [{ value: 'none', label: t('reports.chart.nothing') }, ...groups.value.filter((f) => f.key !== c.value.x && f.type !== 'date').map((f) => ({ value: f.key, label: f.label }))])
const bucketOptions = computed(() => (['day', 'week', 'month'] as Bucket[]).map((b) => ({ value: b, label: t(`reports.chart.buckets.${b}`) })))
const topOptions = computed(() => [0, 5, 10].map((n) => ({ value: String(n), label: n ? t('reports.chart.topN', { n }) : t('reports.chart.all') })))

function setType(type: ChartType) {
  const ys = ['pie', 'kpi'].includes(type) ? c.value.ys.slice(0, 1) : c.value.ys
  set({ type, ys, series: ['pie', 'kpi', 'scatter'].includes(type) ? '' : c.value.series })
}
const setMeasure = (i: number, patch: Partial<ChartState['ys'][number]>) => set({ ys: c.value.ys.map((y, j) => (j === i ? { ...y, ...patch } : y)) })
function addMeasure() {
  const f = nums.value.find((n) => !c.value.ys.some((y) => y.key === n.key)) ?? nums.value[0]
  if (f) set({ ys: [...c.value.ys, { key: f.key, agg: 'sum' }], series: '' })
}
const removeMeasure = (i: number) => set({ ys: c.value.ys.filter((_, j) => j !== i) })
const setSeries = (v: string | number) => set({ series: v === 'none' ? '' : String(v), ys: v === 'none' ? c.value.ys : c.value.ys.slice(0, 1) })
</script>

<template>
  <div class="grid content-start gap-3" data-testid="chart-builder">
    <label class="flex items-center justify-between gap-3"><span>{{ t('reports.chart.showChart') }}</span><Switch :model-value="shown" :aria-label="t('reports.chart.showChart')" @update:model-value="(v) => emit('update:shown', !!v)" /></label>
    <template v-if="shown">
      <div class="flex flex-wrap gap-1" role="radiogroup" :aria-label="t('reports.chart.type')">
        <button v-for="ty in CHART_TYPES" :key="ty.value" type="button" role="radio" :aria-checked="c.type === ty.value" :data-testid="`chart-type-${ty.value}`" :class="['inline-flex h-8 items-center gap-1.5 rounded-md border px-2.5 text-xs font-medium transition-colors', c.type === ty.value ? 'border-primary bg-primary/10 text-primary' : 'text-muted-foreground hover:bg-accent']" @click="setType(ty.value)"><Icon :name="ty.icon" :size="13" />{{ typeLabel(ty.value) }}</button>
      </div>
      <div class="grid grid-cols-2 gap-2 text-sm">
        <label v-if="!isKpi" class="grid min-w-0 gap-1"><span class="text-xs text-muted-foreground">{{ c.type === 'pie' ? t('reports.chart.slices') : t('reports.chart.x') }}</span><Select size="sm" :model-value="c.x" :options="xOptions" :aria-label="t('reports.chart.x')" @update:model-value="(v) => set({ x: String(v), series: c.series === v ? '' : c.series })" /></label>
        <label v-if="!isKpi && xField?.type === 'date'" class="grid min-w-0 gap-1"><span class="text-xs text-muted-foreground">{{ t('reports.chart.by') }}</span><Select size="sm" :model-value="c.bucket" :options="bucketOptions" :aria-label="t('reports.chart.by')" @update:model-value="(v) => set({ bucket: v as Bucket })" /></label>
        <label v-else-if="!isKpi" class="grid min-w-0 gap-1"><span class="text-xs text-muted-foreground">{{ t('reports.chart.show') }}</span><Select size="sm" :model-value="String(c.top)" :options="topOptions" :aria-label="t('reports.chart.show')" @update:model-value="(v) => set({ top: Number(v) })" /></label>
      </div>
      <div class="grid gap-1.5">
        <span class="text-xs text-muted-foreground">{{ c.type === 'pie' || isKpi ? t('reports.chart.measure') : t('reports.chart.measures') }}</span>
        <p v-if="!nums.length" class="text-xs text-muted-foreground">{{ t('reports.chart.noNumbers') }}</p>
        <div v-for="(y, i) in c.ys" :key="i" class="flex min-w-0 items-center gap-2">
          <Select class="min-w-0 flex-1" size="sm" :model-value="y.agg" :options="aggOptions" :aria-label="t('reports.chart.aggOf', { n: i + 1 })" @update:model-value="(v) => setMeasure(i, { agg: v as ChartState['ys'][number]['agg'] })" />
          <span class="text-xs text-muted-foreground">{{ t('reports.chart.of') }}</span>
          <Select class="min-w-0 flex-1" size="sm" :model-value="y.key" :options="numOptions" :aria-label="t('reports.chart.fieldOf', { n: i + 1 })" @update:model-value="(v) => setMeasure(i, { key: String(v) })" />
          <Button v-if="c.ys.length > 1" variant="ghost" size="icon-sm" :aria-label="t('reports.chart.removeMeasure')" @click="removeMeasure(i)"><Icon name="X" :size="14" /></Button>
        </div>
        <Button v-if="canAddMeasure" variant="ghost" size="sm" class="justify-self-start" @click="addMeasure"><Icon name="Plus" :size="14" />{{ t('reports.chart.addMeasure') }}</Button>
      </div>
      <div v-if="canSplit" class="grid grid-cols-2 gap-2 text-sm">
        <label class="grid min-w-0 gap-1"><span class="text-xs text-muted-foreground">{{ t('reports.chart.series') }}</span><Select size="sm" :model-value="c.series || 'none'" :options="seriesOptions" :aria-label="t('reports.chart.series')" @update:model-value="setSeries" /></label>
        <label class="flex items-end gap-2 pb-1.5"><Switch :model-value="c.labels" :aria-label="t('reports.chart.valuesAria')" @update:model-value="(v) => set({ labels: !!v })" /><span class="text-sm">{{ t('reports.chart.values') }}</span></label>
      </div>
    </template>
    <p class="text-xs text-muted-foreground">{{ t('reports.chart.note') }}</p>
  </div>
</template>
