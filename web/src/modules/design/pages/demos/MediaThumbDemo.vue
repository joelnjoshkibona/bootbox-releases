<script setup lang="ts">
import { MediaThumb, type MediaItem } from '@/components/app/media'

const files: (Pick<MediaItem, 'name' | 'type'> & Partial<MediaItem>)[] = [
  { name: 'shop-front.jpg', type: 'image', art: 2 },
  { name: 'shelf-stationery.jpg', type: 'image', art: 1 },
  { name: 'price-list-2026.pdf', type: 'pdf' },
  { name: 'stock-count-sheet.xlsx', type: 'sheet' },
  { name: 'receiving-stock-howto.mp4', type: 'video' },
]
</script>

<template>
  <div class="grid gap-4">
    <div class="flex flex-wrap items-center gap-3"><MediaThumb v-for="f in files" :key="f.name" :m="f" size="sm" /></div>
    <div class="flex flex-wrap items-center gap-3"><MediaThumb v-for="f in files" :key="f.name" :m="f" /></div>
  </div>
</template>
