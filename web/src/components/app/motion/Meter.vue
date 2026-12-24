<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useDrawIn } from '@/components/app/motion/useDrawIn'

/**
 * The fill of every percentage bar: 0 → value the first time it is in view (600ms), old → new when it changes.
 * `axis="y"` for columns; `delay` staggers the first fill (40ms steps, cap 12); `instant` for live meters that start
 * at their value (a countdown, an upload). The track (rounded, bg-muted) is the caller's; this is the fill (`fill`:
 * its color class; a computed color goes in `style`).
 */
const props = withDefaults(defineProps<{ value: number; axis?: 'x' | 'y'; duration?: number; delay?: number; ease?: string; instant?: boolean; fill?: string }>(), {
  axis: 'x',
  duration: 600,
  delay: 0,
  ease: 'var(--ease-standard)',
  fill: 'bg-primary',
})
const seen = props.instant ? ref(true) : useDrawIn()
const first = ref(!props.instant)
watch(seen, (v) => v && setTimeout(() => (first.value = false), props.duration + props.delay + 50), { immediate: true })
const style = computed(() => {
  const prop = props.axis === 'y' ? 'height' : 'width'
  const v = `${seen.value ? Math.max(0, Math.min(100, Number(props.value) || 0)) : 0}%`
  return { [prop]: v, transition: `${prop} ${props.duration}ms ${props.ease}${first.value && props.delay ? ` ${props.delay}ms` : ''}` }
})
</script>

<template>
  <span :class="['block rounded-[inherit]', axis === 'y' ? 'w-full' : 'h-full', fill]" :style="style" data-meter></span>
</template>
