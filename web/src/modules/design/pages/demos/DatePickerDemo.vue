<script setup lang="ts">
import { DatePicker } from '@/components/app/date-picker'
import { ref } from 'vue'

// Prototype DS_COMPONENTS "Date picker".
const date = ref('2026-10-10')
</script>

<template>
  <div class="grid max-w-xs gap-2">
    <DatePicker v-model="date" label="Due date" />
    <p class="text-xs text-muted-foreground">Selected: {{ date || 'none' }}</p>
  </div>
</template>
