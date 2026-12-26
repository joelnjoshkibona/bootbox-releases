<script setup lang="ts" generic="R extends { uuid: string }">
import MediaView from '@/components/ui/MediaView.vue'

/**
 * A gallery module's list on the phone (`"list": "grid"`): its records as photos, three across,
 * each with its caption under it. A tap on the caption opens the record; a tap on the photo opens it full size.
 */
defineProps<{ rows: R[]; photo: (row: R) => string | null | undefined; caption: (row: R) => string; testid?: string }>()
const emit = defineEmits<{ open: [row: R] }>()
</script>

<template>
  <ul class="grid grid-cols-3 gap-2" :data-testid="testid">
    <li v-for="row in rows" :key="row.uuid" class="grid min-w-0 gap-1">
      <MediaView v-if="photo(row)" :value="photo(row)" :size="104" :title="caption(row)" class="!h-auto !w-full aspect-square" />
      <button v-else type="button" class="press grid aspect-square w-full place-items-center rounded-lg border border-dashed text-muted-foreground" :aria-label="caption(row)" @click="emit('open', row)">–</button>
      <button type="button" class="press min-w-0 break-words text-left text-xs font-medium" data-testid="photo-grid-caption" @click="emit('open', row)">{{ caption(row) }}</button>
    </li>
  </ul>
</template>
