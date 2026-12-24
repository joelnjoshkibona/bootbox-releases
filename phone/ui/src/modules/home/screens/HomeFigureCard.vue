<script setup lang="ts">
import type { HomeFigure } from '@/app/backend'
import { formatAmount } from '@/app/lib/numbers'
import { Icon } from '@/components/ui/icon'
import { computed } from 'vue'

/** One figure on Home (prototype Kpi): what it counts, the number, its change with an arrow as well as a color, and a line. */
const props = defineProps<{ figure: HomeFigure }>()
const value = computed(() => (typeof props.figure.value === 'number' ? formatAmount(props.figure.value, 2) : props.figure.value))
const trend = computed(() => props.figure.trend || 0)
</script>

<template>
  <div class="rise min-w-0 rounded-xl border bg-card p-4" :data-figure="figure.key">
    <div class="flex items-start justify-between gap-2">
      <p class="min-w-0 break-words text-xs text-muted-foreground">{{ figure.label }}</p>
      <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-primary/10 text-primary"><Icon :name="figure.icon" :size="16" /></span>
    </div>
    <p class="mt-2 break-words text-2xl font-bold leading-tight tracking-tight tnum">{{ value }}</p>
    <p v-if="trend || figure.hint" class="mt-0.5 flex flex-wrap items-center gap-x-1 text-xs text-muted-foreground">
      <span v-if="trend" :class="['flex items-center gap-0.5 font-semibold tnum', trend > 0 ? 'text-success' : 'text-destructive']"><Icon :name="trend > 0 ? 'TrendingUp' : 'TrendingDown'" :size="13" />{{ trend > 0 ? '+' : '−' }}{{ formatAmount(Math.abs(trend), 1) }}%</span>
      <span v-if="figure.hint" class="min-w-0 break-words">{{ figure.hint }}</span>
    </p>
  </div>
</template>
