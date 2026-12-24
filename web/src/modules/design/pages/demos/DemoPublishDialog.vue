<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'

// Opened by DialogDemo through the modal host.
defineProps<{ open?: boolean }>()
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
</script>

<template>
  <AppDialog :open="open" title="Publish version 4" description="Users mid-attempt finish on the version they started." @update:open="emit('update:open', $event)">
    <template #footer><Button @click="emit('update:open', false)">Publish</Button></template>
  </AppDialog>
</template>
