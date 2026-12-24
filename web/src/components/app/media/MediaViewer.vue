<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { FTYPE, fmtSize, saveMedia, typeOfName, useMediaSource, useMediaStore, type FileKind, type MediaItem } from '@/components/app/media/media'

/*
 * One viewer for a file wherever it shows, before or after it is uploaded — a form's picker (a file still on this device, or uploaded), an
 * Overview field, a list's thumbnail. An image full size, a PDF as the document itself, any other file as its card;
 * always Download (the library's copy, or this device's file before it is sent).
 */
const props = defineProps<{ open?: boolean; item?: MediaItem | null; file?: File | null }>()
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()
const source = useMediaSource()
const store = useMediaStore(source)

const name = computed(() => props.item?.name ?? props.file?.name ?? '')
const size = computed(() => props.item?.size ?? props.file?.size ?? 0)
const kind = computed<FileKind>(() => props.item?.type ?? typeOfName(name.value, props.file?.type ?? ''))
const src = ref<string | null>(null)
const failed = ref(false)
let local: string | null = null

function release() {
  if (local) URL.revokeObjectURL(local)
  local = null
}
watch(
  () => [props.open, props.item?.id, props.file] as const,
  ([open]) => {
    release()
    src.value = null
    failed.value = false
    if (!open) return
    if (props.file) {
      src.value = local = URL.createObjectURL(props.file) // before upload: this device's copy
    } else if (props.item && (kind.value === 'image' || kind.value === 'pdf')) {
      if (props.item.url) src.value = props.item.url
      else
        void store.thumb(props.item).then((url) => {
          src.value = url
          failed.value = !url
        })
    }
  },
  { immediate: true },
)
onBeforeUnmount(release)

async function download() {
  try {
    if (props.file && local) {
      const a = Object.assign(document.createElement('a'), { href: local, download: props.file.name })
      document.body.appendChild(a)
      a.click()
      a.remove()
    } else if (props.item) {
      await saveMedia(source, props.item)
      toast(t('media.downloading', { name: name.value }), t('media.downloadingHelp'), 'Download')
    }
  } catch {
    toast(t('media.downloadFailed', { name: name.value }), { tone: 'danger', icon: 'CircleAlert' })
  }
}
const description = computed(() => [t(`media.types.${kind.value}`), size.value ? fmtSize(size.value) : '', props.item?.by ? t('media.addedBy', { by: props.item.by }) : '', props.file ? t('media.notSent') : ''].filter(Boolean).join(' · '))
</script>

<template>
  <AppDialog kind="info" :open="open" :title="name" :description="description" size="3xl" @update:open="emit('update:open', $event)">
    <div class="grid min-h-[12rem] place-items-center overflow-hidden rounded-lg border bg-muted/30" data-testid="media-viewer">
      <img v-if="kind === 'image' && src" :src="src" :alt="name" class="max-h-[70dvh] w-auto max-w-full object-contain" data-testid="media-viewer-image" />
      <iframe v-else-if="kind === 'pdf' && src" :src="src" :title="name" class="h-[70dvh] w-full bg-background" data-testid="media-viewer-pdf"></iframe>
      <div v-else-if="(kind === 'image' || kind === 'pdf') && !src && !failed" class="h-48 w-full animate-pulse bg-muted" role="status" :aria-label="t('media.loadingPreview')"></div>
      <div v-else class="grid justify-items-center gap-2 p-8 text-center" data-testid="media-viewer-card">
        <span class="grid h-14 w-14 place-items-center rounded-xl bg-primary/10 text-primary"><Icon :name="FTYPE[kind].icon" :size="26" /></span>
        <p class="max-w-full truncate text-sm font-medium">{{ name }}</p>
        <p class="text-xs text-muted-foreground">{{ failed ? t('media.noPreview') : t('media.previewOnDownload') }}</p>
      </div>
    </div>
    <template #footer>
      <Button data-testid="media-viewer-download" @click="download"><Icon name="Download" :size="14" />{{ t('media.download') }}</Button>
    </template>
  </AppDialog>
</template>
