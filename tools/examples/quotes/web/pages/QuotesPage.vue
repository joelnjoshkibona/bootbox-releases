<script setup lang="ts">
import { DeleteDialog } from '@/components/app/delete-dialog'
import { ListCard, ListRows, ListShare, exportListFile, useQuickFilter, type ListColumn, type QuickTab } from '@/components/app/list-card'
import { useDeclaredBatch } from '@/components/app/record-actions'
import { EmptyState } from '@/components/app/states'
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { useListQuery } from '@/app/composables/useListQuery'
import { openModal } from '@/app/composables/useModal'
import { intl } from '@/app/i18n'
import { orgPath } from '@/app/lib/menus'
import type { ChildParent } from '@/app/modules'
import { useAuthStore } from '@/app/stores/auth'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { quotesApi, quotesBase, type QuotesRow } from '@/modules/quotes/api'
import QuotesFormDialog from '@/modules/quotes/pages/QuotesFormDialog.vue'
import { useWorkflow } from '@/app/lib/workflowStatuses'
import { money } from '@/components/app/doc-lines'
import { StatusPill } from '@/components/app/status-pill'

/* /:org/quotes: one ListCard. Search, sort, filters and the page are in the link. */
/* given `parent`, this is a parent's child tab: its rows only, through the parent's routes, with its own search
   and no heading; a new record is created with the parent locked. */
const props = defineProps<{ parent?: ChildParent }>()
const { t, locale } = useI18n()
const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const LS = useListQuery<QuotesRow>(props.parent ? `${quotesBase(props.parent)}/list` : quotesApi.listPath, {
  local: props.parent ? true : undefined,
  searchParam: props.parent ? 'q' : undefined,
  noun: t('quotes.search.noun'),
  sorts: [
    { value: 'created_at', label: t('quotes.sorts.newest') },
    { value: 'valid_until', label: t('quotes.sorts.validUntil') },
    { value: 'customer', label: t('quotes.sorts.customer') },
  ],
  defaultSort: 'created_at',
  defaultOrder: 'desc',
  perPage: 25,
})

/* Quick tabs: one filter's values as tabs, in step with the Filters dialog. None until the module has a
   status: then the filter's key and its tabs, with their counts. */
const statuses = useWorkflow('quote')
const counts = ref<Record<string, number>>({})
// once per load of the list (it loads on mount); a refused count keeps the last ones
watch(LS.updatedAt, () => void quotesApi.counts().then((c) => (counts.value = Object.fromEntries(c.map((x) => [String(x.value), Number(x.count)])))).catch(() => undefined))
const quickFilter = (): string => 'quote_status_id'
const quickTabs = (): QuickTab[] => [
  { value: 'all', label: t('quotes.tabs.all'), count: Object.values(counts.value).reduce((a, b) => a + b, 0) },
  ...statuses.rows.value.map((s) => ({ value: String(s.id), label: statuses.label(s, locale.value), count: counts.value[String(s.id)] ?? 0 })),
]
/* A row in a locked status (approved, paid) has no Edit or Delete; the server refuses both. */
const rowLocked: (row: QuotesRow) => boolean = (row) => !!statuses.byId(row.quote_status_id)?.locked
const tabs = computed(() => (quickFilter() ? quickTabs() : undefined))
const quick = useQuickFilter(LS, quickFilter() || 'none')
/* A gallery ("list": "grid") shows its records as thumbnails, not rows. */
const gallery: boolean = false

const day = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString(intl(locale.value), { day: 'numeric', month: 'short', year: 'numeric' }) : '')
const columns = computed<ListColumn<QuotesRow>[]>(() => [
  { key: 'customer', label: t('quotes.columns.customer'), identity: true, priority: 1, min: 220, sort: 'customer', text: (r) => r.customer },
  { key: 'number', label: t('quotes.columns.number'), priority: 2, min: 130, fold: 'meta', sort: 'number', text: (r) => r.number },
  { key: 'total', label: t('quotes.columns.total'), hero: true, priority: 1, min: 110, sort: 'total', text: (r) => money(Number(r.total)) },
  { key: 'status', label: t('quotes.columns.status'), status: true, priority: 2, min: 120, text: (r) => { const s = statuses.byId(r.quote_status_id); return s ? statuses.label(s, locale.value) : '' } },
  { key: 'validUntil', label: t('quotes.columns.validUntil'), priority: 2, min: 110, fold: 'meta', metaLabel: true, sort: 'valid_until', text: (r) => day(r.valid_until) },
  { key: 'created', label: t('quotes.columns.created'), priority: 5, min: 120, fold: 'meta', metaLabel: true, sort: 'created_at', text: (r) => day(r.created_at) },
])

