<script setup lang="ts">
import { RichText } from '@/components/app/rich-text'
import { ref } from 'vue'

// Prototype DS_COMPONENTS "Rich text".
const rich = ref('<p>Entrance faces <strong>Sokoine Road</strong>.</p><ul><li>Parking behind the building</li></ul>')
</script>

<template>
  <div class="grid max-w-lg gap-2">
    <RichText v-model="rich" label="Directions" :max="300" />
    <details class="text-xs text-muted-foreground">
      <summary class="cursor-pointer">Saved HTML</summary>
      <code class="mt-1 block whitespace-pre-wrap break-all rounded bg-muted p-2 font-mono">{{ rich }}</code>
    </details>
  </div>
</template>
