<script setup lang="ts">
import { computed, provide } from 'vue'
import { rowLabelKey } from '@/components/ui/rowLabel'

/** A label and its value on one line (phone kit Row), inside a Card, a hairline between rows. A value in it may name itself by the label (a file
 * opened full screen is titled "Photo", not "File"). */
const props = defineProps<{ k: string; v?: string | number; mono?: boolean }>()
provide(rowLabelKey, computed(() => props.k))
</script>

<template>
  <!-- A faint label and a bright value, a hairline between rows; a value too long to sit beside its label
       moves under it (right-aligned), whole, never broken mid-word -->
  <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-0.5 border-b py-2.5 text-sm last:border-b-0">
    <span class="text-muted-foreground">{{ k }}</span>
    <span :class="['ml-auto min-w-0 text-right font-medium text-foreground [overflow-wrap:anywhere]', mono ? 'font-mono text-sm' : '']"><slot>{{ v }}</slot></span>
  </div>
</template>
