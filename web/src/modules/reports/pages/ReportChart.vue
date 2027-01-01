<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { useDrawIn } from '@/components/app/motion'
import { useTheme } from '@/app/composables/useTheme'
import { computed, nextTick, onBeforeUnmount, ref, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type * as HighchartsNS from 'highcharts'
import { reportsClient } from '@/modules/reports/pages/client'
import { loadHighcharts } from '@/modules/reports/pages/highcharts'
import { categoryLabel, formatCell, type ChartResult, type ChartState, type ReportDefinition } from '@/modules/reports/pages/report'

/*
 * A report's chart: Highcharts only, over every row the view's filters match (the server computes the figures, GET
 * …/chart), stacked for a split column, bar or area. Its settings are in the report's panel; pictures (PNG, SVG, PDF) and
 * its data (CSV) are made in the browser by Highcharts' offline exporting, from the report's Export menu.
 */
const props = defineProps<{ def: ReportDefinition; settings: ChartState; query: Record<string, unknown>; reload: number }>()
const { t, locale } = useI18n()
const { isDark } = useTheme()

const c = computed(() => props.settings)
const field = (key: string) => props.def.fields.find((f) => f.key === key)
const xField = computed(() => field(c.value.x))
const isKpi = computed(() => c.value.type === 'kpi')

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
const isPhone = () => window.innerWidth < 640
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
  const series = type === 'pie'
    ? [{ type: 'pie', name: d.series[0] ? seriesName(d.series[0]) : '', data: cats.map((name, i) => ({ name, y: d.series[0]?.data[i] ?? 0 })) }]
    : d.series.map((s) => ({ type, name: seriesName(s), data: type === 'scatter' ? s.data.map((v, i) => [i, v]) : s.data }))
  const opts = {
    chart: { type, backgroundColor: 'transparent', style: { fontFamily: 'inherit' }, height: isPhone() ? 210 : 320 },
    colors,
    title: { text: undefined }, // the line above the chart says it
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

/* ---- downloads, made in the browser: the page's Export menu asks for them */
const ready = computed(() => !isKpi.value && !!data.value?.categories.length)
function download(id: string) {
  if (!chart) return
  const ch = chart as unknown as { downloadCSV(): void; exportChartLocal(o: { type: string }): void }
  if (id === 'csv') ch.downloadCSV()
  else ch.exportChartLocal({ type: { png: 'image/png', svg: 'image/svg+xml', pdf: 'application/pdf' }[id as 'png' | 'svg' | 'pdf'] })
  toast(t('reports.chart.downloaded'), t('reports.chart.downloadedBody', { format: id.toUpperCase() }), 'Download')
}
const kpiText = computed(() => {
  const y = c.value.ys[0]
  const f = y ? field(y.key) : undefined
  return f && kpi.value !== null ? formatCell(f, kpi.value, locale.value) : '–'
})
const reflow = () => chart?.reflow()
defineExpose({ download, ready, reflow })
</script>

<template>
  <!-- One column that may be narrower than the drawing in it, or the chart would keep its width when the panel opens beside it. -->
  <div class="grid min-w-0 grid-cols-[minmax(0,1fr)] content-start gap-2">
    <p v-if="failed" class="rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive" role="alert">{{ failed === 'library' ? t('reports.chart.libraryFailed') : t('reports.chart.dataFailed') }}</p>
    <div v-if="isKpi" class="grid min-h-[210px] sm:min-h-[320px] place-items-center rounded-lg border bg-muted/30 py-10 text-center" data-testid="chart-kpi">
      <div>
        <p class="text-xs text-muted-foreground">{{ c.ys[0] ? t('reports.viewer.aggOf', { agg: t(`reports.agg.${c.ys[0].agg}`), field: (field(c.ys[0].key)?.label ?? '').toLowerCase() }) : '' }}</p>
        <p class="tnum mt-1 text-3xl font-semibold">{{ kpiText }}</p>
      </div>
    </div>
    <div v-show="!isKpi" class="relative min-h-[210px] sm:min-h-[320px]">
      <div ref="el" class="min-h-[210px] sm:min-h-[320px]" data-testid="chart" role="img" :aria-label="t('reports.chart.aria', { name: def.name })" />
      <p v-if="data && !data.categories.length && !loadingData" class="absolute inset-0 grid place-items-center text-sm text-muted-foreground">{{ t('reports.chart.empty') }}</p>
    </div>
    <p v-if="data?.truncated" class="text-xs text-muted-foreground">{{ t('reports.chart.truncated') }}</p>
  </div>
</template>