// The tab's own search box: typing is local and debounced into the list.
const searchText = ref(LS.search.value)
let searchTimer: ReturnType<typeof setTimeout> | null = null
watch(LS.search, (v) => {
  if (!searchTimer) searchText.value = v
})
function onSearch(v: string) {
  searchText.value = v
  if (searchTimer) clearTimeout(searchTimer)
  const commit = () => {
    searchTimer = null
    void LS.setSearch(v)
  }
  if (v === '') commit()
  else searchTimer = setTimeout(commit, 250)
}
onBeforeUnmount(() => {
  if (searchTimer) clearTimeout(searchTimer)
})
// On a child tab the column that shows the parent says the same thing on every row.
const shown = computed(() => (props.parent?.column ? columns.value.filter((c) => c.key !== props.parent?.column) : columns.value))

/* the declared actions marked bulk, on the batch bar (not on a parent's tab) */
useDeclaredBatch(LS, { module: 'Quotes', path: 'quotes', noun: 'quotes', usable: () => !props.parent })

/* Export: the whole view as CSV, built by the API; not on a parent's tab, whose rows are the parent's. */
const exportRows = () => exportListFile(`${quotesApi.listPath}/export`, LS)

const canCreate = computed(() => !auth.viewAs && auth.can('Quotes.create'))
const canEdit = computed(() => !auth.viewAs && auth.can('Quotes.edit'))
const canDelete = computed(() => !auth.viewAs && auth.can('Quotes.delete'))

/* Nothing here yet, and nothing narrows the list (contract 13): the empty list offers the first one too. A search, a filter
   or a quick tab that matches nothing doesn't. */
const firstOne = computed(() => (canCreate.value && !LS.search.value && !LS.activeCount.value ? { label: t('quotes.new'), icon: 'Plus', onClick: () => openForm() } : undefined))

/* A row opens the quote's details page. */
const openRow = (row: QuotesRow) => void router.push(orgPath(String(route.params.org), `/quotes/${row.uuid}`))

function openForm(row?: QuotesRow) {
  openModal(QuotesFormDialog, {
    row,
    parent: props.parent,
    onSaved: (saved: QuotesRow) => {
      // The toast names the record in words ("Task created · Inspect the roof")
      toast(t(row ? 'quotes.form.updated' : 'quotes.form.created'), saved.customer, 'CircleCheck')
      void LS.load()
    },
  })
}
/* Delete through the gate: the dialog runs GET /quotes/{uuid}/delete/check, lists what still needs the record
   and deletes once YES is typed; the API runs the same check before it deletes. */
function remove(row: QuotesRow) {
  openModal(DeleteDialog, {
    name: row.customer,
    module: quotesBase(props.parent).slice(1),
    uuid: row.uuid,
    onDeleted: () => {
      toast(t('quotes.deleted'), row.customer, 'Trash2')
      void LS.load()
    },
  })
}
</script>

<template>
  <!-- on a parent's tab as wide as its Overview; on its own page, a list's width -->
  <div :class="['grid grid-cols-[minmax(0,1fr)] gap-4', !parent && 'page-wide']">
    <div v-if="!parent">
      <h2 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ t('quotes.title') }}</h2>
      <p class="text-sm text-muted-foreground">{{ t('quotes.subtitle') }}</p>
    </div>
    <ListCard v-model:quick="quick" :list="LS" :tabs="tabs" :search="parent ? searchText : undefined" :refresh="!parent" @update:search="onSearch">
      <template #actions><ListShare v-if="!parent" :export-fn="exportRows" /><Button v-if="canCreate" size="sm" @click="openForm()"><Icon name="Plus" :size="15" />{{ t('quotes.new') }}</Button></template>
      <ListRows v-if="LS.rows.value.length && !gallery" :list="LS" :rows="LS.rows.value" :columns="shown" :row-key="(r) => r.uuid" :actions-width="96" @open="openRow">
        <template #cell-status="{ row }"><StatusPill workflow="quote" :code="statuses.byId(row.quote_status_id)?.code" /></template>
        <template #actions="{ row }">
          <Button v-if="canEdit && !rowLocked(row)" variant="ghost" size="icon" :aria-label="t('quotes.edit')" @click="openForm(row)"><Icon name="Pencil" :size="15" /></Button>
          <Button v-if="canDelete && !rowLocked(row)" variant="ghost" size="icon" :aria-label="t('quotes.delete')" @click="remove(row)"><Icon name="Trash2" :size="15" /></Button>
        </template>
      </ListRows>
      <EmptyState v-else-if="!LS.rows.value.length" variant="list" icon="Inbox" :title="t('quotes.empty')" :action="firstOne" />
    </ListCard>
  </div>
</template>
