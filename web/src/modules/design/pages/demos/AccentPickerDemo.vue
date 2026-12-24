<script setup lang="ts">
import { ref } from 'vue'
import { AccentPicker } from '@/components/app/accent-picker'

// Settings › Brand color: a bright yellow is darkened for readability, and the picker says so.
const accent = ref('#ffd400')
const compact = ref('teal')
</script>

<template>
  <div class="grid gap-6">
    <AccentPicker v-model="accent" id-prefix="ds-acc" />
    <div class="grid gap-2 border-t pt-4">
      <p class="text-xs font-medium text-muted-foreground">Compact (create organization)</p>
      <AccentPicker v-model="compact" compact id-prefix="ds-acc-c" />
    </div>
  </div>
</template>
