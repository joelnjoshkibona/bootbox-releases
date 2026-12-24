<script setup lang="ts">
import { computed, ref } from 'vue'
import { Meter } from '@/components/app/motion'
import { Button } from '@/components/ui/button'

/*
 * Charts (prototype DS_COMPONENTS "Charts"): the chart card pattern for small charts drawn in HTML and SVG (a report's
 * charts are Highcharts, on its own page). Bars at most 20px thick with a rounded end, the palette c1–c5 then gray
 * "Other", labels and values in text colors, a tooltip on every mark, and a table view always one click away.
 */
const data = [
  { label: 'Arusha Branch', value: 42 },
  { label: 'Moshi Branch', value: 31 },
  { label: 'Mwanza Branch', value: 18 },
  { label: 'Kariakoo Branch', value: 12 },
  { label: 'Mlimani City Branch', value: 9 },
  { label: 'Shinyanga Branch', value: 4 },
  { label: 'Moshi Warehouse', value: 2 },
]
const COLORS = ['var(--c1)', 'var(--c2)', 'var(--c3)', 'var(--c4)', 'var(--c5)']
const table = ref(false)
const max = Math.max(...data.map((d) => d.value))
const total = data.reduce((s, d) => s + d.value, 0)
/** Five slices at most: the rest are one gray "Other". */
const slices = computed(() => {
  const top = data.slice(0, 5).map((d, i) => ({ ...d, color: COLORS[i] }))
  const rest = data.slice(5).reduce((s, d) => s + d.value, 0)
  return rest ? [...top, { label: 'Other', value: rest, color: 'var(--c-other)' }] : top
})
const R = 15.9155 // a circle of circumference 100, so a slice's dash is its percent
const arcs = computed(() => {
  let at = 0
  return slices.value.map((s) => {
    const pct = (s.value / total) * 100
    const a = { ...s, pct, dash: `${pct} ${100 - pct}`, offset: 25 - at }
    at += pct
    return a
  })
})
</script>

<template>
  <div class="grid gap-3">
    <div class="flex items-center justify-between">
      <p class="text-sm font-medium">Users by branch</p>
      <Button variant="ghost" size="sm" @click="table = !table">{{ table ? 'Chart' : 'Table' }}</Button>
    </div>
    <table v-if="table" class="w-full max-w-md text-sm">
      <thead><tr class="text-left text-xs text-muted-foreground"><th class="py-1 font-medium">Branch</th><th class="py-1 text-right font-medium">Users</th></tr></thead>
      <tbody><tr v-for="d in data" :key="d.label" class="border-t"><td class="py-1.5">{{ d.label }}</td><td class="py-1.5 text-right tabular-nums">{{ d.value }}</td></tr></tbody>
    </table>
    <div v-else class="grid gap-6 sm:grid-cols-[minmax(0,1fr)_auto]">
      <div class="grid content-start gap-2">
        <div v-for="(d, i) in data.slice(0, 5)" :key="d.label" class="grid grid-cols-[9rem_minmax(0,1fr)_2rem] items-center gap-2 text-xs" :title="`${d.label}: ${d.value} users`">
          <span class="truncate">{{ d.label }}</span>
          <div class="h-3.5 overflow-hidden rounded-r-[4px]"><Meter :value="(d.value / max) * 100" :delay="i * 40" :duration="700" fill="rounded-r-[4px] bg-[var(--c1)]" /></div>
          <span class="text-right tabular-nums text-muted-foreground">{{ d.value }}</span>
        </div>
      </div>
      <div class="flex items-center gap-4">
        <svg viewBox="0 0 42 42" class="size-28" role="img" aria-label="Users by branch, as a donut">
          <circle v-for="a in arcs" :key="a.label" :r="R" cx="21" cy="21" fill="none" :stroke="a.color" stroke-width="6" :stroke-dasharray="a.dash" :stroke-dashoffset="a.offset"><title>{{ a.label }}: {{ a.value }} ({{ Math.round(a.pct) }}%)</title></circle>
          <text x="21" y="23" text-anchor="middle" class="fill-foreground text-[6px] font-semibold">{{ total }}</text>
        </svg>
        <ul class="grid gap-1 text-xs">
          <li v-for="a in arcs" :key="a.label" class="flex items-center gap-1.5"><span class="size-2 rounded-full" :style="{ background: a.color }" />{{ a.label }}</li>
        </ul>
      </div>
    </div>
  </div>
</template>
