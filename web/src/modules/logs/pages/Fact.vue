<script setup lang="ts">
import { Icon } from '@/components/ui/icon'

// One label and value of a details card (same markup as the export page's facts).
defineProps<{ label: string; icon?: string }>()
</script>

<template>
  <div class="min-w-0">
    <dt class="flex items-center gap-1.5 text-xs text-muted-foreground"><Icon v-if="icon" :name="icon" :size="13" />{{ label }}</dt>
    <dd class="mt-1 min-w-0 break-words text-sm font-medium"><slot>–</slot></dd>
  </div>
</template>
