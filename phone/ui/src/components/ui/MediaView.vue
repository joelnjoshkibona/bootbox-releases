<script setup lang="ts">
import { computed, inject, onBeforeUnmount, ref, watch } from 'vue'
import { rowLabelKey } from '@/components/ui/rowLabel'
import { useI18n } from 'vue-i18n'
import { Icon } from '@/components/ui/icon'
import { mediaFiles } from '@/app/data'
import MediaViewer from '@/components/ui/MediaViewer.vue'

/**
 * a media column's file as a thumbnail: the phone's own copy (`local:<id>`) or the server's (by its uuid, fetched
 * with the sign-in). With no signal a server file the phone has not seen shows as a placeholder.
 */
const props = withDefaults(defineProps<{ value?: string | null; size?: number; title?: string; viewable?: boolean }>(), { value: null, size: 64, title: '', viewable: true })
// a tap opens the file full screen, with Share
const open = ref(false)
// the viewer's title: the column's label (given, or the Row's it sits in), else "File"
const row = inject(rowLabelKey, null)
const name = computed(() => props.title || row?.value || t('pickers.file'))
const { t } = useI18n()
const url = ref<string | null>(null)
const missing = ref(false)
let made: string | null = null
const letGo = () => {
  if (made) URL.revokeObjectURL(made)
  made = null
}
watch(
  () => props.value,
  async (v) => {
    letGo()
    url.value = null
    missing.value = false
    if (!v) return
    const got = await mediaFiles.url(v)
    if (props.value !== v) return
    if (got?.startsWith('blob:')) made = got
    url.value = got
    missing.value = !got
  },
  { immediate: true },
)
onBeforeUnmount(letGo)
</script>

<template>
  <component :is="viewable ? 'button' : 'span'" v-if="value" :type="viewable ? 'button' : undefined" :aria-label="viewable ? t('pickers.open', { name }) : undefined" class="press grid shrink-0 place-items-center overflow-hidden rounded-lg border bg-muted" :style="{ width: `${size}px`, height: `${size}px` }" data-testid="media-view" @click.stop="viewable && (open = true)">
    <img v-if="url" :src="url" alt="" class="h-full w-full object-cover" @error="missing = true" />
    <Icon v-else name="Image" :size="Math.round(size / 3)" class="text-muted-foreground" :aria-label="missing ? t('pickers.notOnPhone') : undefined" />
  </component>
  <MediaViewer v-if="value && viewable" :open="open" :value="value" :title="name" @close="open = false" />
</template>
