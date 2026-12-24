<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { Icon } from '@/components/ui/icon'
import Btn from '@/components/ui/Btn.vue'
import MediaView from '@/components/ui/MediaView.vue'
import { mediaFiles } from '@/app/data'
import { chooseFile, takePhoto } from '@/app/device/photo'

/**
 * a media column on the phone: Camera and Files, a thumbnail, Take another and Remove. The value is what the
 * column holds: the server's media uuid (connected: uploaded at once) or `local:<id>` (kept on the phone; in sync mode
 * sent after the record). Never a native file input in the form itself.
 */
const props = withDefaults(defineProps<{ modelValue: string | null | undefined; label: string; accept?: 'image' | 'any'; nullable?: boolean; disabled?: boolean; testid?: string }>(), {
  accept: 'image',
  nullable: true,
  disabled: false,
  testid: undefined,
})
const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>()
const { t } = useI18n()
const busy = ref(false)
const problem = ref('')

async function get(from: 'camera' | 'gallery' | 'files') {
  problem.value = ''
  busy.value = true
  try {
    const file = from === 'files' && props.accept === 'any' ? await chooseFile() : await takePhoto(from === 'camera' ? 'camera' : 'gallery')
    if (!file) return
    emit('update:modelValue', await mediaFiles.put(file))
  } catch (e) {
    problem.value = (e as { code?: string }).code?.startsWith('CAMERA') ? t('pickers.cameraFailed') : t('pickers.fileFailed')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="grid gap-2" :data-testid="testid" :aria-label="label">
    <div class="flex items-center gap-3">
      <MediaView v-if="modelValue" :value="modelValue" :size="72" :title="label" />
      <span v-else class="grid h-[72px] w-[72px] shrink-0 place-items-center rounded-lg border border-dashed text-muted-foreground"><Icon name="ImagePlus" :size="22" /></span>
      <div class="grid min-w-0 flex-1 gap-2">
        <div class="flex gap-2">
          <Btn v="outline" size="md" class="flex-1" :disabled="disabled || busy" data-testid="media-camera" @click="get('camera')"><Icon name="Camera" :size="16" />{{ modelValue ? t('pickers.retake') : t('pickers.camera') }}</Btn>
          <Btn v="outline" size="md" class="flex-1" :disabled="disabled || busy" data-testid="media-files" @click="get(accept === 'any' ? 'files' : 'gallery')"><Icon name="FolderOpen" :size="16" />{{ t('pickers.files') }}</Btn>
        </div>
        <button v-if="modelValue && nullable && !disabled" type="button" class="press self-start text-sm text-destructive" data-testid="media-remove" @click="emit('update:modelValue', null)">{{ t('pickers.remove') }}</button>
        <p v-else-if="!modelValue" class="text-xs text-muted-foreground">{{ t('pickers.noFile') }}</p>
      </div>
    </div>
    <p v-if="problem" class="text-sm text-destructive" role="status">{{ problem }}</p>
  </div>
</template>
