<script setup lang="ts">
import type { DataColumn } from '@/components/app/data-table'
import { moduleName, type ActivityLogRow } from '@/app/lib/logs'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import LogList from '@/modules/logs/pages/LogList.vue'
import LogTime from '@/modules/logs/pages/LogTime.vue'

/* Logs → Activity: GET /logs/activity/list, who did what in ANY organization (an organization's own view is /:org/activity). */
const { t } = useI18n()
const route = useRoute()
const slug = computed(() => String(route.params.org))
const columns = computed<DataColumn[]>(() => [
  { key: 'created_at', label: t('logs.columns.time') },
  { key: 'organization_id', label: t('logs.columns.organization') },
  { key: 'user_id', label: t('logs.columns.user') },
  { key: 'summary', label: t('logs.columns.summary'), class: 'w-full max-w-0' },
  { key: 'module', label: t('logs.columns.module') },
])
const sorts = computed(() => ['created_at', 'module', 'action', 'user_id', 'organization_id', 'request_id', 'message'].map((value) => ({ value, label: t(`logs.sorts.${value}`) })))
const org = (a: ActivityLogRow) => a.organization?.name ?? t('logs.noOrganization')
const user = (a: ActivityLogRow) => a.user?.name ?? t('logs.noUser')
</script>

<template>
  <LogList
    endpoint="/logs/activity/list"
    :noun="t('logs.activity.noun')"
    :sorts="sorts"
    :columns="columns"
    min-width="900px"
    :row-label="(a: ActivityLogRow) => a.summary"
    :to="(a: ActivityLogRow) => `/${slug}/logs/activity/${a.uuid}`"
    empty-icon="Activity"
    :empty-title="t('logs.activity.empty.title')"
    :empty-hint="t('logs.activity.empty.hint')"
    :filtered-title="t('logs.activity.empty.filtered')"
  >
    <template #cell-created_at="{ row }"><span class="text-muted-foreground"><LogTime :at="row.created_at" /></span></template>
    <template #cell-organization_id="{ row }"><span class="whitespace-nowrap">{{ org(row) }}</span></template>
    <template #cell-user_id="{ row }"><span class="whitespace-nowrap text-muted-foreground">{{ user(row) }}</span></template>
    <template #cell-summary="{ row }">
      <p class="truncate" :title="row.message ?? undefined"><span class="font-medium">{{ row.summary }}</span><span v-if="row.message" class="text-muted-foreground"> · {{ row.message }}</span></p>
    </template>
    <template #cell-module="{ row }"><span class="whitespace-nowrap text-muted-foreground">{{ moduleName(row.module) }}</span></template>
    <template #card="{ row }">
      <div class="grid gap-0.5">
        <p class="truncate text-sm font-medium">{{ row.summary }}</p>
        <p v-if="row.message" class="truncate text-xs text-muted-foreground">{{ row.message }}</p>
        <p class="truncate text-xs text-muted-foreground">{{ org(row) }} · {{ user(row) }} · <LogTime :at="row.created_at" /></p>
      </div>
    </template>
  </LogList>
</template>
