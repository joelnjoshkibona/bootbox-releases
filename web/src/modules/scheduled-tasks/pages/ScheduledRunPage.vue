<script setup lang="ts">
import { CodeBlock } from '@/components/app/code-block'
import { type Crumb, DetailsPanelHeader } from '@/components/app/module-page'
import { useNow } from '@/components/app/refresh-button'
import { Skeleton } from '@/components/app/states'
import { StatusPill } from '@/components/app/status-pill'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { usePageTitle } from '@/app/composables/usePageTitle'
import { api, ApiError } from '@/app/lib/api'
import { orgPath } from '@/app/lib/menus'
import { payload } from '@/app/lib/payload'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { formatDuration, relativeWhen, stamp, type ScheduledRunDetail } from '@/modules/scheduled-tasks/pages/scheduledTasks'

/*
 * /:org/scheduled-tasks/:id (not in the prototype): one run of a scheduled task. What it is, when it ran and for how
 * long, the output it printed, and the error when it failed. Developer account only (ScheduledTasks.view).
 */
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const now = useNow()
const slug = computed(() => String(route.params.org))
const id = computed(() => String(route.params.id ?? ''))

const run = ref<ScheduledRunDetail | null>(null)
const loading = ref(false)
const failed = ref<null | 404 | 0>(null)
const updatedAt = ref(Date.now())
let ctrl: AbortController | null = null

async function load(keep = true) {
  ctrl?.abort()
  const c = (ctrl = new AbortController())
  loading.value = true
  if (!keep) run.value = null
  try {
    const res = await api(`/scheduled-tasks/runs/${id.value}/view`, { signal: c.signal })
    if (c.signal.aborted) return
    run.value = payload<ScheduledRunDetail>(res)
    failed.value = null
    updatedAt.value = Date.now()
  } catch (e) {
    if (c.signal.aborted) return
    failed.value = e instanceof ApiError && e.status === 404 ? 404 : 0
  } finally {
    if (ctrl === c) loading.value = false
  }
}
watch(id, () => void load(false), { immediate: true })
onBeforeUnmount(() => ctrl?.abort())
usePageTitle(() => run.value?.name ?? null)

const crumbs = computed<Crumb[]>(() => [{ label: t('scheduledTasks.details.breadcrumb'), to: orgPath(slug.value, '/scheduled-tasks') }, { label: run.value?.name ?? '' }])
const back = () => void router.push(orgPath(slug.value, '/scheduled-tasks'))
</script>

<template>
  <div v-if="failed !== null && !run" class="mx-auto grid max-w-md place-items-center gap-2 py-16 text-center">
    <span class="grid h-12 w-12 place-items-center rounded-full bg-muted"><Icon name="FileX" :size="22" class="text-muted-foreground" /></span>
    <h2 class="text-lg font-semibold">{{ failed === 0 ? t('scheduledTasks.details.failed') : t('scheduledTasks.details.notFound') }}</h2>
    <p class="text-sm text-muted-foreground">{{ failed === 0 ? t('scheduledTasks.loadFailed') : t('scheduledTasks.details.notFoundHelp') }}</p>
    <Button class="mt-2" variant="outline" @click="back"><Icon name="ArrowLeft" :size="14" />{{ t('scheduledTasks.details.all') }}</Button>
  </div>
  <div v-else-if="!run" class="page-detail grid gap-4" role="status" :aria-label="t('scheduledTasks.details.loading')">
    <Skeleton class="h-6 w-64" /><Skeleton class="h-11 w-96" /><Skeleton class="h-40 w-full" />
  </div>
  <div v-else class="page-detail grid grid-cols-[minmax(0,1fr)] gap-4" data-testid="scheduled-run">
    <DetailsPanelHeader :breadcrumb="crumbs" :title="run.name" icon="CalendarClock" :updated-at="updatedAt" :refreshing="loading" @refresh="load(true)">
      <template #meta>
        <StatusPill :status="run.status" map="scheduledRun" />
        <span class="font-mono text-xs">{{ run.task_key }}</span>
        <span>·</span>
        <span>{{ t(`scheduledTasks.type.${run.task_type}`) }}</span>
        <template v-if="run.schedule || run.cron_expression">
          <span>·</span>
          <span>{{ run.schedule }}<code v-if="run.cron_expression" class="ml-1.5 font-mono text-xs">{{ run.cron_expression }}</code></span>
        </template>
      </template>
    </DetailsPanelHeader>

    <Card class="p-4 sm:p-5">
      <h3 class="mb-3 text-sm font-semibold">{{ t('scheduledTasks.details.timing') }}</h3>
      <dl class="grid grid-cols-1 gap-x-8 gap-y-5 sm:grid-cols-3 [&>*]:min-w-0">
        <div>
          <dt class="flex items-center gap-1.5 text-xs text-muted-foreground"><Icon name="Play" :size="13" />{{ t('scheduledTasks.details.startedAt') }}</dt>
          <dd class="mt-1 text-sm font-medium">{{ stamp(run.started_at, locale) }}</dd>
          <dd class="text-xs text-muted-foreground">{{ relativeWhen(t, run.started_at, now) }}</dd>
        </div>
        <div>
          <dt class="flex items-center gap-1.5 text-xs text-muted-foreground"><Icon name="CircleCheck" :size="13" />{{ t('scheduledTasks.details.completedAt') }}</dt>
          <dd v-if="run.completed_at" class="mt-1 text-sm font-medium">{{ stamp(run.completed_at, locale) }}</dd>
          <dd v-else class="mt-1 text-sm font-medium text-muted-foreground">{{ run.status === 'running' ? t('scheduledTasks.details.stillRunning') : '–' }}</dd>
        </div>
        <div>
          <dt class="flex items-center gap-1.5 text-xs text-muted-foreground"><Icon name="Timer" :size="13" />{{ t('scheduledTasks.details.duration') }}</dt>
          <dd class="tnum mt-1 text-sm font-medium">{{ formatDuration(run.duration_ms) }}</dd>
        </div>
      </dl>
    </Card>

    <CodeBlock v-if="run.status === 'failed' || run.error_message" :value="run.error_message" language="text" :label="t('scheduledTasks.details.error')" :empty-text="t('scheduledTasks.details.noOutput')" :wrap="true" />
    <CodeBlock :value="run.output" language="text" :label="t('scheduledTasks.details.output')" :empty-text="t('scheduledTasks.details.noOutput')" />

    <p class="flex flex-wrap items-center gap-x-2 text-xs text-muted-foreground">
      <span>{{ t('scheduledTasks.details.referenceId') }}</span><code class="font-mono">{{ run.reference_id ?? run.id }}</code>
      <span v-if="run.created_at" :title="stamp(run.created_at, locale)">· {{ t('scheduledTasks.details.recordedAt') }} {{ relativeWhen(t, run.created_at, now) }}</span>
    </p>
  </div>
</template>
