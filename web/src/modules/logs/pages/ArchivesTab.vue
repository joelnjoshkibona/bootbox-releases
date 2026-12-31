<script setup lang="ts">
import type { DataColumn } from '@/components/app/data-table'
import { fileNameFrom } from '@/components/app/list-card'
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { API_URL, ApiError, apiContext, apiHeaders, apiHooks } from '@/app/lib/api'
import { refusal } from '@/app/lib/refused'
import { intl } from '@/app/i18n'
import { logsClient, monthName, type LogArchiveRow } from '@/app/lib/logs'
import { fileSize } from '@/app/lib/numbers'
import { downloadFile } from '@/app/lib/shareFile'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import LogList from '@/modules/logs/pages/LogList.vue'

/* Logs → Archives: GET /logs/archives/list, one file per log and month, newest month first. Opening a row downloads its file. */
const { t, locale } = useI18n()
const columns = computed<DataColumn[]>(() => [
  { key: 'month', label: t('logs.columns.month'), class: 'w-full' },
  { key: 'log', label: t('logs.columns.log') },
  { key: 'rows', label: t('logs.columns.entries'), align: 'right' },
  { key: 'bytes', label: t('logs.columns.size'), align: 'right' },
])
const sorts = computed(() => ['month', 'log', 'rows', 'bytes'].map((value) => ({ value, label: t(`logs.sorts.${value}`) })))
const month = (r: LogArchiveRow) => monthName(r.month, locale.value)
const name = (r: LogArchiveRow) => `${t(`logs.archives.log.${r.log}`)}, ${month(r)}`
const entries = (r: LogArchiveRow) => r.rows.toLocaleString(intl(locale.value))

const busy = ref<string | null>(null)
async function download(r: LogArchiveRow) {
  const path = logsClient().archivePath?.(r.uuid)
  if (!path || busy.value) return
  busy.value = r.uuid
  try {
    const res = await fetch(`${API_URL}${path}`, { headers: apiHeaders('*/*') })
    if (res.status === 401 && apiContext.token) apiHooks.onUnauthorized?.()
    if (!res.ok) throw new ApiError(res.status, refusal(res.status, await res.json().catch(() => null)) ?? '')
    downloadFile(await res.blob(), fileNameFrom(res.headers.get('Content-Disposition')) ?? `${r.log}-${r.month}.jsonl.gz`)
    toast(t('logs.archives.downloaded'), name(r), 'Download')
  } catch (e) {
    toast(t('logs.archives.downloadFailed'), { description: (e instanceof ApiError && e.message) || name(r), icon: 'TriangleAlert', tone: 'danger' })
  } finally {
    busy.value = null
  }
}
</script>

<template>
  <LogList
    endpoint="/logs/archives/list"
    :noun="t('logs.archives.noun')"
    :sorts="sorts"
    default-sort="month"
    :columns="columns"
    :row-label="name"
    :on-row="download"
    empty-icon="Archive"
    :empty-title="t('logs.archives.empty.title')"
    :empty-hint="t('logs.archives.empty.hint')"
    :filtered-title="t('logs.archives.empty.filtered')"
  >
    <template #cell-month="{ row }"><span class="font-medium">{{ month(row) }}</span><span v-if="row.restored_at" class="ml-2 text-xs text-muted-foreground">{{ t('logs.archives.restored') }}</span></template>
    <template #cell-log="{ row }"><span class="whitespace-nowrap">{{ t(`logs.archives.log.${row.log}`) }}</span></template>
    <template #cell-rows="{ row }">{{ entries(row) }}</template>
    <template #cell-bytes="{ row }"><span class="whitespace-nowrap">{{ fileSize(row.bytes, locale) }}</span></template>
    <template #actions="{ row }"><Button variant="ghost" size="icon-sm" :disabled="busy === row.uuid" :aria-label="t('logs.archives.download', { name: name(row) })" @click="download(row)"><Icon :name="busy === row.uuid ? 'LoaderCircle' : 'Download'" :size="15" :class="busy === row.uuid && 'animate-spin'" /></Button></template>
    <template #card="{ row }">
      <p class="truncate text-sm font-medium">{{ month(row) }}</p>
      <p class="tnum truncate text-xs text-muted-foreground">{{ t(`logs.archives.log.${row.log}`) }} · {{ entries(row) }} {{ t('logs.archives.entries', row.rows) }} · {{ fileSize(row.bytes, locale) }}</p>
    </template>
  </LogList>
</template>
