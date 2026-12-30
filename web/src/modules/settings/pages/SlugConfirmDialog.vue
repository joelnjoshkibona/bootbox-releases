<script setup lang="ts">
import { webAddress } from '@/app/product'
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { useI18n } from 'vue-i18n'

// Changing the organization address (slug) asks first: old links stop working. Confirm emits `confirm`.
defineProps<{ open?: boolean; from: string; to: string }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; confirm: [] }>()
const { t } = useI18n()
</script>

<template>
  <AppDialog kind="confirm" :open="open" :title="t('settingsPage.slugTitle')" :description="t('settingsPage.slugBody', { old: webAddress(from), fresh: webAddress(to) })" @update:open="emit('update:open', $event)">
    <template #footer>
      <Button @click="emit('confirm')">{{ t('settingsPage.slugConfirm') }}</Button>
    </template>
  </AppDialog>
</template>
