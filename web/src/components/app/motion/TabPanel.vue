<script setup lang="ts">
import { ref, watch } from 'vue'

/** A tab's content: a 120ms fade when the tab changes; nothing on first render. */
const props = defineProps<{ name: string }>()
const switched = ref(false)
watch(
  () => props.name,
  () => (switched.value = true),
)
</script>

<template>
  <div :key="name" :class="switched && 'tab-in'" data-tabpanel><slot /></div>
</template>
