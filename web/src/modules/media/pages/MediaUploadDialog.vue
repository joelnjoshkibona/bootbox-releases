<script setup lang="ts">
import { FilePicker } from '@/components/app/media'
import { AppDialog } from '@/components/ui/dialog'
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'

// Upload files: FilePicker (multiple, 10 files, 25 MB) uploads each file to Media at once; Done closes (Media.create).
defineProps<{ open?: boolean }>()
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()
const files = ref<string[]>([])
</script>

<template>
  <AppDialog :open="open" :close-label="t('mediaPage.done')" :title="t('mediaPage.uploadTitle')" :description="t('mediaPage.uploadBody')" @update:open="emit('update:open', $event)">
    <FilePicker v-model="files" multiple :max-files="10" :max-size="25" />
  </AppDialog>
</template>
