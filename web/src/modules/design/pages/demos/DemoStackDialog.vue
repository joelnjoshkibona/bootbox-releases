<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { openModal } from '@/app/composables/useModal'
import Self from '@/modules/design/pages/demos/DemoStackDialog.vue'

// Opened by ModalHostDemo: each one can open another on top, to show the stack.
const props = withDefaults(defineProps<{ open?: boolean; level?: number }>(), { level: 1 })
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
</script>

<template>
  <AppDialog :open="open" size="sm" :title="`Dialog ${level}`" description="Escape closes only the top-most one." @update:open="emit('update:open', $event)">
    <p class="text-sm text-muted-foreground">Opened through the modal host. Stack depth: {{ level }}.</p>
    <template #footer>
      <Button @click="openModal(Self, { level: props.level + 1 })">Open another</Button>
    </template>
  </AppDialog>
</template>
