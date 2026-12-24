<script setup lang="ts">
import { DataTable, type DataColumn } from '@/components/app/data-table'
import { ListFooter } from '@/components/app/list-footer'
import { ListToolbar } from '@/components/app/list-toolbar'
import { useNow } from '@/components/app/refresh-button'
import { EmptyState } from '@/components/app/states'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { useListQuery } from '@/app/composables/useListQuery'
import { useSelectLabels } from '@/app/composables/useSelectLabels'
import { orgPath } from '@/app/lib/menus'
import { computed, watchEffect } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { stamp, whenLabel, type ActivityRow } from '@/modules/activity/pages/activity'

/*
 * /:org/activity (not in the prototype): this organization's own activity log, newest first: who did what to which
 * record, from GET /activity/list. Owner and Admin (ActivityLogs.list). The standard list: search, filters from the
 * endpoint, sort, state in the URL, cards on phones. A row opens the entry with what changed.
 */
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const now = useNow()
const slug = computed(() => String(route.params.org))
const labels = useSelectLabels()

const list = useListQuery<ActivityRow>('/activity/list', {
  noun: t('activity.noun'),
  sorts: [
    { value: 'created_at', label: t('activity.sorts.created_at') },
    { value: 'module', label: t('activity.sorts.module') },
    { value: 'action', label: t('activity.sorts.action') },
    { value: 'user_id', label: t('activity.sorts.user_id') },
  ],
  defaultSort: 'created_at',
  defaultOrder: 'desc',
  perPage: 25,
  /** The Who filter's chips name the user instead of showing an id. */
  labelFor: (field, value) => labels.get(field.module ?? '', value)?.label || undefined,
})

// A Who filter that arrives in the URL names the user once the label is looked up.
watchEffect(() => {
  const f = list.filters.value.user_id
  const module = list.fields.value.find((x) => x.key === 'user_id')?.module
  if (f && module && Array.isArray(f.value)) labels.resolve(module, f.value as (string | number)[])
})

const columns = computed<DataColumn[]>(() => [
  { key: 'summary', label: t('activity.columns.activity') },
  { key: 'module_label', label: t('activity.columns.module') },
  { key: 'created_at', label: t('activity.columns.when') },
])

const noRows = computed(() => !list.rows.value.length && !list.loading.value && !list.firstLoad.value)
const filtered = computed(() => list.activeCount.value > 0 || !!list.search.value)
const open = (r: ActivityRow) => void router.push(orgPath(slug.value, `/activity/${r.uuid}`))
const who = (r: ActivityRow) => r.user?.name ?? t('activity.system')
const sentence = (r: ActivityRow) => [who(r), r.summary, r.what].filter(Boolean).join(' ')
const at = (r: ActivityRow) => stamp(r.created_at, locale.value)
</script>

<template>
  <div class="page-wide grid grid-cols-[minmax(0,1fr)] gap-4">
    <div class="flex items-center gap-3">
      <span class="grid h-11 w-11 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"><Icon name="Activity" :size="20" /></span>
      <div class="min-w-0">
        <h2 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ t('activity.title') }}</h2>
        <p class="text-sm text-muted-foreground">{{ t('activity.subtitle') }}</p>
      </div>
    </div>
    <ListToolbar :list="list" />

    <div v-if="list.error.value && !list.rows.value.length" class="grid justify-items-center gap-2 rounded-xl border border-dashed p-10 text-center" role="alert">
      <p class="flex items-center gap-2 text-sm text-destructive"><Icon name="CircleAlert" :size="15" />{{ t('activity.loadFailed') }}</p>
      <Button variant="outline" size="sm" @click="list.load()">{{ t('activity.retry') }}</Button>
    </div>
    <template v-else>
      <template v-if="noRows">
        <EmptyState v-if="filtered" variant="list" icon="SearchX" :title="t('activity.empty.filtered')" :action="{ label: t('listToolbar.clearAll'), onClick: () => list.clearAll() }" />
        <EmptyState v-else size="lg" icon="Activity" :title="t('activity.empty.title')" :description="t('activity.empty.hint')" />
      </template>
      <template v-else>
        <DataTable :rows="list.rows.value" :columns="columns" :loading="list.loading.value" row-key="uuid" min-width="720px" :row-label="sentence" @open="open">
          <template #cell-summary="{ row }">
            <div class="flex items-center gap-2.5">
              <span class="grid h-8 w-8 shrink-0 place-items-center rounded-md bg-primary/10 text-primary"><Icon :name="row.icon" :size="15" /></span>
              <p class="min-w-0 truncate"><strong class="font-semibold">{{ who(row) }}</strong> {{ row.summary }}<template v-if="row.what">{{ ' ' }}<em class="text-muted-foreground">{{ row.what }}</em></template></p>
            </div>
          </template>
          <template #cell-module_label="{ row }"><span class="inline-flex whitespace-nowrap rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground">{{ row.module_label }}</span></template>
          <template #cell-created_at="{ row }"><span class="whitespace-nowrap text-muted-foreground" :title="at(row)">{{ whenLabel(t, row.created_at, now) }}</span></template>
          <template #card="{ row }">
            <div class="flex items-start gap-2.5">
              <span class="mt-0.5 grid h-8 w-8 shrink-0 place-items-center rounded-md bg-primary/10 text-primary"><Icon :name="row.icon" :size="15" /></span>
              <div class="grid min-w-0 gap-1">
                <p class="break-words text-sm"><strong class="font-semibold">{{ who(row) }}</strong> {{ row.summary }}<template v-if="row.what">{{ ' ' }}<em class="text-muted-foreground">{{ row.what }}</em></template></p>
                <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground">
                  <span class="inline-flex whitespace-nowrap rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium">{{ row.module_label }}</span>
                  <span :title="at(row)">{{ whenLabel(t, row.created_at, now) }}</span>
                </p>
              </div>
            </div>
          </template>
        </DataTable>
        <ListFooter v-if="list.rows.value.length" :list="list" :loading="list.loading.value" />
      </template>
    </template>
  </div>
</template>
