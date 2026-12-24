<script setup lang="ts">
import { computed, shallowRef, watch, type Component } from 'vue'
import { icons } from '@/components/ui/icon/icons'

// Icons are referenced by Lucide name (menus.icon stores one), as in the prototype's <Icon name="…">.
// an icon the code names is in app.js and shows at once; one only data names loads on first use, with an empty
// box of the same size in its place meanwhile (data-icon-pending, which the visual tests wait for).
const props = withDefaults(defineProps<{ name: string; size?: number | string; strokeWidth?: number | string; fill?: string }>(), {
  size: 16,
  strokeWidth: 2,
  fill: 'none',
})

const fetched = shallowRef<{ name: string; c: Component | null } | null>(null)
const now = computed(() => icons.now(props.name))
const component = computed(() => now.value ?? (fetched.value?.name === props.name ? fetched.value.c : null))
const pending = computed(() => now.value === undefined && fetched.value?.name !== props.name)
const box = computed(() => (typeof props.size === 'number' || /^\d+(\.\d+)?$/.test(props.size) ? `${props.size}px` : props.size))

watch(
  () => props.name,
  (name) => {
    if (icons.now(name) !== undefined) return
    void icons.load(name).then((c) => {
      if (props.name === name) fetched.value = { name, c }
    })
  },
  { immediate: true },
)
</script>

<template>
  <component :is="component" v-if="component" :size="size" :stroke-width="strokeWidth" :fill="fill" class="shrink-0" aria-hidden="true" />
  <span v-else-if="pending" class="block shrink-0" :style="{ width: box, height: box }" data-icon-pending aria-hidden="true"></span>
</template>
