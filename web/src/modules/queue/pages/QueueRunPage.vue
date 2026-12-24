<script setup lang="ts">
import { CodeBlock } from '@/components/app/code-block'
import { CopyField } from '@/components/app/copy-field'
import { backTarget, type Crumb, DetailsPanelHeader } from '@/components/app/module-page'
import { Skeleton } from '@/components/app/states'
import { StatusPill } from '@/components/app/status-pill'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { usePageTitle } from '@/app/composables/usePageTitle'
import { ApiError } from '@/app/lib/api'
import { orgPath } from '@/app/lib/menus'
import { formatDuration, formatStamp, getQueueRun, isActive, requestLogsQuery, STATUS_ICON, type QueueRunDetails } from '@/app/lib/queue'
import { useAuthStore } from '@/app/stores/auth'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { runLocation, useRetryRun } from '@/modules/queue/pages/useRetryRun'

/*
 * /:org/queue/:uuid (not in the prototype): one run. What it is and how it went (timing, origin), its payload,
 * and for a failed run the error and the stack trace. Retry (QueueManager.create) asks first, then opens the new run;
 * a run that was already retried points at the new one. A run still pending or running checks itself every 5 s.
 */
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const slug = computed(() => String(route.params.org))
const uuid = computed(() => String(route.params.uuid ?? ''))
const listPath = computed(() => backTarget(route.query, orgPath(slug.value, '/queue')))

const run = ref<QueueRunDetails | null>(null)
const loading = ref(false)
const failed = ref<null | 403 | 404 | 0>(null)
const updatedAt = ref(Date.now())
let ctrl: AbortController | null = null
let timer: ReturnType<typeof setTimeout> | null = null

async function load(keep = true) {
  ctrl?.abort()
  if (timer) clearTimeout(timer)
  const c = (ctrl = new AbortController())
  loading.value = true
  if (!keep) run.value = null
  try {
    const res = await getQueueRun(uuid.value, c.signal)
    if (c.signal.aborted) return
    run.value = res
    failed.value = null
    updatedAt.value = Date.now()
    if (isActive(res.status)) timer = setTimeout(() => void load(true), 5000)
  } catch (e) {
    if (c.signal.aborted) return
    failed.value = e instanceof ApiError && (e.status === 403 || e.status === 404) ? (e.status as 403 | 404) : 0
  } finally {
    if (ctrl === c) loading.value = false
  }
}
watch(uuid, () => void load(false), { immediate: true })
onBeforeUnmount(() => {
  ctrl?.abort()
  if (timer) clearTimeout(timer)
})

const label = computed(() => run.value?.job_type_label || t('queue.unknownJob'))
usePageTitle(() => (run.value ? label.value : null))
const crumbs = computed<Crumb[]>(() => [{ label: t('queue.details.breadcrumb'), to: listPath.value }, { label: label.value }])

const back = () => (typeof route.query.back === 'string' ? route.query.back : undefined)
const { retry } = useRetryRun(back)
const canRetry = computed(() => !!run.value?.can_retry && !run.value.retried_by_uuid && auth.can('QueueManager.create'))
const newRun = computed(() => (run.value?.retried_by_uuid ? runLocation(slug.value, run.value.retried_by_uuid, back()) : null))
const requestLogs = computed(() => (run.value?.request_id ? { path: orgPath(slug.value, '/logs'), query: requestLogsQuery(run.value.request_id) } : null))

const stamp = (iso: string | null) => formatStamp(iso, locale.value)
const dash = (v: unknown) => (v === null || v === undefined || v === '' ? t('queue.details.none') : String(v))
const hasPayload = computed(() => !!run.value?.payload && Object.keys(run.value.payload).length > 0)
const hasResult = computed(() => run.value?.result !== null && run.value?.result !== undefined && run.value.result !== '')
</script>

