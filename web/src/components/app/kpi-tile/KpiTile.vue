<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { cn } from '@/app/lib/utils'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import FitFigure from '@/components/app/kpi-tile/FitFigure.vue'
import { tween, useDrawIn } from '@/components/app/motion'

/**
 * KPI tile (prototype dashboard tiles / KpiCard): label + 24px icon chip, a 24px tabular number,
 * drawn smaller when it is too long for the tile, then one muted line and/or a sparkline or meter in #footer. Rises in (.kpi); the number counts up over 700ms the first
 * time the tile is in view (after the page curtain opens), then moves to a new value over 400ms.
 * Strips: 2 columns on phones, 4 on desktop, never more than 4 tiles.
 */
const props = withDefaults(
  defineProps<{
    label: string
    value: string | number
    icon?: string
    hint?: string
    tone?: 'default' | 'warn' | 'danger'
    delay?: number
    decimals?: number
    suffix?: string
    /** Muted small text after the number: '/37' (count out of a total). */
    unit?: string
    /** Formats the number (while it counts up and at rest) instead of decimals + suffix: seconds as '12m 15s'. */
    format?: (n: number) => string
    class?: string
  }>(),
  { tone: 'default', delay: 0, suffix: '' },
)

const shown = ref(typeof props.value === 'number' ? 0 : NaN)
let cancel = () => {}
let timer: ReturnType<typeof setTimeout> | undefined
const counted = ref(false)

function animate(to: number, ms: number) {
  cancel()
  const from = Number.isFinite(shown.value) ? shown.value : 0
  cancel = tween(from, to, ms, (v) => (shown.value = v))
}

const seen = useDrawIn()
watch(
  seen,
  (v) => {
    if (!v || typeof props.value !== 'number') return
    timer = setTimeout(() => {
      counted.value = true
      animate(props.value as number, 700)
    }, props.delay)
  },
  { immediate: true },
)
watch(
  () => props.value,
  (v) => {
    if (typeof v !== 'number') return
    if (counted.value) animate(v, 400)
    // A tile drawn before its figure arrived ('–' first, the number from a later answer): count it up now. Without
    // this the first count never ran and the tile showed NaN.
    else if (seen.value) {
      clearTimeout(timer)
      counted.value = true
      animate(v, 700)
    }
  },
)
onBeforeUnmount(() => {
  clearTimeout(timer)
  cancel()
})

const places = computed(() => props.decimals ?? (typeof props.value === 'number' ? (String(props.value).split('.')[1] ?? '').length : 0))
const show = (n: number) => (props.format ? props.format(n) : n.toFixed(places.value) + props.suffix)
const text = computed(() => (typeof props.value === 'number' ? show(shown.value) : props.value))
const finalText = computed(() => (typeof props.value === 'number' ? show(props.value) : props.value))
const chip = computed(() => (props.tone === 'warn' ? 'bg-warning/15 text-warning' : props.tone === 'danger' ? 'bg-destructive/10 text-destructive' : 'bg-primary/10 text-primary'))
</script>

<template>
  <div :class="cn('kpi rounded-xl border bg-card p-3.5 shadow-sm', $props.class)" :style="delay ? { animationDelay: delay + 'ms' } : undefined">
    <div class="flex items-center justify-between gap-1"><p class="truncate text-xs font-medium text-muted-foreground">{{ label }}</p><span v-if="icon" :class="['grid h-6 w-6 shrink-0 place-items-center rounded-md', chip]"><Icon :name="icon" :size="13" /></span></div>
    <div v-if="$slots.beside" class="mt-1.5 flex items-end justify-between gap-2"><p class="min-w-0 flex-1 text-2xl font-semibold tabular-nums"><FitFigure :text="`${finalText}${unit ?? ''}`" aria-hidden="true">{{ text }}<span v-if="unit" class="text-[.58em] font-normal text-muted-foreground">{{ unit }}</span></FitFigure><span class="sr-only">{{ finalText }}{{ unit }}</span></p><slot name="beside" /></div>
    <p v-else class="mt-1.5 text-2xl font-semibold tabular-nums"><FitFigure :text="`${finalText}${unit ?? ''}`" aria-hidden="true">{{ text }}<span v-if="unit" class="text-[.58em] font-normal text-muted-foreground">{{ unit }}</span></FitFigure><span class="sr-only">{{ finalText }}{{ unit }}</span></p>
    <div v-if="hint || $slots.footer" class="mt-1 flex items-end justify-between gap-2"><p v-if="hint" class="text-[11px] text-muted-foreground">{{ hint }}</p><slot name="footer" /></div>
    <slot />
  </div>
</template>
