<script setup lang="ts">
import { CodeBlock } from '@/components/app/code-block'
import { Icon } from '@/components/ui/icon'
import { useI18n } from 'vue-i18n'
import type { SchedulerHealth } from '@/modules/scheduled-tasks/pages/scheduledTasks'

/* PHP has no room left for the app's compiled code, so every page is slow: a server set-up problem, like a missing cron entry. */
defineProps<{ cache: NonNullable<SchedulerHealth['php_cache']> }>()
const { t } = useI18n()
</script>

<template>
  <section class="grid gap-3 rounded-xl border border-warning/40 bg-warning/10 p-4" role="alert" :aria-label="t('scheduledTasks.phpCache.title')" data-testid="php-cache-full">
    <div class="flex items-start gap-3">
      <Icon name="TriangleAlert" :size="18" class="mt-0.5 text-warning" />
      <div class="min-w-0">
        <h3 class="text-sm font-semibold">{{ t('scheduledTasks.phpCache.title') }}</h3>
        <p class="mt-0.5 text-sm text-muted-foreground">{{ t('scheduledTasks.phpCache.body', { mb: cache.memory_mb }) }}</p>
        <p class="mt-1 text-sm text-muted-foreground">{{ t('scheduledTasks.phpCache.help') }}</p>
      </div>
    </div>
    <CodeBlock :value="cache.settings" language="text" :label="t('scheduledTasks.phpCache.label')" :max-height="120" />
  </section>
</template>