<template>
  <div v-if="failed !== null && !run" class="mx-auto grid max-w-md place-items-center gap-2 py-16 text-center">
    <span class="grid h-12 w-12 place-items-center rounded-full bg-muted"><Icon name="FileX" :size="22" class="text-muted-foreground" /></span>
    <h2 class="text-lg font-semibold">{{ failed === 0 ? t('queue.details.failed') : t('queue.details.notFound') }}</h2>
    <p class="text-sm text-muted-foreground">{{ failed === 0 ? t('queue.loadFailed') : t('queue.details.notFoundHelp') }}</p>
    <Button class="mt-2" variant="outline" @click="router.push(listPath)"><Icon name="ArrowLeft" :size="14" />{{ t('queue.details.all') }}</Button>
  </div>
  <div v-else-if="!run" class="page-detail grid gap-4" role="status" :aria-label="t('queue.details.loading')">
    <Skeleton class="h-6 w-64" /><Skeleton class="h-11 w-96" /><Skeleton class="h-40 w-full" />
  </div>
  <div v-else class="page-detail grid grid-cols-[minmax(0,1fr)] gap-4" data-testid="queue-run">
    <DetailsPanelHeader :breadcrumb="crumbs" :title="label" icon="ListOrdered" :code="run.job_type_key ?? undefined" :updated-at="updatedAt" :refreshing="loading" @refresh="load(true)">
      <template #meta>
        <StatusPill :status="run.status" map="queueRun"><Icon :name="STATUS_ICON[run.status]" :size="11" :class="run.status === 'RUNNING' && 'animate-spin'" />{{ t(`queue.status.${run.status}`) }}</StatusPill>
      </template>
      <template #actions>
        <Button v-if="canRetry" data-testid="queue-run-retry" @click="retry({ uuid: run.uuid, label })"><Icon name="RotateCw" :size="14" />{{ t('queue.retry') }}</Button>
      </template>
    </DetailsPanelHeader>

    <button v-if="newRun" type="button" class="flex items-start gap-2.5 rounded-lg border bg-muted/50 px-3 py-2.5 text-left text-sm hover:bg-muted" data-testid="queue-run-retried" @click="router.push(newRun)">
      <Icon name="RotateCw" :size="16" class="mt-0.5 shrink-0 text-muted-foreground" /><span class="flex-1">{{ t('queue.details.retriedBanner') }}</span><Icon name="ArrowUpRight" :size="16" class="mt-0.5 shrink-0 text-muted-foreground" />
    </button>

    <RouterLink v-if="run.page" :to="orgPath(slug, `/${run.page}`)" class="flex items-start gap-2.5 rounded-lg border bg-muted/50 px-3 py-2.5 text-sm hover:bg-muted" data-testid="queue-run-page">
      <Icon name="FileDown" :size="16" class="mt-0.5 shrink-0 text-muted-foreground" /><span class="flex-1">{{ t('queue.details.openPage') }}</span><Icon name="ArrowUpRight" :size="16" class="mt-0.5 shrink-0 text-muted-foreground" />
    </RouterLink>

    <Card class="p-4 sm:p-5">
      <dl class="grid grid-cols-1 gap-x-8 gap-y-5 sm:grid-cols-2 lg:grid-cols-4 [&>*]:min-w-0">
        <div class="sm:col-span-2 lg:col-span-4">
          <dt class="flex items-center gap-1.5 text-xs text-muted-foreground"><Icon name="Hash" :size="13" />{{ t('queue.details.runId') }}</dt>
          <dd class="mt-1.5"><CopyField :value="run.uuid" :label="t('queue.details.runId')" /></dd>
        </div>
        <div>
          <dt class="flex items-center gap-1.5 text-xs text-muted-foreground"><Icon name="ListOrdered" :size="13" />{{ t('queue.details.queue') }}</dt>
          <dd class="mt-1 break-words font-mono text-sm">{{ dash(run.queue) }}</dd>
        </div>
        <div>
          <dt class="flex items-center gap-1.5 text-xs text-muted-foreground"><Icon name="Route" :size="13" />{{ t('queue.details.channel') }}</dt>
          <dd class="mt-1 break-words font-mono text-sm">{{ dash(run.channel) }}</dd>
        </div>
        <div>
          <dt class="flex items-center gap-1.5 text-xs text-muted-foreground"><Icon name="RotateCw" :size="13" />{{ t('queue.details.attempts') }}</dt>
          <dd class="tnum mt-1 text-sm font-medium">{{ run.attempts }}</dd>
        </div>
        <div>
          <dt class="flex items-center gap-1.5 text-xs text-muted-foreground"><Icon name="ArrowUpNarrowWide" :size="13" />{{ t('queue.details.priority') }}</dt>
          <dd class="tnum mt-1 text-sm font-medium">{{ dash(run.priority) }}</dd>
        </div>
      </dl>
    </Card>

    <div class="grid grid-cols-[minmax(0,1fr)] gap-4 lg:grid-cols-2 [&>*]:min-w-0">
      <Card class="p-4 sm:p-5" data-testid="queue-run-timing">
        <h3 class="mb-3 text-sm font-semibold">{{ t('queue.details.timing') }}</h3>
        <dl class="grid grid-cols-1 gap-x-8 gap-y-4 sm:grid-cols-2 [&>*]:min-w-0">
          <div>
            <dt class="flex items-center gap-1.5 text-xs text-muted-foreground"><Icon name="CalendarClock" :size="13" />{{ t('queue.details.queuedAt') }}</dt>
            <dd class="mt-1 text-sm font-medium">{{ stamp(run.queued_at) }}</dd>
          </div>
          <div>
            <dt class="flex items-center gap-1.5 text-xs text-muted-foreground"><Icon name="Play" :size="13" />{{ t('queue.details.startedAt') }}</dt>
            <dd class="mt-1 text-sm font-medium">{{ stamp(run.started_at) }}</dd>
          </div>
          <div>
            <dt class="flex items-center gap-1.5 text-xs text-muted-foreground"><Icon name="CircleCheck" :size="13" />{{ t('queue.details.completedAt') }}</dt>
            <dd class="mt-1 text-sm font-medium">{{ stamp(run.completed_at) }}</dd>
          </div>
          <div>
            <dt class="flex items-center gap-1.5 text-xs text-muted-foreground"><Icon name="CircleX" :size="13" />{{ t('queue.details.failedAt') }}</dt>
            <dd class="mt-1 text-sm font-medium">{{ stamp(run.failed_at) }}</dd>
          </div>
          <div>
            <dt class="flex items-center gap-1.5 text-xs text-muted-foreground"><Icon name="Timer" :size="13" />{{ t('queue.details.duration') }}</dt>
            <dd class="tnum mt-1 text-sm font-medium">{{ formatDuration(run.duration_ms) }}</dd>
          </div>
        </dl>
      </Card>

      <Card class="p-4 sm:p-5" data-testid="queue-run-origin">
        <h3 class="mb-3 text-sm font-semibold">{{ t('queue.details.origin') }}</h3>
        <dl class="grid grid-cols-1 gap-x-8 gap-y-4 sm:grid-cols-2 [&>*]:min-w-0">
          <div class="sm:col-span-2">
            <dt class="flex items-center gap-1.5 text-xs text-muted-foreground"><Icon name="Fingerprint" :size="13" />{{ t('queue.details.requestId') }}</dt>
            <dd v-if="run.request_id" class="mt-1.5 grid gap-1.5">
              <CopyField :value="run.request_id" :label="t('queue.details.requestId')" />
              <button v-if="requestLogs" type="button" class="inline-flex items-center gap-1.5 justify-self-start text-sm font-medium text-primary underline-offset-4 hover:underline" data-testid="queue-run-request-link" @click="router.push(requestLogs)"><Icon name="History" :size="14" />{{ t('queue.details.viewRequest') }}</button>
            </dd>
            <dd v-else class="mt-1 text-sm font-medium text-muted-foreground">{{ t('queue.details.none') }}</dd>
          </div>
          <div>
            <dt class="flex items-center gap-1.5 text-xs text-muted-foreground"><Icon name="UserRound" :size="13" />{{ t('queue.details.dispatchedBy') }}</dt>
            <dd class="mt-1 text-sm font-medium">{{ run.dispatched_by?.name ?? t('queue.details.system') }}</dd>
          </div>
          <div>
            <dt class="flex items-center gap-1.5 text-xs text-muted-foreground"><Icon name="Link" :size="13" />{{ t('queue.details.referenceType') }}</dt>
            <dd class="mt-1 break-words font-mono text-sm">{{ dash(run.reference_type) }}</dd>
          </div>
          <div class="sm:col-span-2">
            <dt class="flex items-center gap-1.5 text-xs text-muted-foreground"><Icon name="Hash" :size="13" />{{ t('queue.details.referenceId') }}</dt>
            <dd class="mt-1 break-all font-mono text-sm">{{ dash(run.reference_id) }}</dd>
          </div>
        </dl>
      </Card>
    </div>

    <CodeBlock v-if="run.error_message" :value="run.error_message" language="text" :label="t('queue.details.error')" wrap :max-height="200" data-testid="queue-run-error" />
    <CodeBlock v-if="run.error_trace" :value="run.error_trace" language="trace" :label="t('queue.details.errorTrace')" data-testid="queue-run-trace" />
    <CodeBlock :value="hasPayload ? run.payload : null" language="json" :label="t('queue.details.payload')" :empty-text="t('queue.details.payloadEmpty')" data-testid="queue-run-payload" />
    <CodeBlock v-if="hasResult" :value="run.result" :label="t('queue.details.result')" data-testid="queue-run-result" />
  </div>
</template>
