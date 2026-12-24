<script setup lang="ts">
import { AccentSwatches } from '@/components/app/accent-swatches'
import { ref } from 'vue'

// Settings › Branding: the organization accent.
const accent = ref('blue')
</script>

<template>
  <div class="grid gap-2">
    <AccentSwatches v-model="accent" />
    <p class="text-xs text-muted-foreground">Selected: {{ accent }}. Arrow keys move between swatches.</p>
  </div>
</template>
