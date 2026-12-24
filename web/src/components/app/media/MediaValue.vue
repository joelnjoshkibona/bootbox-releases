<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import MediaThumb from '@/components/app/media/MediaThumb.vue'
import MediaViewer from '@/components/app/media/MediaViewer.vue'
import { useMediaStore } from '@/components/app/media/media'

/**
 * a record's media column on its details page or list: the file's thumbnail (or type icon) and name, from the
 * media uuid the record holds; a dash when there is none, the name alone while it loads.
 */
const props = withDefaults(defineProps<{ uuid?: string | null; size?: 'sm' | 'md'; named?: boolean; fill?: boolean; viewable?: boolean }>(), { uuid: null, size: 'md', named: true, fill: false, viewable: true })
const open = ref(false)
const { t } = useI18n()
const media = useMediaStore()
watch(
  () => props.uuid,
  (id) => id && media.load(id),
  { immediate: true },
)
const item = computed(() => {
  const e = props.uuid ? media.items[props.uuid] : undefined
  return e && e.state === 'ok' ? e.item : null
})
</script>

<template>
  <span v-if="!uuid" class="text-muted-foreground">–</span>
  <!-- fill: as wide as its container, the name under it (a record's picture) -->
  <span v-else :class="fill ? 'flex w-full min-w-0 flex-col items-start gap-2' : 'inline-flex min-w-0 items-center gap-2'" data-testid="media-value">
    <!-- The file opens in the viewer (preview, download); a click here never opens the row around it -->
    <button v-if="item && viewable" type="button" :class="['shrink-0 rounded-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring', fill ? 'w-full' : size === 'md' && 'w-20']" :aria-label="t('media.previewName', { name: item.name })" data-stop @click.stop="open = true"><MediaThumb :m="item" :size="size" /></button>
    <!-- a medium thumbnail is as wide as what holds it: here 5rem, as before it opened anything (a button has no width of its own) -->
    <div v-else-if="item" :class="fill ? 'w-full' : size === 'md' && 'w-20'"><MediaThumb :m="item" :size="size" /></div>
    <button v-if="named && item && viewable" type="button" class="truncate text-left text-sm text-primary hover:underline" data-stop @click.stop="open = true">{{ item.name }}</button>
    <span v-else-if="named && item" class="truncate text-sm">{{ item.name }}</span>
    <MediaViewer v-if="item && viewable" v-model:open="open" :item="item" />
  </span>
</template>
