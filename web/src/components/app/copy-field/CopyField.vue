<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { useI18n } from 'vue-i18n'

// A read-only value (a responder link) with a Copy button (prototype Sharing card). Copying toasts "Link copied";
// if the browser refuses the clipboard the toast says "Copy this link" and shows it.
const props = defineProps<{ value: string; label?: string }>()
const emit = defineEmits<{ copied: [value: string] }>()

const { t } = useI18n()

async function copy() {
  try {
    await navigator.clipboard.writeText(props.value)
    toast(t('copyField.copied'), props.value, 'Link')
    emit('copied', props.value)
  } catch {
    toast(t('copyField.fallback'), props.value, 'Link')
  }
}
</script>

<template>
  <div class="flex gap-2">
    <div class="flex h-9 min-w-0 flex-1 items-center rounded-md border border-input bg-muted/50 px-3 text-sm" role="textbox" aria-readonly="true" :aria-label="label ?? t('copyField.label')"><span class="truncate font-mono text-xs">{{ value }}</span></div>
    <Button variant="outline" class="max-sm:w-9 max-sm:px-0" :aria-label="t('copyField.copy')" @click="copy"><Icon name="Copy" /><span class="hidden sm:inline">{{ t('copyField.copy') }}</span></Button>
  </div>
</template>
