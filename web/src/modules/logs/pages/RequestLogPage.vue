<script setup lang="ts">
import { CodeBlock } from '@/components/app/code-block'
import { CopyField } from '@/components/app/copy-field'
import { type Crumb, DetailsPanelHeader, DetailsTabs, useTabQuery } from '@/components/app/module-page'
import { StatusPill } from '@/components/app/status-pill'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { usePageTitle } from '@/app/composables/usePageTitle'
import { absoluteTime, formatDuration, getRequestLog, logsBack, statusClass } from '@/app/lib/logs'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import Fact from '@/modules/logs/pages/Fact.vue'
import LogMissing from '@/modules/logs/pages/LogMissing.vue'
import LogTime from '@/modules/logs/pages/LogTime.vue'
import MethodPill from '@/modules/logs/pages/MethodPill.vue'
import RequestTimeline from '@/modules/logs/pages/RequestTimeline.vue'
import { useLogRecord } from '@/modules/logs/pages/useLogRecord'

/*
 * /:org/logs/requests/:uuid (not in the prototype): one logged request. Overview: status, duration, caller, route,
 * headers, payload and response, the exception when it failed, and the queue jobs it started (each opens its run).
 * Timeline (?tab=timeline): everything that happened under this request id, in order.
 */
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const slug = computed(() => String(route.params.org))
const uuid = computed(() => String(route.params.uuid ?? ''))

const { record: log, loading, failed, updatedAt, load } = useLogRecord(uuid, getRequestLog)
const back = computed(() => logsBack(route.query, slug.value, 'requests'))
const title = computed(() => (log.value ? `${log.value.method} ${log.value.url}` : ''))
usePageTitle(() => title.value)

const crumbs = computed<Crumb[]>(() => [{ label: t('logs.title'), to: back.value }, { label: log.value?.method ?? '' }])
const tabs = computed(() => [
  { key: 'overview', label: t('logs.details.tabs.overview') },
  { key: 'timeline', label: t('logs.details.tabs.timeline') },
])
const tab = useTabQuery(() => tabs.value.map((x) => x.key))
const cls = computed(() => statusClass(log.value?.response_status))
const hasException = computed(() => !!(log.value?.exception_message || log.value?.exception_trace))
const jobName = (j: { job_type_label: string | null; job_type_key: string | null }) => j.job_type_label ?? j.job_type_key ?? t('logs.details.unknownJob')
const openJob = (uuid: string) => router.push({ path: `/${slug.value}/queue/${uuid}`, query: { back: route.fullPath } })
</script>

