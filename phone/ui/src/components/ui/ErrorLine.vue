<script setup lang="ts">
/** A message under a field (phone kit): destructive, 12px. */
defineProps<{ show?: boolean }>()
</script>

<template><p v-if="show !== false" class="mt-1.5 text-xs text-destructive" role="alert"><slot /></p></template>
