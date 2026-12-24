<script setup lang="ts">
/** A product's initials tile in its color (phone kit Tile; tint 1-5 = --c1..--c5). */
const props = withDefaults(defineProps<{ name: string; tint?: number | null; size?: number }>(), { tint: null, size: 40 })
const initials = props.name.split(/\s+/).map((w) => w[0] ?? '').join('').slice(0, 2).toUpperCase()
</script>

<template>
  <span class="grid shrink-0 place-items-center rounded-md text-xs font-semibold" :style="{ width: size + 'px', height: size + 'px', background: `color-mix(in srgb, ${tint ? `var(--c${tint})` : 'var(--c-other)'} 16%, transparent)`, color: tint ? `var(--c${tint})` : 'var(--c-other)' }">{{ initials }}</span>
</template>
