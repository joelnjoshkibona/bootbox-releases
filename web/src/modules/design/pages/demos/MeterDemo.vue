<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue'
import { Meter } from '@/components/app/motion'
import { Button } from '@/components/ui/button'

/*
 * Meter (prototype DS_COMPONENTS "Meter"): the fill of a percentage bar. Bars fill from 0 the first time they are in
 * view, staggered 40ms; Change moves them old → new; a column grows from its baseline; a live meter (a countdown)
 * starts at its value. The track is the caller's own element.
 */
const bars = ref([
  { label: 'Arusha Branch', value: 82 },
  { label: 'Moshi Branch', value: 64 },
  { label: 'Mwanza Branch', value: 41 },
  { label: 'Kariakoo Branch', value: 23 },
])
const columns = ref([30, 55, 80, 45, 65, 90, 40])
const left = ref(100)

function change() {
  bars.value = bars.value.map((b) => ({ ...b, value: Math.round(10 + Math.random() * 85) }))
  columns.value = columns.value.map(() => Math.round(15 + Math.random() * 80))
}

const timer = window.setInterval(() => (left.value = left.value <= 0 ? 100 : left.value - 5), 500)
onBeforeUnmount(() => window.clearInterval(timer))
</script>

<template>
  <div class="grid gap-5 sm:grid-cols-2">
    <div class="grid gap-2.5">
      <p class="text-xs font-medium text-muted-foreground">Bars (axis x)</p>
      <div v-for="(b, i) in bars" :key="b.label" class="grid gap-1">
        <div class="flex justify-between text-xs"><span>{{ b.label }}</span><span class="tabular-nums text-muted-foreground">{{ b.value }}%</span></div>
        <div class="h-2 overflow-hidden rounded-full bg-muted"><Meter :value="b.value" :delay="i * 40" fill="bg-primary" /></div>
      </div>
      <Button variant="outline" size="sm" class="mt-1 w-fit" @click="change">Change</Button>
    </div>
    <div class="grid content-start gap-2.5">
      <p class="text-xs font-medium text-muted-foreground">Columns (axis y)</p>
      <div class="flex h-24 items-end gap-2">
        <div v-for="(c, i) in columns" :key="i" class="flex h-full w-5 items-end overflow-hidden rounded-t bg-muted"><Meter :value="c" axis="y" :delay="i * 40" fill="bg-[var(--c1)]" /></div>
      </div>
      <p class="mt-2 text-xs font-medium text-muted-foreground">Live (instant): the code expires in {{ Math.ceil(left / 10) }}s</p>
      <div class="h-1.5 overflow-hidden rounded-full bg-muted"><Meter :value="left" instant fill="bg-warning" /></div>
    </div>
  </div>
</template>
