<script setup lang="ts">
/** A day's heading in a list: the day on the left, its count and total on the right. */
defineProps<{ day: string; note?: string }>()
</script>

<template>
  <div class="mb-1.5 flex items-baseline justify-between px-1"><h3 class="text-sm font-semibold">{{ day }}</h3><span v-if="note" class="text-xs text-muted-foreground tnum">{{ note }}</span></div>
</template>
