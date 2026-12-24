<script setup lang="ts">
import { cn } from '@/app/lib/utils'
import { TONES, useWorkflow } from '@/app/lib/workflowStatuses'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { resolveStatusMap, type StatusMap } from '@/components/app/status-pill/types'

/*
 * Status pill = dot + word (prototype STAT / LSTAT / RQ_STATUS markup). Either a module's map (`status` + `map`, the
 * map in its lib.ts) or a workflow status (`workflow` + `code`): the label, Swahili and tone come from the
 * organization's lookup, and an unknown code shows as a muted pill with the raw code.
 */
const props = defineProps<{ status?: string; map?: StatusMap | string; workflow?: string; code?: string | null; class?: string }>()

const { t, te, locale } = useI18n()
const lookup = props.workflow ? useWorkflow(props.workflow) : null
const def = computed(() => {
  if (lookup) {
    const s = lookup.byCode(props.code)
    return s ? { label: lookup.label(s, locale.value), cls: TONES[s.tone]?.cls ?? TONES.muted.cls, dot: TONES[s.tone]?.dot ?? TONES.muted.dot, title: Object.values(s.labels ?? {}).join(' · ') || undefined } : undefined
  }
  const d = resolveStatusMap(props.map)?.[props.status ?? '']
  return d ? { ...d, label: te(d.label) ? t(d.label) : d.label, title: undefined } : undefined
})
const label = computed(() => def.value?.label ?? (props.workflow ? props.code : props.status) ?? t('statusPill.unknown'))
</script>

<template>
  <span :title="def?.title" :class="cn('inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2 py-0.5 text-[11px] font-medium', def ? def.cls : 'bg-muted text-muted-foreground', $props.class)"><span :class="['h-1.5 w-1.5 shrink-0 rounded-full', def ? def.dot : 'bg-muted-foreground']"></span><slot>{{ label || t('statusPill.unknown') }}</slot></span>
</template>
