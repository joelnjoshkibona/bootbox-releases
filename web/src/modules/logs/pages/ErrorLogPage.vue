<script setup lang="ts">
import { CodeBlock } from '@/components/app/code-block'
import { CopyField } from '@/components/app/copy-field'
import { type Crumb, DetailsPanelHeader } from '@/components/app/module-page'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { usePageTitle } from '@/app/composables/usePageTitle'
import { absoluteTime, firstLine, getErrorLog, logsBack, moduleAction, shortId } from '@/app/lib/logs'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import Fact from '@/modules/logs/pages/Fact.vue'
import LogMissing from '@/modules/logs/pages/LogMissing.vue'
import LogTime from '@/modules/logs/pages/LogTime.vue'
import MethodPill from '@/modules/logs/pages/MethodPill.vue'
import { useLogRecord } from '@/modules/logs/pages/useLogRecord'

/*
 * /:org/logs/errors/:uuid (not in the prototype): one logged error. The message, where and when it happened with
 * the request id to copy, the exception and the request it came from, the stack trace and the captured headers, query
 * and body. A link opens the request when it was logged.
 */
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const slug = computed(() => String(route.params.org))
const uuid = computed(() => String(route.params.uuid ?? ''))

const { record: log, loading, failed, updatedAt, load } = useLogRecord(uuid, getErrorLog)
const back = computed(() => logsBack(route.query, slug.value, 'errors'))
usePageTitle(() => (log.value ? firstLine(log.value.message) : null))

const crumbs = computed<Crumb[]>(() => [{ label: t('logs.title'), to: back.value }, { label: log.value ? shortId(log.value.request_id ?? log.value.uuid) : '' }])
const ctx = computed(() => log.value?.context ?? {})
const location = computed(() => (ctx.value.file ? `${ctx.value.file}${ctx.value.line != null ? `:${ctx.value.line}` : ''}` : null))
const previous = computed(() => (ctx.value.previous_exceptions ?? []).map((p) => (typeof p === 'string' ? p : JSON.stringify(p))))
const phone = computed(() => ctx.value.phone_app ?? null)
const longMessage = computed(() => !!log.value && (log.value.message.length > 90 || log.value.message.includes('\n')))
const openRequest = () => log.value?.request_log_uuid && router.push({ path: `/${slug.value}/logs/requests/${log.value.request_log_uuid}`, query: { back: route.fullPath } })
</script>

