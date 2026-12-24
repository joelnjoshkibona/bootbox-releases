<script setup lang="ts">
import { MediaViewer, type MediaItem } from '@/components/app/media'

// A library file's preview: the shared viewer (an image full size, a PDF as the document, Download).
defineProps<{ open?: boolean; item: MediaItem; date: string }>()
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
</script>

<template>
  <MediaViewer :open="open" :item="item" @update:open="emit('update:open', $event)" />
</template>
