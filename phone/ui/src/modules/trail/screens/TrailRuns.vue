<script setup lang="ts">
import { intl } from '@/app/i18n'
import { Icon } from '@/components/ui/icon'
import { go } from '@/app/lib/nav'
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { trail, type TrailStatus } from '../trail'

/** under the location checks, what the recording did: running or not, the last fix, the last run's count. */
const { t, locale } = useI18n()
const s = ref<TrailStatus | null>(null)
onMounted(async () => {
  s.value = await trail.status().catch(() => null)
})
const clock = (ms: number) => new Date(ms).toLocaleTimeString(intl(locale.value), { hour: '2-digit', minute: '2-digit' })
</script>

<template>
  <template v-if="s?.on_device && s.wanted">
    <h3 class="px-1 pt-2 text-sm font-semibold">{{ t('trail.health.runs') }}</h3>
    <button type="button" class="press flex w-full items-center gap-3 overflow-hidden rounded-xl border bg-card px-4 py-3 text-left" data-testid="trail-runs" @click="go('/trail')">
      <span class="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-muted"><Icon name="MapPin" :size="18" /></span>
      <span class="min-w-0 flex-1">
        <span class="block text-sm font-medium">{{ s.recording ? (s.last_fix_at ? t('trail.lastFix', { time: clock(s.last_fix_at) }) : t('trail.noFixYet')) : t('trail.health.stopped') }}</span>
        <span v-if="s.last_run" class="block break-words text-xs text-muted-foreground">{{ t('trail.health.lastRun', { time: clock(s.last_run.at), kept: s.last_run.kept, read: s.last_run.read }) }}</span>
      </span>
      <Icon name="ChevronRight" :size="18" class="text-muted-foreground" />
    </button>
  </template>
</template>
