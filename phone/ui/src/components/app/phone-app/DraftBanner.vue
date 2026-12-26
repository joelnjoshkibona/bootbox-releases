<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import type { Draft } from '@/app/draft/useDraft'
import { useI18n } from 'vue-i18n'

/**
 * "Unfinished draft · Continue · Discard" (B5): shown at the top of a form that was left half done, also after the app was
 * killed. Under it, when the record the form edits was changed by someone else while it was open: the user's values stay.
 */
defineProps<{ draft: Draft<any> }>() // eslint-disable-line @typescript-eslint/no-explicit-any -- any form's payload
const { t, d } = useI18n()
const when = (iso: string) => d(new Date(iso), { hour: '2-digit', minute: '2-digit', day: 'numeric', month: 'short' } as Intl.DateTimeFormatOptions)
</script>

<template>
  <div v-if="draft.found.value" class="mx-4 mb-3 flex items-center gap-2 rounded-lg border border-primary/30 bg-primary/5 px-3 py-2 text-sm" role="status" data-testid="draft-banner">
    <Icon name="NotebookPen" :size="16" class="shrink-0 text-primary" />
    <span class="min-w-0 flex-1"><span class="font-medium">{{ t('phone.draft.title') }}</span><span class="block text-xs text-muted-foreground">{{ t('phone.draft.from', { when: when(draft.found.value.savedAt) }) }}</span></span>
    <button type="button" class="press shrink-0 rounded-md px-2 py-1 text-xs font-semibold text-primary" data-testid="draft-continue" @click="draft.resume()">{{ t('phone.draft.continue') }}</button>
    <button type="button" class="press shrink-0 rounded-md px-2 py-1 text-xs font-medium text-muted-foreground" data-testid="draft-discard" @click="draft.discard()">{{ t('phone.draft.discard') }}</button>
  </div>
  <p v-if="draft.changedElsewhere?.value" class="mx-4 mb-3 flex items-start gap-2 rounded-lg bg-warning/10 px-3 py-2 text-sm" role="status" data-testid="form-changed-elsewhere">
    <Icon name="TriangleAlert" :size="15" class="mt-0.5 shrink-0 text-warning" />{{ t('phone.draft.changedElsewhere') }}
  </p>
</template>
