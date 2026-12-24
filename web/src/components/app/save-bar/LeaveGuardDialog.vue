<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import type { LeaveGuard } from '@/app/composables/useLeaveGuard'
import { RECORD_DIALOG } from '@/app/composables/recordDialogContext'
import { inject } from 'vue'
import { useI18n } from 'vue-i18n'

/*
 * Stay / Discard and leave / Save and leave, opened by useLeaveGuard when a navigation is held. Inside a record
 * dialog what is held is closing the dialog, so it says Close: Stay / Discard and close / Save and close.
 */
const props = defineProps<{ guard: LeaveGuard; description?: string }>()
const { t } = useI18n()
const inDialog = !!inject(RECORD_DIALOG, null)

function onOpen(v: boolean) {
  if (!v) props.guard.stay()
}
</script>

<template>
  <AppDialog kind="confirm" :close-label="t('saveBar.stay')" :open="guard.open.value" :title="inDialog ? t('saveBar.closeTitle') : t('saveBar.leaveTitle')" :description="description || (inDialog ? t('saveBar.closeText') : t('saveBar.leaveText'))" @update:open="onOpen">
    <template #footer>
      <Button variant="outline" class="text-destructive" :disabled="guard.saving.value" @click="guard.discardAndLeave()">{{ inDialog ? t('saveBar.discardClose') : t('saveBar.discardLeave') }}</Button>
      <Button :disabled="guard.saving.value" @click="guard.saveAndLeave()"><Icon :name="guard.saving.value ? 'LoaderCircle' : 'Check'" :size="14" :class="guard.saving.value && 'animate-spin'" />{{ inDialog ? t('saveBar.saveClose') : t('saveBar.saveLeave') }}</Button>
    </template>
  </AppDialog>
</template>
