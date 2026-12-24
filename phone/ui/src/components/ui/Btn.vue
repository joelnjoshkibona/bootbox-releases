<script setup lang="ts">
import { computed } from 'vue'

/** The button (phone kit Btn): `lg` is h-9 as the website's, `md` h-8. Variants: primary, outline, ghost, destructive, destructive-outline, soft. */
const props = withDefaults(defineProps<{ v?: 'primary' | 'outline' | 'ghost' | 'destructive' | 'destructive-outline' | 'soft'; size?: 'lg' | 'md'; disabled?: boolean; full?: boolean }>(), { v: 'primary', size: 'lg' })
const cls = computed(() => [
  { primary: 'bg-primary text-primary-foreground shadow-sm', outline: 'border border-input bg-background shadow-sm', ghost: '', destructive: 'bg-destructive text-white shadow-sm', 'destructive-outline': 'border border-destructive/40 text-destructive bg-background', soft: 'bg-primary/10 text-primary' }[props.v],
  props.size === 'lg' ? 'h-9 px-4 text-sm' : 'h-8 px-3 text-xs',
  props.full ? 'w-full' : '',
  props.disabled ? 'opacity-50' : '',
])
</script>

<template>
  <button type="button" :disabled="disabled" :class="['press inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md font-medium', cls]"><slot /></button>
</template>
