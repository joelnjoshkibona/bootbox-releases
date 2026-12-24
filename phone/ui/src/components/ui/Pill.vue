<script setup lang="ts">
/** A small status pill (phone kit Pill): rounded-md, 11px; `round` for ages and counts. */
withDefaults(defineProps<{ tone?: 'success' | 'warning' | 'destructive' | 'muted' | 'primary'; dot?: boolean; round?: boolean }>(), { tone: 'muted' })
const TONE = { success: 'bg-success/15 text-success', warning: 'bg-warning/15 text-warning', destructive: 'bg-destructive/10 text-destructive', muted: 'bg-muted text-muted-foreground', primary: 'bg-primary/10 text-primary' }
</script>

<template>
  <span :class="['inline-flex shrink-0 items-center gap-1 whitespace-nowrap px-1.5 py-0.5 text-[11px] font-medium', round ? 'rounded-full px-2' : 'rounded-md', TONE[tone]]"><span v-if="dot" class="h-1.5 w-1.5 rounded-full bg-current"></span><slot /></span>
</template>
