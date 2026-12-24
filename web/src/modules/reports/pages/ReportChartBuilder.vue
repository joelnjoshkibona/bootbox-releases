<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { useDrawIn } from '@/components/app/motion'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { DropdownMenu, type MenuItem } from '@/components/ui/dropdown-menu'
import { Icon } from '@/components/ui/icon'
import { Select } from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import { useTheme } from '@/app/composables/useTheme'
import { computed, nextTick, onBeforeUnmount, ref, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type * as HighchartsNS from 'highcharts'
import { reportsClient } from '@/modules/reports/pages/client'
import { loadHighcharts } from '@/modules/reports/pages/highcharts'
import { AGGREGATES, CHART_TYPES, categoryLabel, formatCell, groupFields, numberFields, type Bucket, type ChartResult, type ChartState, type ChartType, type ReportDefinition } from '@/modules/reports/pages/report'

/*
 * The chart builder (prototype ReportPage's chart card): Highcharts only, over every row the view's filters
 * match (the server computes the figures, GET …/chart): type (column, bar, line, area, pie, scatter, one number), the X
 * axis (a groupable field; a date by day, week or month), measures with their aggregate, a split by a series (stacked
 * for column, bar and area), top N largest first and values on or off; a live preview. Pictures (PNG, SVG, PDF) and
 * the chart's data (CSV) are made in the browser by Highcharts' offline exporting. The chart is saved with the view.
 */
const props = defineProps<{ def: ReportDefinition; modelValue: ChartState; query: Record<string, unknown>; reload: number }>()
const emit = defineEmits<{ 'update:modelValue': [value: ChartState] }>()
const { t, locale } = useI18n()
const { isDark } = useTheme()

const c = computed(() => props.modelValue)
const set = (patch: Partial<ChartState>) => emit('update:modelValue', { ...c.value, ...patch })
const field = (key: string) => props.def.fields.find((f) => f.key === key)
const xField = computed(() => field(c.value.x))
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

/* ---- the figures: the server's, for the view's filters; one number comes from the aggregate */
const data = shallowRef<ChartResult | null>(null)
const kpi = ref<number | null>(null)
const failed = ref<'' | 'data' | 'library'>('')
const loadingData = ref(false)
let ctrl: AbortController | null = null
let timer: ReturnType<typeof setTimeout> | undefined
async function fetchData() {
  ctrl?.abort()
  const ctl = (ctrl = new AbortController())
  const y = c.value.ys[0]
  if (!c.value.x || !y) {
    data.value = null
    kpi.value = null
    return
  }
  loadingData.value = true
  try {
    if (isKpi.value) {
      const agg = await reportsClient.aggregate(props.def.key, { ...props.query, aggs: { [y.key]: y.agg } }, ctl.signal)
      if (ctl.signal.aborted) return
      kpi.value = agg.totals[y.key]?.value ?? null
      data.value = null
    } else {
      const d = await reportsClient.chart(props.def.key, props.query, c.value, ctl.signal)
      if (ctl.signal.aborted) return
      data.value = d
    }
    failed.value = ''
  } catch {
    if (!ctl.signal.aborted) failed.value = 'data'
  } finally {
    if (ctrl === ctl) loadingData.value = false
  }
}
watch(() => [JSON.stringify(c.value), JSON.stringify(props.query), props.reload], () => {
  clearTimeout(timer)
  timer = setTimeout(() => void fetchData(), 120)
}, { immediate: true })

/* ---- drawing */
const el = ref<HTMLElement | null>(null)
const seen = useDrawIn(el)
let chart: HighchartsNS.Chart | null = null
let last = { type: '', stack: '', dark: false }
const css = (v: string) => getComputedStyle(document.documentElement).getPropertyValue(v).trim()
const hsl = (v: string, fallback: string) => (css(v) ? `hsl(${css(v)})` : fallback)

function seriesName(s: ChartResult['series'][number]): string {
  if (s.name !== null) return categoryLabel(field(c.value.series), s.name, c.value.bucket, t('reports.chart.none'), locale.value)
  return t('reports.viewer.aggOf', { agg: t(`reports.agg.${s.agg}`), field: (field(s.key)?.label ?? s.key).toLowerCase() })
}

async function draw() {
  if (!el.value || !seen.value || isKpi.value || !data.value) return
  let H
  try {
    H = await loadHighcharts()
  } catch {
    failed.value = 'library'
    return
  }
  if (!el.value || !data.value) return
  const d = data.value
  const fg = getComputedStyle(document.body).color
  const muted = hsl('--muted-foreground', fg)
  const grid = hsl('--border', '#e5e7eb')
  const colors = ['--c1', '--c2', '--c3', '--c4', '--c5'].map(css).filter(Boolean)
  const cats = d.categories.map((v) => categoryLabel(xField.value, v, c.value.bucket, t('reports.chart.none'), locale.value))
  const measure = field(c.value.ys[0]?.key ?? '')
  const fmt = (v: number) => (measure ? formatCell(measure, v, locale.value) : String(v))
  const stack = c.value.series && ['column', 'bar', 'area'].includes(c.value.type) ? 'normal' : undefined
  const type = c.value.type
  const title = d.series.length ? `${c.value.series ? seriesName({ ...d.series[0], name: null }) : seriesName(d.series[0])} · ${(xField.value?.label ?? '').toLowerCase()}` : ''
  const series = type === 'pie'
    ? [{ type: 'pie', name: d.series[0] ? seriesName(d.series[0]) : '', data: cats.map((name, i) => ({ name, y: d.series[0]?.data[i] ?? 0 })) }]
    : d.series.map((s) => ({ type, name: seriesName(s), data: type === 'scatter' ? s.data.map((v, i) => [i, v]) : s.data }))
  const opts = {
    chart: { type, backgroundColor: 'transparent', style: { fontFamily: 'inherit' }, height: 320 },
    colors,
    title: { text: title, style: { color: fg, fontSize: '13px', fontWeight: '600' } },
    credits: { enabled: false },
    legend: { enabled: d.series.length > 1 || type === 'pie', itemStyle: { color: fg, fontWeight: '500' } },
    xAxis: { categories: cats, labels: { style: { color: muted } }, lineColor: grid, tickColor: grid },
    yAxis: { title: { text: null }, gridLineColor: grid, labels: { style: { color: muted } } },
    tooltip: { pointFormatter(this: { y?: number; series: { name: string } }) { return `${this.series.name}: <b>${fmt(Number(this.y ?? 0))}</b><br/>` } },
    plotOptions: {
      series: { stacking: stack, dataLabels: { enabled: c.value.labels, style: { color: fg, textOutline: 'none', fontWeight: '500' }, formatter(this: { y?: number }) { return fmt(Number(this.y ?? 0)) } } },
      pie: { dataLabels: { enabled: true, style: { color: fg, textOutline: 'none' } } },
    },
    series,
    exporting: { enabled: false, fallbackToExportServer: false, filename: props.def.name.toLowerCase().replace(/[^a-z0-9]+/g, '-') },
    accessibility: { enabled: true, description: t('reports.chart.aria', { name: props.def.name }) },
    lang: { noData: t('reports.chart.empty') },
  } as unknown as HighchartsNS.Options
  // the same kind of chart moves to its new numbers; a new kind draws in; a theme change redraws still.
  const themeOnly = !!chart && last.dark !== isDark.value && last.type === type
  if (chart && !themeOnly && last.type === type && last.stack === String(stack)) chart.update(opts, true, true)
  else {
    chart?.destroy()
    if (themeOnly) (opts.plotOptions as { series: Record<string, unknown> }).series.animation = false
    chart = H.chart(el.value, opts)
  }
  last = { type, stack: String(stack), dark: isDark.value }
}
watch(() => [data.value, seen.value, isDark.value, locale.value, c.value.labels], () => void nextTick(draw))
watch(isKpi, (k) => {
  if (k) {
    chart?.destroy()
    chart = null
  }
})
onBeforeUnmount(() => {
  ctrl?.abort()
  clearTimeout(timer)
  chart?.destroy()
})

/* ---- downloads, made in the browser */
const downloads = computed<MenuItem[]>(() => [
  { id: 'png', label: t('reports.chart.png'), icon: 'Image' },
  { id: 'svg', label: t('reports.chart.svg'), icon: 'PenTool' },
  { id: 'pdf', label: t('reports.chart.pdf'), icon: 'FileDown' },
  { separator: true },
  { id: 'csv', label: t('reports.chart.csv'), icon: 'FileText' },
])
function download(it: MenuItem) {
  if (!chart) return
  const ch = chart as unknown as { downloadCSV(): void; exportChartLocal(o: { type: string }): void }
  if (it.id === 'csv') ch.downloadCSV()
  else ch.exportChartLocal({ type: { png: 'image/png', svg: 'image/svg+xml', pdf: 'application/pdf' }[it.id as 'png' | 'svg' | 'pdf'] })
  toast(t('reports.chart.downloaded'), t('reports.chart.downloadedBody', { format: String(it.id).toUpperCase() }), 'Download')
}
const kpiText = computed(() => {
  const y = c.value.ys[0]
  const f = y ? field(y.key) : undefined
  return f && kpi.value !== null ? formatCell(f, kpi.value, locale.value) : '–'
})
</script>

<template>
  <Card class="min-w-0">
    <div class="grid gap-4 p-4 lg:grid-cols-[320px_minmax(0,1fr)]" data-testid="chart-builder">
      <div class="grid min-w-0 content-start gap-3">
        <div class="flex items-center justify-between gap-2">
          <h3 class="text-sm font-semibold">{{ t('reports.chart.title') }}</h3>
          <DropdownMenu :items="downloads" @select="download">
            <template #trigger><Button variant="outline" size="sm" :disabled="isKpi || !data || !data.categories.length"><Icon name="Download" :size="14" />{{ t('reports.chart.download') }}</Button></template>
          </DropdownMenu>
        </div>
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
      </div>
      <div class="grid min-w-0 content-start gap-2">
        <p v-if="failed" class="rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive" role="alert">{{ failed === 'library' ? t('reports.chart.libraryFailed') : t('reports.chart.dataFailed') }}</p>
        <div v-if="isKpi" class="grid min-h-[320px] place-items-center rounded-lg border bg-muted/30 py-10 text-center" data-testid="chart-kpi">
          <div>
            <p class="text-xs text-muted-foreground">{{ c.ys[0] ? t('reports.viewer.aggOf', { agg: t(`reports.agg.${c.ys[0].agg}`), field: (field(c.ys[0].key)?.label ?? '').toLowerCase() }) : '' }}</p>
            <p class="tnum mt-1 text-3xl font-semibold">{{ kpiText }}</p>
          </div>
        </div>
        <div v-show="!isKpi" class="relative min-h-[320px]">
          <div ref="el" class="min-h-[320px]" data-testid="chart" role="img" :aria-label="t('reports.chart.aria', { name: def.name })" />
          <p v-if="data && !data.categories.length && !loadingData" class="absolute inset-0 grid place-items-center text-sm text-muted-foreground">{{ t('reports.chart.empty') }}</p>
        </div>
        <p v-if="data?.truncated" class="text-xs text-muted-foreground">{{ t('reports.chart.truncated') }}</p>
        <p class="text-[11px] text-muted-foreground">{{ t('reports.chart.note') }}</p>
      </div>
    </div>
  </Card>
</template>
