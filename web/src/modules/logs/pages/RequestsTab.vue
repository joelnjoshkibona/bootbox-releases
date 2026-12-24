<script setup lang="ts">
import type { DataColumn } from '@/components/app/data-table'
import { StatusPill } from '@/components/app/status-pill'
import { formatDuration, statusClass, type RequestLogRow } from '@/app/lib/logs'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import LogList from '@/modules/logs/pages/LogList.vue'
import LogTime from '@/modules/logs/pages/LogTime.vue'
import MethodPill from '@/modules/logs/pages/MethodPill.vue'

/* Logs → Requests: GET /logs/requests/list (every API request), newest first. */
const { t } = useI18n()
const route = useRoute()
const slug = computed(() => String(route.params.org))
const columns = computed<DataColumn[]>(() => [
  { key: 'created_at', label: t('logs.columns.time') },
  { key: 'method', label: t('logs.columns.method') },
  { key: 'response_status', label: t('logs.columns.status') },
  { key: 'url', label: t('logs.columns.url'), class: 'w-full max-w-0' },
  { key: 'duration', label: t('logs.columns.duration'), align: 'right' },
  { key: 'user_id', label: t('logs.columns.user') },
])
const sorts = computed(() => ['created_at', 'method', 'response_status', 'url', 'duration', 'ip_address', 'user_id'].map((value) => ({ value, label: t(`logs.sorts.${value}`) })))
const user = (r: RequestLogRow) => r.user?.name ?? t('logs.noUser')
</script>

<template>
  <LogList
    endpoint="/logs/requests/list"
    :noun="t('logs.requests.noun')"
    :sorts="sorts"
    :columns="columns"
    min-width="900px"
    :row-label="(r: RequestLogRow) => `${r.method} ${r.url}`"
    :to="(r: RequestLogRow) => `/${slug}/logs/requests/${r.uuid}`"
    empty-icon="ArrowLeftRight"
    :empty-title="t('logs.requests.empty.title')"
    :empty-hint="t('logs.requests.empty.hint')"
    :filtered-title="t('logs.requests.empty.filtered')"
  >
    <template #cell-created_at="{ row }"><span class="text-muted-foreground"><LogTime :at="row.created_at" /></span></template>
    <template #cell-method="{ row }"><MethodPill :method="row.method" /></template>
    <template #cell-response_status="{ row }"><StatusPill :status="statusClass(row.response_status)" map="httpStatus">{{ row.response_status ?? '–' }}</StatusPill></template>
    <template #cell-url="{ row }"><p class="truncate font-mono text-xs" :title="row.url">{{ row.url }}</p></template>
    <template #cell-duration="{ row }"><span class="whitespace-nowrap">{{ formatDuration(row.duration) }}</span></template>
    <template #cell-user_id="{ row }"><span class="whitespace-nowrap text-muted-foreground">{{ user(row) }}</span></template>
    <template #card="{ row }">
      <div class="grid gap-1">
        <div class="flex items-center gap-1.5">
          <MethodPill :method="row.method" />
          <StatusPill :status="statusClass(row.response_status)" map="httpStatus">{{ row.response_status ?? '–' }}</StatusPill>
          <span class="ml-auto text-xs text-muted-foreground">{{ formatDuration(row.duration) }}</span>
        </div>
        <p class="truncate font-mono text-xs">{{ row.url }}</p>
        <p class="truncate text-xs text-muted-foreground"><LogTime :at="row.created_at" /> · {{ user(row) }}</p>
      </div>
    </template>
  </LogList>
</template>
