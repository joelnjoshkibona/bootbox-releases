<script setup lang="ts">
import { StatusPill } from '@/components/app/status-pill'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { useI18n } from 'vue-i18n'
import { relativeWhen, stamp, type UpcomingTask } from '@/modules/scheduled-tasks/pages/scheduledTasks'

/*
 * Upcoming: GET /scheduled-tasks/upcoming, soonest first. Each task shows what it is, when it runs in words (the
 * cron expression in mono beside it), when it runs next, and how its last run went. A broadcast also names its organization.
 * On phones every task is a stacked block.
 */
defineProps<{ tasks: UpcomingTask[]; now: number }>()
const { t, locale } = useI18n()
</script>

<template>
  <Card class="overflow-hidden" data-testid="upcoming">
    <div class="flex items-start justify-between gap-3 border-b px-4 py-3">
      <div class="min-w-0">
        <h3 class="text-sm font-semibold">{{ t('scheduledTasks.upcoming.title') }}</h3>
        <p class="text-xs text-muted-foreground">{{ t('scheduledTasks.upcoming.hint') }}</p>
      </div>
    </div>
    <p v-if="!tasks.length" class="px-4 py-8 text-center text-sm text-muted-foreground">{{ t('scheduledTasks.upcoming.empty') }}</p>
    <ul v-else class="divide-y">
      <li v-for="task in tasks" :key="task.task_key" class="grid grid-cols-[minmax(0,1fr)] gap-x-4 gap-y-2 px-4 py-3 sm:grid-cols-[minmax(0,1fr)_9rem_13rem] sm:items-center" data-testid="upcoming-task">
        <div class="flex min-w-0 items-start gap-3">
          <span class="mt-0.5 grid h-8 w-8 shrink-0 place-items-center rounded-md bg-primary/10 text-primary"><Icon :name="task.task_type === 'announcement' ? 'Megaphone' : 'Terminal'" :size="15" /></span>
          <div class="min-w-0">
            <p class="truncate text-sm font-medium">{{ task.label }}</p>
            <p class="flex flex-wrap items-center gap-x-2 text-xs text-muted-foreground">
              <span>{{ task.description ?? '–' }}</span>
              <code v-if="task.cron_expression" class="font-mono">{{ task.cron_expression }}</code>
            </p>
            <p v-if="task.task_type === 'announcement'" class="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs text-muted-foreground">
              <span>{{ task.is_recurring ? t('scheduledTasks.upcoming.recurring') : t('scheduledTasks.upcoming.once') }}</span>
              <span v-if="task.organization">· {{ t('scheduledTasks.upcoming.organization', { name: task.organization }) }}</span>
              <span v-if="task.created_by">· {{ t('scheduledTasks.upcoming.createdBy', { name: task.created_by }) }}</span>
            </p>
          </div>
        </div>
        <div class="min-w-0 pl-11 sm:pl-0">
          <p class="text-[11px] text-muted-foreground sm:hidden">{{ t('scheduledTasks.upcoming.next') }}</p>
          <p class="text-sm" :title="stamp(task.next_run_at, locale)">{{ relativeWhen(t, task.next_run_at, now) }}</p>
        </div>
        <div class="min-w-0 pl-11 sm:pl-0">
          <p class="text-[11px] text-muted-foreground sm:hidden">{{ t('scheduledTasks.upcoming.last') }}</p>
          <p v-if="!task.last_run" class="text-sm text-muted-foreground">{{ t('scheduledTasks.upcoming.neverRun') }}</p>
          <p v-else class="flex flex-wrap items-center gap-x-2 gap-y-1">
            <StatusPill :status="task.last_run.status" map="scheduledRun" />
            <span class="text-xs text-muted-foreground" :title="stamp(task.last_run.started_at, locale)">{{ relativeWhen(t, task.last_run.started_at, now) }}</span>
          </p>
        </div>
      </li>
    </ul>
  </Card>
</template>
