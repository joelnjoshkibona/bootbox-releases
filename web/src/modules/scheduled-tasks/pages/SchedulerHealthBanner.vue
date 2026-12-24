<script setup lang="ts">
import { CodeBlock } from '@/components/app/code-block'
import { Icon } from '@/components/ui/icon'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { CRON_ENTRY, relativeWhen, silentSpan, stamp, type SchedulerHealth } from '@/modules/scheduled-tasks/pages/scheduledTasks'

/*
 * Scheduler health: from GET /scheduled-tasks/health. When no scheduled task has started for more than two
 * minutes the scheduler is not running, which is a server set-up problem, so the banner says how to fix it. When it
 * is healthy it is one muted line with a green dot.
 */
const props = defineProps<{ health: SchedulerHealth; now: number }>()
const { t, locale } = useI18n()

const span = computed(() => {
  if (props.health.minutes_since === null) return null
  const s = silentSpan(props.health.minutes_since)
  return t(`scheduledTasks.span.${s.unit}`, { n: s.n }, s.n)
})
const lastAt = computed(() => stamp(props.health.last_run_at, locale.value))
</script>

<template>
  <section v-if="health.stale" class="grid gap-3 rounded-xl border border-warning/40 bg-warning/10 p-4" role="alert" :aria-label="t('scheduledTasks.health.region')" data-testid="scheduler-stale">
    <div class="flex items-start gap-3">
      <Icon name="TriangleAlert" :size="18" class="mt-0.5 text-warning" />
      <div class="min-w-0">
        <h3 class="text-sm font-semibold">{{ t('scheduledTasks.health.staleTitle') }}</h3>
        <p class="mt-0.5 text-sm text-muted-foreground" :title="health.last_run_at ? lastAt : undefined">{{ span ? t('scheduledTasks.health.staleBody', { span }) : t('scheduledTasks.health.staleNever') }}</p>
        <p class="mt-1 text-sm text-muted-foreground">{{ t('scheduledTasks.health.cronHelp') }}</p>
      </div>
    </div>
    <CodeBlock :value="CRON_ENTRY" language="text" :label="t('scheduledTasks.health.cronLabel')" :max-height="120" />
  </section>
  <p v-else class="flex items-center gap-2 text-xs text-muted-foreground" role="status" data-testid="scheduler-ok">
    <span class="h-2 w-2 shrink-0 rounded-full bg-c1" aria-hidden="true"></span>
    <span :title="stamp(health.last_run_at, locale)">{{ t('scheduledTasks.health.ok', { when: relativeWhen(t, health.last_run_at, now) }) }}</span>
  </p>
</template>
