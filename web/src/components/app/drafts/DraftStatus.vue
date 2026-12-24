<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import type { FormDraft } from '@/app/composables/useDraft'
import { useI18n } from 'vue-i18n'
import { useDraftTime } from '@/components/app/drafts/time'

// In the middle of a form footer: Saving draft… / Draft saved 12:41 / Unsaved changes + Save draft.
const props = defineProps<{ draft: FormDraft }>()

const { t } = useI18n()
const { clock } = useDraftTime()

async function saveNow() {
  await props.draft.save(true)
  if (props.draft.state.value === 'saved') toast(t('drafts.savedToast'), t('drafts.savedToastHelp'), 'Save')
}
</script>

<template>
  <div class="flex items-center gap-2 text-xs text-muted-foreground sm:mr-auto" aria-live="polite">
    <template v-if="draft.state.value === 'saving'"><Icon name="LoaderCircle" :size="13" class="animate-spin" />{{ t('drafts.saving') }}</template>
    <template v-else-if="draft.state.value === 'saved' && draft.savedAt.value"><Icon name="Check" :size="13" class="text-c1" />{{ t('drafts.savedAt', { time: clock(draft.savedAt.value) }) }}</template>
    <template v-else-if="draft.state.value === 'dirty'"><Icon name="Circle" :size="9" class="fill-current" />{{ t('drafts.unsaved') }}</template>
    <template v-else-if="draft.state.value === 'error'"><Icon name="CircleAlert" :size="13" class="text-destructive" />{{ t('drafts.saveFailed') }}</template>
    <Button v-if="draft.state.value === 'dirty' || draft.state.value === 'error'" variant="ghost" size="sm" class="h-7 px-2" @click="saveNow">{{ t('drafts.saveDraft') }}</Button>
  </div>
</template>
