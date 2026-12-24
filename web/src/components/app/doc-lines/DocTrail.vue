<script setup lang="ts">
import { RecordLink } from '@/components/app/record-link'
import { useI18n } from 'vue-i18n'

/*
 * DocTrail: the documents this one came from and led to, in order (an offer, its order, the delivery and invoice,
 * the payment). Each other document is a RecordLink; the current one is plain text.
 */
export interface TrailItem {
  module: string
  value: { id: string | number; label: string; sub?: string | null }
  /** A short note on the right: its status or date. */
  sub?: string
  current?: boolean
}
defineProps<{ items: TrailItem[] }>()
const { t } = useI18n()
</script>

<template>
  <ol class="grid gap-1.5" :aria-label="t('docLines.trail.label')" data-doc-trail>
    <li v-for="(doc, i) in items" :key="`${doc.module}:${doc.value.id}`" class="flex min-w-0 items-center gap-2 text-sm">
      <span :class="['grid h-6 w-6 shrink-0 place-items-center rounded-full text-[10px] font-semibold', doc.current ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground']">{{ i + 1 }}</span>
      <span v-if="doc.current" class="truncate font-medium">{{ doc.value.label }}</span>
      <RecordLink v-else :module="doc.module" :value="doc.value" />
      <span v-if="doc.sub" class="ml-auto shrink-0 text-xs text-muted-foreground">{{ doc.sub }}</span>
    </li>
    <li v-if="!items.length" class="text-sm text-muted-foreground">{{ t('docLines.trail.empty') }}</li>
  </ol>
</template>
