import type * as HighchartsNS from 'highcharts'
import { reducedMotion } from '@/components/app/motion/motion'

/*
 * the chart builder uses Highcharts and nothing else, loaded only on report pages (this module is imported on
 * demand), with offline exporting (PNG, SVG, PDF and the chart's data made in the browser, never by an export server)
 * and its accessibility module on. One shared motion for every chart, none under reduced motion.
 *
 * Highcharts is free only for non-commercial use: a product run for a customer records its license in its decision
 * log.
 */
export type Highcharts = typeof HighchartsNS

type ModuleFactory = (h: Highcharts) => void
const factoryOf = (m: unknown): ModuleFactory => {
  const mod = m as { default?: unknown; factory?: unknown }
  return (typeof mod.default === 'function' ? mod.default : mod.factory) as ModuleFactory
}

/** The kit's chart motion (prototype chartMotion): series draw in, a changed chart moves to its new numbers. */
export function chartMotion(): HighchartsNS.Options {
  if (reducedMotion()) return { chart: { animation: false }, plotOptions: { series: { animation: false } } }
  const ease = (t: number) => 1 - Math.pow(1 - t, 3)
  return { chart: { animation: { duration: 500, easing: ease } }, plotOptions: { series: { animation: { duration: 700, easing: ease } } } }
}

let loading: Promise<Highcharts> | null = null

export function loadHighcharts(): Promise<Highcharts> {
  loading ??= (async () => {
    const H = (await import('highcharts')).default as unknown as Highcharts
    const [exporting, offline, data, a11y] = await Promise.all([
      import('highcharts/modules/exporting'),
      import('highcharts/modules/offline-exporting'),
      import('highcharts/modules/export-data'),
      import('highcharts/modules/accessibility'),
    ])
    for (const m of [exporting, offline, data, a11y]) factoryOf(m)(H)
    H.setOptions(chartMotion())
    H.setOptions({ lang: { numericSymbols: ['k', 'M', 'B', 'T'] } }) // its own third one is G; people read B on a money axis
    return H
  })().catch((e: unknown) => {
    loading = null
    throw e
  })
  return loading
}
