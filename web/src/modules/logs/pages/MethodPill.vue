<script setup lang="ts">
// An HTTP method as a small mono pill (GET, POST …). Neutral on purpose: the status pill carries the outcome.
defineProps<{ method: string }>()
</script>

<template>
  <span class="inline-flex shrink-0 items-center rounded-md bg-muted px-1.5 py-0.5 font-mono text-[11px] font-semibold text-foreground">{{ method }}</span>
</template>
