<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { Icon } from '@/components/ui/icon'
import Btn from '@/components/ui/Btn.vue'
import Sheet from '@/components/ui/Sheet.vue'
import { mediaFiles } from '@/app/data'
import { shareBlob } from '@/app/device/share'
import { toast } from '@/components/app/toast'

/*
 * A preview of a file, before it is sent or after: a
 * column's file on the phone, full screen: a photo as itself, any other file as its card; Share gives it to Android's
 * share list (WhatsApp, Files, email…). The phone's own copy before it is sent, or the server's after.
 */
const props = defineProps<{ open: boolean; value: string; title: string }>()
const emit = defineEmits<{ close: [] }>()
const { t } = useI18n()
const blob = ref<Blob | null>(null)
const url = ref<string | null>(null)
const failed = ref(false)
const sharing = ref(false)
const isImage = computed(() => !!blob.value?.type.startsWith('image/'))
const local = computed(() => props.value.startsWith('local:'))
const ext = (type: string) => ({ 'application/pdf': 'pdf', 'image/png': 'png', 'image/jpeg': 'jpg', 'image/webp': 'webp' })[type] ?? 'bin'

watch(
  () => [props.open, props.value] as const,
  async ([open, value]) => {
    if (!open) return
    blob.value = null
    url.value = null
    failed.value = false
    const got = await mediaFiles.url(value)
    if (!got || props.value !== value) return void (failed.value = !got)
    try {
      blob.value = await (await fetch(got)).blob()
      url.value = got
    } catch {
      failed.value = true
    }
  },
  { immediate: true },
)

async function share() {
  if (!blob.value) return
  sharing.value = true
  const name = `${props.title.replace(/[^A-Za-z0-9 ._-]/g, '').trim() || 'file'}.${ext(blob.value.type)}`
  const r = await shareBlob(blob.value, name, props.title)
  sharing.value = false
  if (r === 'failed') toast(t('pickers.shareFailed'), '', 'CircleAlert')
}
</script>

<template>
  <Sheet :open="open" :title="title" :sub="local ? t('pickers.notSent') : undefined" tall @close="emit('close')">
    <div class="grid min-h-[50vh] place-items-center p-3" data-testid="media-viewer">
      <img v-if="url && isImage" :src="url" :alt="title" class="max-h-[70vh] w-full rounded-lg object-contain" data-testid="media-viewer-image" />
      <div v-else-if="blob" class="grid justify-items-center gap-2 text-center" data-testid="media-viewer-card">
        <span class="grid h-16 w-16 place-items-center rounded-2xl bg-primary/10 text-primary"><Icon name="FileText" :size="28" /></span>
        <p class="text-sm font-medium">{{ title }}</p>
        <p class="text-xs text-muted-foreground">{{ t('pickers.opensInItsApp') }}</p>
      </div>
      <p v-else-if="failed" class="text-sm text-muted-foreground">{{ t('pickers.notOnPhone') }}</p>
      <div v-else class="skel h-64 w-full rounded-lg"></div>
    </div>
    <template #footer>
      <Btn v="primary" size="md" full :disabled="!blob || sharing" data-testid="media-viewer-share" @click="share"><Icon name="Share2" :size="16" />{{ t('pickers.share') }}</Btn>
    </template>
  </Sheet>
</template>