<template>
  <LogMissing v-if="!log" :failed="failed" :back="back" />
  <div v-else class="page-detail grid grid-cols-[minmax(0,1fr)] gap-4" data-testid="request-details">
    <DetailsPanelHeader :breadcrumb="crumbs" :title="title" icon="ArrowLeftRight" :updated-at="updatedAt" :refreshing="loading" @refresh="load(true)">
      <template #meta>
        <StatusPill :status="cls" map="httpStatus">{{ log.response_status ?? '–' }}</StatusPill>
        <span>{{ formatDuration(log.duration) }}</span><span>·</span><LogTime :at="log.created_at" />
      </template>
    </DetailsPanelHeader>

    <DetailsTabs :tabs="tabs" />

    <template v-if="tab === 'overview'">
      <Card class="p-4 sm:p-5">
        <dl class="grid grid-cols-1 gap-x-8 gap-y-5 sm:grid-cols-2">
          <Fact class="sm:col-span-2" :label="t('logs.details.url')" icon="Link">
            <span class="flex items-start gap-2"><MethodPill :method="log.method" /><span class="min-w-0 break-all font-mono text-xs">{{ log.url }}</span></span>
          </Fact>
          <Fact :label="t('logs.details.status')" icon="CircleDot"><StatusPill :status="cls" map="httpStatus">{{ log.response_status ?? '–' }}</StatusPill></Fact>
          <Fact :label="t('logs.details.duration')" icon="Timer">{{ formatDuration(log.duration) }}</Fact>
          <Fact :label="t('logs.details.time')" icon="CalendarClock">{{ absoluteTime(log.created_at, locale) }}</Fact>
          <Fact :label="t('logs.details.route')" icon="Route"><span class="break-all font-mono text-xs">{{ log.route_name ?? '–' }}</span></Fact>
          <Fact :label="t('logs.details.user')" icon="UserRound">
            <template v-if="log.user">{{ log.user.name }}<span v-if="log.user.email" class="block break-all text-xs font-normal text-muted-foreground">{{ log.user.email }}</span></template>
            <span v-else class="text-muted-foreground">{{ t('logs.noUser') }}</span>
          </Fact>
          <Fact :label="t('logs.details.ip')" icon="Globe"><span class="font-mono text-xs">{{ log.ip_address ?? '–' }}</span></Fact>
          <Fact class="sm:col-span-2" :label="t('logs.details.userAgent')" icon="Monitor">{{ log.user_agent ?? '–' }}</Fact>
          <Fact class="sm:col-span-2" :label="t('logs.details.requestId')" icon="Fingerprint">
            <CopyField v-if="log.request_id" :value="log.request_id" :label="t('logs.details.requestId')" />
            <span v-else class="text-muted-foreground">–</span>
          </Fact>
        </dl>
      </Card>

      <Card v-if="hasException" class="grid gap-3 border-destructive/30 p-4 sm:p-5" data-testid="request-exception">
        <h3 class="flex items-center gap-1.5 text-sm font-semibold text-destructive"><Icon name="TriangleAlert" :size="15" />{{ t('logs.details.exception') }}</h3>
        <p v-if="log.exception_message" class="break-words text-sm">{{ log.exception_message }}</p>
        <CodeBlock v-if="log.exception_trace" :value="log.exception_trace" language="trace" :label="t('logs.details.stackTrace')" :max-height="360" />
      </Card>

      <Card class="p-4 sm:p-5" data-testid="queued-jobs">
        <h3 class="mb-3 text-sm font-semibold">{{ t('logs.details.queuedJobs') }}</h3>
        <p v-if="!log.queued_jobs.length" class="text-sm text-muted-foreground">{{ t('logs.details.noJobs') }}</p>
        <ul v-else class="-mx-2 grid">
          <li v-for="j in log.queued_jobs" :key="j.uuid">
            <button type="button" class="flex min-h-10 w-full items-center gap-2 rounded-md px-2 py-1.5 text-left text-sm hover:bg-muted/60 focus-visible:bg-muted/60 focus-visible:outline-none" :aria-label="t('logs.details.openJob', { name: jobName(j) })" @click="openJob(j.uuid)">
              <StatusPill :status="j.status" map="logJobStatus" />
              <span class="min-w-0 flex-1 truncate font-medium">{{ jobName(j) }}</span>
              <span class="shrink-0 text-xs text-muted-foreground">{{ formatDuration(j.duration_ms) }}</span>
              <Icon name="ChevronRight" :size="14" class="text-muted-foreground" />
            </button>
          </li>
        </ul>
      </Card>

      <div class="grid grid-cols-[minmax(0,1fr)] gap-4 lg:grid-cols-2">
        <CodeBlock :value="log.headers" :label="t('logs.details.headers')" :max-height="300" :empty-text="t('logs.details.noneCaptured')" />
        <CodeBlock :value="log.payload" :label="t('logs.details.payload')" :max-height="300" :empty-text="t('logs.details.noneCaptured')" />
      </div>
      <CodeBlock :value="log.response_body" :label="t('logs.details.responseBody')" :max-height="360" :empty-text="t('logs.details.noneCaptured')" />
    </template>

    <RequestTimeline v-else :request-id="log.request_id" />
  </div>
</template>
