<script setup lang="ts">
import { absoluteTime } from '@/app/lib/logs'
import { whenParts } from '@/app/lib/relativeTime'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

// A time as "5 min ago" with the absolute time in the viewer's time zone in the title.
const props = defineProps<{ at: string | null | undefined }>()
const { t, locale } = useI18n()
const text = computed(() => {
  if (!props.at) return '–'
  const p = whenParts(props.at)
  return t(`logs.when.${p.key}`, 'n' in p ? { n: p.n } : {})
})
</script>

<template>
  <time class="whitespace-nowrap" :datetime="at ?? undefined" :title="absoluteTime(at, locale)">{{ text }}</time>
</template>
