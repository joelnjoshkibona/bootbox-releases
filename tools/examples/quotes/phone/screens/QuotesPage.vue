<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { data } from '@/app/data'
import { useMe } from '@/app/lib/session'
import { usePagedList } from '@/app/lib/usePagedList'
import Empty from '@/components/ui/Empty.vue'
import Header from '@/components/ui/Header.vue'
import ListState from '@/components/ui/ListState.vue'
import LoadMore from '@/components/ui/LoadMore.vue'
import RowsCard from '@/components/ui/RowsCard.vue'
import SystemFab from '@/components/ui/SystemFab.vue'
import QuotesSheet from './QuotesSheet.vue'
import type { QuotesRow } from './types'
import { STATUSES } from './types'
import { intl } from '@/app/i18n'
import { TONES, useWorkflow } from '@/app/lib/workflowStatuses'
import Seg from '@/components/ui/Seg.vue'
import { computed } from 'vue'

/** Quotes: the list (newest first, Show more), tap one to open its page, the round button adds one. */
const { t } = useI18n()
const { can } = useMe()
const { locale } = useI18n()
const statuses = useWorkflow('quote', STATUSES)
const day = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString(intl(locale.value), { day: 'numeric', month: 'short', year: 'numeric' }) : '')
/* the status quick tabs, All first; a tab filters the list by its status. */
const tab = ref('all')
const tabs = computed(() => [{ id: 'all', label: t('quotes.tabs.all') }, ...statuses.rows.value.map((s) => ({ id: String(s.id), label: statuses.label(s, locale.value) }))])
function pickTab(id: string) {
  tab.value = id
  if (id === 'all') delete L.state.filters.quote_status_id
  else L.state.filters.quote_status_id = { operator: 'in', value: [Number(id)] }
}
const SORT = { sort: 'updated_at', order: 'desc' as const }
/* A gallery ("list": "grid") shows its records as photos, not rows. */
const gallery: boolean = false
const L = usePagedList<QuotesRow>('Quotes', { ...SORT, fetcher: (module, query, signal) => data.list<QuotesRow>(module, query, signal) })
const open = ref<QuotesRow | null>(null)
const sheet = ref(false)
function show(row: QuotesRow | null) {
  open.value = row
  sheet.value = true
}
const route = useRoute()
const router = useRouter()
/** a row opens its record's page. */
const openRow = (row: QuotesRow) => void router.push({ name: 'quotes-record', params: { ...route.params, uuid: row.uuid } })
onMounted(() => {
  void L.load()
  // the round + sends ?new=1: open the form, and take the mark off the address so Back does not open it again
  if (route.query.new && can('Quotes.create')) {
    show(null)
    void router.replace({ query: { ...route.query, new: undefined } })
  }
})
</script>

<template>
  <div class="relative flex min-h-0 flex-1 flex-col">
    <Header :title="t('quotes.title')" />
    <div v-if="!can('Quotes.list')" class="scroll min-h-0 flex-1 overflow-y-auto"><Empty icon="Lock" :title="t('phone.system.noAccess')" :text="t('phone.system.noAccessText')" /></div>
    <div v-else class="scroll min-h-0 flex-1 overflow-y-auto" data-testid="quotes-list">
      <div class="p-3 pb-20">
        <div v-if="tabs.length > 1" class="mb-3 overflow-x-auto"><Seg :model-value="tab" :tabs="tabs" @update:model-value="pickTab" /></div>
        <ListState :loading="L.loading.value" :failed="L.failed.value" :empty="!L.rows.value.length" empty-icon="ListChecks" :empty-title="t('quotes.empty')" :failed-text="t('quotes.loadFailed')" @retry="L.refresh">
          <RowsCard v-if="!gallery">
            <button v-for="row in L.rows.value" :key="row.uuid" type="button" class="press flex w-full items-center gap-3 px-3.5 py-2.5 text-left" @click="openRow(row)">
              <span class="min-w-0 flex-1"><span class="block break-words text-sm font-medium">{{ row.customer }}</span><span class="block break-words text-xs text-muted-foreground">{{ [day(row.valid_until)].filter(Boolean).join(' · ') }}</span></span>
              <span v-if="statuses.byId(row.quote_status_id)" :class="['shrink-0 rounded-md px-1.5 py-0.5 text-[11px] font-medium', TONES[statuses.byId(row.quote_status_id)!.tone].cls]">{{ statuses.label(statuses.byId(row.quote_status_id)!, locale) }}</span>
            </button>
          </RowsCard>
          <div class="mt-3"><LoadMore :show="L.hasMore()" :loading="L.loadingMore.value" @more="L.more" /></div>
        </ListState>
      </div>
    </div>
    <SystemFab v-if="can('Quotes.create')" :label="t('quotes.new')" @click="show(null)" />
    <QuotesSheet :open="sheet" :row="open" @close="sheet = false" @changed="L.refresh" />
  </div>
</template>
