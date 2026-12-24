<script setup lang="ts">
import type { DataColumn } from '@/components/app/data-table'
import { moduleAction, shortId, type ErrorLogRow } from '@/app/lib/logs'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import LogList from '@/modules/logs/pages/LogList.vue'
import LogTime from '@/modules/logs/pages/LogTime.vue'

/* Logs → Errors: GET /logs/errors/list (every error the platform logged), newest first. */
const { t } = useI18n()
const route = useRoute()
const slug = computed(() => String(route.params.org))
const columns = computed<DataColumn[]>(() => [
  { key: 'created_at', label: t('logs.columns.time') },
  { key: 'module', label: t('logs.columns.moduleAction') },
  { key: 'message', label: t('logs.columns.message'), class: 'w-full max-w-0' },
  { key: 'request_id', label: t('logs.columns.requestId') },
])
const sorts = computed(() => ['created_at', 'module', 'action', 'message', 'request_id'].map((value) => ({ value, label: t(`logs.sorts.${value}`) })))
</script>

<template>
  <LogList
    endpoint="/logs/errors/list"
    :noun="t('logs.errors.noun')"
    :sorts="sorts"
    :columns="columns"
    min-width="860px"
    :row-label="(e: ErrorLogRow) => e.message"
    :to="(e: ErrorLogRow) => `/${slug}/logs/errors/${e.uuid}`"
    empty-icon="CircleCheck"
    :empty-title="t('logs.errors.empty.title')"
    :empty-hint="t('logs.errors.empty.hint')"
    :filtered-title="t('logs.errors.empty.filtered')"
  >
    <template #cell-created_at="{ row }"><span class="text-muted-foreground"><LogTime :at="row.created_at" /></span></template>
    <template #cell-module="{ row }"><span class="whitespace-nowrap">{{ moduleAction(row.module, row.action) }}</span></template>
    <template #cell-message="{ row }"><p class="truncate font-medium" :title="row.message">{{ row.message }}</p></template>
    <template #cell-request_id="{ row }"><span class="font-mono text-xs text-muted-foreground" :title="row.request_id ?? undefined">{{ shortId(row.request_id) }}</span></template>
    <template #card="{ row }">
      <div class="grid gap-0.5">
        <p class="truncate text-sm font-medium">{{ row.message }}</p>
        <p class="truncate text-xs text-muted-foreground">{{ moduleAction(row.module, row.action) }} · <LogTime :at="row.created_at" /></p>
        <p v-if="row.request_id" class="truncate font-mono text-[11px] text-muted-foreground">{{ shortId(row.request_id) }}</p>
      </div>
    </template>
  </LogList>
</template>