<template>
  <LogMissing v-if="!log" :failed="failed" :back="back" />
  <div v-else class="page-detail grid grid-cols-[minmax(0,1fr)] gap-4" data-testid="error-details">
    <DetailsPanelHeader :breadcrumb="crumbs" :title="firstLine(log.message)" icon="TriangleAlert" :updated-at="updatedAt" :refreshing="loading" @refresh="load(true)">
      <template #meta>
        <span>{{ moduleAction(log.module, log.action) }}</span><span>·</span><LogTime :at="log.created_at" />
      </template>
      <template #actions>
        <Button v-if="log.request_log_uuid" variant="outline" data-testid="open-request" @click="openRequest"><Icon name="ArrowLeftRight" :size="14" />{{ t('logs.details.openRequest') }}</Button>
      </template>
    </DetailsPanelHeader>

    <Card class="p-4 sm:p-5">
      <dl class="grid grid-cols-1 gap-x-8 gap-y-5 sm:grid-cols-2">
        <Fact :label="t('logs.details.moduleAction')" icon="Boxes">{{ moduleAction(log.module, log.action) }}</Fact>
        <Fact :label="t('logs.details.time')" icon="CalendarClock">{{ absoluteTime(log.created_at, locale) }}</Fact>
        <Fact v-if="ctx.environment" :label="t('logs.details.environment')" icon="Server">{{ ctx.environment }}</Fact>
        <Fact class="sm:col-span-2" :label="t('logs.details.requestId')" icon="Fingerprint">
          <CopyField v-if="log.request_id" :value="log.request_id" :label="t('logs.details.requestId')" />
          <span v-else class="text-muted-foreground">–</span>
        </Fact>
      </dl>
    </Card>

    <CodeBlock v-if="longMessage" :value="log.message" language="text" :label="t('logs.details.message')" wrap :max-height="240" />

    <Card v-if="phone" class="p-4 sm:p-5" data-testid="phone-app-error">
      <h3 class="mb-3 text-sm font-semibold">{{ t('logs.details.phoneApp') }}</h3>
      <dl class="grid grid-cols-1 gap-x-8 gap-y-4 sm:grid-cols-2">
        <Fact :label="t('logs.details.appVersion')" icon="Package">{{ phone.build ? t('logs.details.versionBuild', { version: phone.version, build: phone.build }) : phone.version }}</Fact>
        <Fact :label="t('logs.details.phone')" icon="Smartphone">{{ [phone.phone, phone.android && `Android ${phone.android}`].filter(Boolean).join(', ') || '–' }}</Fact>
        <Fact :label="t('logs.details.page')" icon="FileText">{{ phone.page || '–' }}</Fact>
        <Fact :label="t('logs.details.happened')" icon="CalendarClock">{{ absoluteTime(phone.happened_at, locale) }} · {{ t('logs.details.times', { n: phone.times }, phone.times) }}</Fact>
      </dl>
    </Card>
    <div v-else class="grid grid-cols-[minmax(0,1fr)] gap-4 lg:grid-cols-2">
      <Card class="p-4 sm:p-5">
        <h3 class="mb-3 text-sm font-semibold">{{ t('logs.details.exception') }}</h3>
        <dl class="grid grid-cols-1 gap-y-4">
          <Fact :label="t('logs.details.exceptionClass')" icon="Bug"><span class="break-all font-mono text-xs">{{ ctx.exception_class ?? '–' }}</span></Fact>
          <Fact :label="t('logs.details.location')" icon="FileCode"><span class="break-all font-mono text-xs">{{ location ?? '–' }}</span></Fact>
        </dl>
      </Card>
      <Card class="p-4 sm:p-5">
        <h3 class="mb-3 text-sm font-semibold">{{ t('logs.details.request') }}</h3>
        <dl class="grid grid-cols-1 gap-x-8 gap-y-4 sm:grid-cols-2">
          <Fact class="sm:col-span-2" :label="t('logs.details.url')" icon="Link">
            <span v-if="ctx.url" class="flex items-start gap-2"><MethodPill v-if="ctx.method" :method="ctx.method" /><span class="min-w-0 break-all font-mono text-xs">{{ ctx.url }}</span></span>
            <span v-else class="text-muted-foreground">–</span>
          </Fact>
          <Fact :label="t('logs.details.ip')" icon="Globe"><span class="font-mono text-xs">{{ ctx.ip ?? '–' }}</span></Fact>
          <Fact :label="t('logs.details.user')" icon="UserRound">{{ ctx.user_id != null ? t('logs.details.userId', { id: ctx.user_id }) : t('logs.noUser') }}</Fact>
          <Fact class="sm:col-span-2" :label="t('logs.details.userAgent')" icon="Monitor">{{ ctx.user_agent ?? '–' }}</Fact>
        </dl>
      </Card>
    </div>

    <CodeBlock :value="log.stack_trace" language="trace" :label="t('logs.details.stackTrace')" :max-height="420" :empty-text="t('logs.details.noTrace')" />

    <Card v-if="previous.length" class="p-4 sm:p-5" data-testid="previous-exceptions">
      <h3 class="mb-3 text-sm font-semibold">{{ t('logs.details.previous') }}</h3>
      <ul class="grid gap-2">
        <li v-for="(p, i) in previous" :key="i" class="flex items-start gap-2 text-xs"><Icon name="CornerDownRight" :size="13" class="mt-0.5 shrink-0 text-muted-foreground" /><span class="min-w-0 break-all font-mono">{{ p }}</span></li>
      </ul>
    </Card>

    <CodeBlock v-if="phone" :value="phone.log.join('\n')" language="text" :label="t('logs.details.phoneLog')" :max-height="420" :empty-text="t('logs.details.noneCaptured')" />
    <div v-else class="grid grid-cols-[minmax(0,1fr)] gap-4 lg:grid-cols-3">
      <CodeBlock :value="ctx.headers" :label="t('logs.details.headers')" :max-height="260" :empty-text="t('logs.details.noneCaptured')" />
      <CodeBlock :value="ctx.query" :label="t('logs.details.query')" :max-height="260" :empty-text="t('logs.details.noneCaptured')" />
      <CodeBlock :value="ctx.body" :label="t('logs.details.body')" :max-height="260" :empty-text="t('logs.details.noneCaptured')" />
    </div>
  </div>
</template>
