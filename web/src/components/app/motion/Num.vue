<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { tween } from '@/components/app/motion/motion'
import { useDrawIn } from '@/components/app/motion/useDrawIn'

/**
 * A number that moves to its new value: 400ms ease-out, tabular figures. `count`: it also counts up from 0 the
 * first time it is in view (700ms, KPI tiles). Strings and first renders without `count` show as they are.
 */
const props = withDefaults(defineProps<{ value: number | string | null | undefined; format?: (n: number) => string; count?: boolean }>(), { format: undefined })
const isNum = (v: unknown): v is number => typeof v === 'number' && Number.isFinite(v)
const shown = ref<number | string | null | undefined>(props.count && isNum(props.value) ? 0 : props.value)
let cancel = () => {}
const round = (from: number, to: number, v: number) => (Number.isInteger(from) && Number.isInteger(to) ? Math.round(v) : Math.round(v * 100) / 100)
const run = (from: number, to: number, ms: number) => {
  cancel()
  cancel = tween(from, to, ms, (v) => (shown.value = v === to ? to : round(from, to, v)))
}
if (props.count) {
  const seen = useDrawIn()
  watch(seen, (v) => v && isNum(props.value) && run(0, props.value, 700), { immediate: true })
}
watch(
  () => props.value,
  (to, from) => {
    if (!isNum(to) || !isNum(from) || to === from) {
      cancel()
      shown.value = to
      return
    }
    run(isNum(shown.value) ? shown.value : from, to, 400)
  },
)
onBeforeUnmount(() => cancel())
const text = computed(() => (isNum(shown.value) && props.format ? props.format(shown.value) : shown.value))
</script>

<template>
  <span class="tnum" data-num>{{ text }}</span>
</template>
