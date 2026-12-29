<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import type { FormDraft } from '@/app/composables/useDraft'
import { openModal } from '@/app/composables/useModal'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import DraftsPickerDialog from '@/components/app/drafts/DraftsPickerDialog.vue'
import { useDraftTime } from '@/components/app/drafts/time'

// Top of a create/edit form. Create: "You have 2 drafts" → picker (Resume, Delete).
// Edit: "You have unsaved changes from 2 hours ago" · Discard · Restore (autosave waits for an answer).
const props = defineProps<{ draft: FormDraft }>()

const { t } = useI18n()
// the draft being typed now is not one of them: after Resume the banner counts only the others
const others = computed(() => props.draft.list.value.filter((d) => d.record_key !== props.draft.key.value).length)
const { ago } = useDraftTime()
const openPicker = () => openModal(DraftsPickerDialog, { draft: props.draft })
</script>

<template>
  <div v-if="!draft.isEdit && others" class="flex items-center gap-3 rounded-lg border bg-muted/40 px-3 py-2 text-sm">
    <Icon name="History" :size="15" class="shrink-0 text-muted-foreground" />
    <span class="min-w-0 flex-1 truncate">{{ t('drafts.youHave', others) }}</span>
    <Button size="sm" variant="outline" class="h-7" @click="openPicker">{{ t('drafts.viewDrafts') }}</Button>
  </div>
  <div v-else-if="draft.isEdit && draft.pendingRestore.value" class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-lg border border-warning/40 bg-warning/10 px-3 py-2 text-sm" role="status">
    <Icon name="History" :size="15" class="shrink-0 text-warning" />
    <span class="min-w-0 flex-1">{{ t('drafts.unsavedFrom', { ago: ago(draft.pendingRestore.value.updated_at) }) }}</span>
    <div class="flex gap-2">
      <Button size="sm" variant="outline" class="h-7 bg-background" @click="draft.dismiss()">{{ t('drafts.discard') }}</Button>
      <Button size="sm" class="h-7" @click="draft.restore()">{{ t('drafts.restore') }}</Button>
    </div>
  </div>
</template>
