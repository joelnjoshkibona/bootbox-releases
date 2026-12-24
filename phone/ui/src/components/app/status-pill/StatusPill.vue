<script setup lang="ts">
import { cn } from '@/app/lib/utils'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { resolveStatusMap, type StatusMap } from '@/components/app/status-pill/types'

// Status pill = dot + word (prototype STAT / LSTAT / RQ_STATUS markup). The map lives in the module's lib.ts.
const props = defineProps<{ status: string; map?: StatusMap | string; class?: string }>()

const { t, te } = useI18n()
const def = computed(() => resolveStatusMap(props.map)?.[props.status])
const label = computed(() => {
  const key = def.value?.label
  if (!key) return props.status || t('statusPill.unknown')
  return te(key) ? t(key) : key
})
</script>

<template>
  <span :class="cn('inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2 py-0.5 text-[11px] font-medium', def ? def.cls : 'bg-muted text-muted-foreground', $props.class)"><span :class="['h-1.5 w-1.5 shrink-0 rounded-full', def ? def.dot : 'bg-muted-foreground']"></span><slot>{{ label }}</slot></span>
</template>
