<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import type { DraftSummary, FormDraft } from '@/app/composables/useDraft'
import { useI18n } from 'vue-i18n'
import { useDraftTime } from '@/components/app/drafts/time'

// "You have 2 drafts" picker opened from DraftBanner through the modal host: Resume, Delete.
const props = defineProps<{ open?: boolean; draft: FormDraft }>()
const emit = defineEmits<{ 'update:open': [value: boolean] }>()

const { t } = useI18n()
const { ago } = useDraftTime()
const title = (d: DraftSummary) => d.title || d.module

function resume(d: DraftSummary) {
  props.draft.resume(d)
  emit('update:open', false)
}

async function remove(d: DraftSummary) {
  await props.draft.deleteDraft(d)
  if (!props.draft.list.value.length) emit('update:open', false)
}
</script>

<template>
  <AppDialog kind="info" :open="open" :title="t('drafts.yourDrafts')" :description="t('drafts.yourDraftsHelp')" @update:open="emit('update:open', $event)">
    <ul class="divide-y rounded-lg border">
      <li v-for="d in draft.list.value" :key="d.uuid" class="flex items-center gap-3 px-3 py-2">
        <div class="min-w-0 flex-1">
          <p class="truncate text-sm font-medium">{{ title(d) }}</p>
          <p class="text-xs text-muted-foreground">{{ t('drafts.savedAgo', { ago: ago(d.updated_at) }) }}<template v-if="d.record_key === draft.key.value"> · <span class="font-medium text-foreground">{{ t('drafts.openNow') }}</span></template></p>
        </div>
        <Button v-if="d.record_key !== draft.key.value" size="sm" variant="outline" class="h-7" @click="resume(d)">{{ t('drafts.resume') }}</Button>
        <Button size="icon-sm" variant="ghost" class="text-destructive" :aria-label="t('drafts.deleteDraft', { title: title(d) })" @click="remove(d)"><Icon name="Trash2" :size="14" /></Button>
      </li>
    </ul>
  </AppDialog>
</template>
