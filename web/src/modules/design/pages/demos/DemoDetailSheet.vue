<script setup lang="ts">
import { Sheet } from '@/components/ui/sheet'

// Opened by DialogDemo through the modal host.
defineProps<{ open?: boolean }>()
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
</script>

<template>
  <Sheet :open="open" title="Response detail" @update:open="emit('update:open', $event)">
    <div class="border-b p-5 pr-12"><h2 class="font-semibold">Response detail</h2><p class="mt-1 text-sm text-muted-foreground">Sheets hold long detail without leaving the page.</p></div>
    <div class="p-5 text-sm text-muted-foreground">Content scrolls here.</div>
  </Sheet>
</template>
