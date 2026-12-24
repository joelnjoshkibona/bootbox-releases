<script setup lang="ts">
import { CodeBlock } from '@/components/app/code-block'
import { CopyField } from '@/components/app/copy-field'
import { type Crumb, DetailsPanelHeader } from '@/components/app/module-page'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { usePageTitle } from '@/app/composables/usePageTitle'
import { absoluteTime, getActivityLog, logsBack, moduleName, shortId } from '@/app/lib/logs'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import Fact from '@/modules/logs/pages/Fact.vue'
import LogMissing from '@/modules/logs/pages/LogMissing.vue'
import LogTime from '@/modules/logs/pages/LogTime.vue'
import { useLogRecord } from '@/modules/logs/pages/useLogRecord'

/*
 * /:org/logs/activity/:uuid (not in the prototype): one activity entry of any organization. Who, where, when and
 * under which request; for an update the fields that changed (old and new), and the stored old and new data.
 */
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const slug = computed(() => String(route.params.org))
const uuid = computed(() => String(route.params.uuid ?? ''))

const { record: log, loading, failed, updatedAt, load } = useLogRecord(uuid, getActivityLog)
const back = computed(() => logsBack(route.query, slug.value, 'activity'))
usePageTitle(() => log.value?.summary ?? null)

const crumbs = computed<Crumb[]>(() => [{ label: t('logs.title'), to: back.value }, { label: log.value ? shortId(log.value.uuid) : '' }])
const show = (v: unknown): string => (v === null || v === undefined ? '∅' : typeof v === 'string' ? v : JSON.stringify(v))
/** The requests tab narrowed to this entry's request id. */
const findRequest = () => log.value?.request_id && router.push({ path: `/${slug.value}/logs`, query: { tab: 'requests', 'f[request_id][operator]': 'eq', 'f[request_id][value]': log.value.request_id } })
</script>

<template>
  <LogMissing v-if="!log" :failed="failed" :back="back" />
  <div v-else class="page-detail grid grid-cols-[minmax(0,1fr)] gap-4" data-testid="activity-details">
    <DetailsPanelHeader :breadcrumb="crumbs" :title="log.summary" icon="Activity" :updated-at="updatedAt" :refreshing="loading" @refresh="load(true)">
      <template #meta>
        <span>{{ log.organization?.name ?? t('logs.noOrganization') }}</span><span>·</span><span>{{ log.user?.name ?? t('logs.noUser') }}</span><span>·</span><LogTime :at="log.created_at" />
      </template>
      <template #actions>
        <Button v-if="log.request_id" variant="outline" data-testid="find-request" @click="findRequest"><Icon name="ArrowLeftRight" :size="14" />{{ t('logs.details.findRequest') }}</Button>
      </template>
    </DetailsPanelHeader>

    <Card class="p-4 sm:p-5">
      <dl class="grid grid-cols-1 gap-x-8 gap-y-5 sm:grid-cols-2">
        <Fact :label="t('logs.details.organization')" icon="Building2">{{ log.organization?.name ?? t('logs.noOrganization') }}</Fact>
        <Fact :label="t('logs.details.user')" icon="UserRound">
          <template v-if="log.user">{{ log.user.name }}<span v-if="log.user.email" class="block break-all text-xs font-normal text-muted-foreground">{{ log.user.email }}</span></template>
          <span v-else class="text-muted-foreground">{{ t('logs.noUser') }}</span>
        </Fact>
        <Fact :label="t('logs.details.time')" icon="CalendarClock">{{ absoluteTime(log.created_at, locale) }}</Fact>
        <Fact :label="t('logs.details.moduleAction')" icon="Boxes">{{ [moduleName(log.module), log.action].filter(Boolean).join(' · ') }}</Fact>
        <Fact v-if="log.message" class="sm:col-span-2" :label="t('logs.details.message')" icon="MessageSquare">{{ log.message }}</Fact>
        <Fact class="sm:col-span-2" :label="t('logs.details.requestId')" icon="Fingerprint">
          <CopyField v-if="log.request_id" :value="log.request_id" :label="t('logs.details.requestId')" />
          <span v-else class="text-muted-foreground">–</span>
        </Fact>
      </dl>
    </Card>

    <Card v-if="log.changes.length" class="p-4 sm:p-5" data-testid="activity-changes">
      <h3 class="mb-3 text-sm font-semibold">{{ t('logs.details.changes') }}</h3>
      <div class="hidden grid-cols-[minmax(0,180px)_minmax(0,1fr)_minmax(0,1fr)] gap-3 border-b pb-2 text-xs text-muted-foreground sm:grid">
        <span>{{ t('logs.details.field') }}</span><span>{{ t('logs.details.old') }}</span><span>{{ t('logs.details.new') }}</span>
      </div>
      <ul class="divide-y">
        <li v-for="c in log.changes" :key="c.field" class="grid grid-cols-[minmax(0,1fr)] gap-1 py-2.5 sm:grid-cols-[minmax(0,180px)_minmax(0,1fr)_minmax(0,1fr)] sm:gap-3">
          <span class="break-all font-mono text-xs font-semibold">{{ c.field }}</span>
          <span class="min-w-0 break-all font-mono text-xs text-muted-foreground"><span class="text-[11px] sm:hidden">{{ t('logs.details.old') }}: </span>{{ show(c.old) }}</span>
          <span class="min-w-0 break-all font-mono text-xs"><span class="text-[11px] text-muted-foreground sm:hidden">{{ t('logs.details.new') }}: </span>{{ show(c.new) }}</span>
        </li>
      </ul>
    </Card>

    <div class="grid grid-cols-[minmax(0,1fr)] gap-4 lg:grid-cols-2">
      <CodeBlock :value="log.old_data" :label="t('logs.details.oldData')" :max-height="320" :empty-text="t('logs.details.noData')" />
      <CodeBlock :value="log.new_data" :label="t('logs.details.newData')" :max-height="320" :empty-text="t('logs.details.noData')" />
    </div>
  </div>
</template>
