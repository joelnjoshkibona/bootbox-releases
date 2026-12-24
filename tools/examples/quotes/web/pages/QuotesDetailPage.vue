<script setup lang="ts">
import { FactSections, type FactSection } from '@/components/app/facts'
import { CoreModulePage, useExtraTabs, useTabQuery, type Crumb, type DetailsTab, type StatusPill } from '@/components/app/module-page'
import { useRecordActions } from '@/components/app/record-actions'
import { Skeleton } from '@/components/app/states'
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { openModal } from '@/app/composables/useModal'
import { usePageTitle } from '@/app/composables/usePageTitle'
import { intl } from '@/app/i18n'
import { ApiError } from '@/app/lib/api'
import { orgPath } from '@/app/lib/menus'
import { useAuthStore } from '@/app/stores/auth'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter, type RouteLocationRaw } from 'vue-router'
import { quotesApi, type QuotesRow } from '@/modules/quotes/api'
import QuotesFormDialog from '@/modules/quotes/pages/QuotesFormDialog.vue'
import { TONES, useWorkflow } from '@/app/lib/workflowStatuses'
import { DocLines, itemsOf, money, toDocLines } from '@/components/app/doc-lines'
import { Card } from '@/components/ui/card'

/*
 * /:org/quotes/:uuid: one quote. Overview and History in ?tab=; Edit opens the form, Delete is in More.
 * Also the page a record dialog draws: with `embedId` it shows only the open tab and tells the dialog its name
 * and tabs (`meta`, `tabs`).
 */
const props = defineProps<{ uuid?: string; embedId?: string; embedTab?: string }>()
const emit = defineEmits<{ 'update:embedTab': [tab: string]; tabs: [tabs: DetailsTab[]]; meta: [meta: { title: string }] }>()
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const embedded = computed(() => !!props.embedId)
const uuid = computed(() => props.uuid ?? props.embedId ?? String(route.params.uuid ?? ''))
const listPath = computed(() => orgPath(String(route.params.org), '/quotes'))

const rec = ref<QuotesRow | null>(null)
const loading = ref(false)
const failed = ref<null | 403 | 404 | 0>(null)
const updatedAt = ref(Date.now())
let ctrl: AbortController | null = null

async function load(keep = true) {
  ctrl?.abort()
  const c = (ctrl = new AbortController())
  loading.value = true
  if (!keep) rec.value = null
  try {
    const res = await quotesApi.view(uuid.value)
    if (c.signal.aborted) return
    rec.value = res
    failed.value = null
    updatedAt.value = Date.now()
  } catch (e) {
    if (c.signal.aborted) return
    failed.value = e instanceof ApiError && (e.status === 403 || e.status === 404) ? (e.status as 403 | 404) : 0
  } finally {
    if (ctrl === c) loading.value = false
  }
}
watch(uuid, () => void load(false), { immediate: true })
onBeforeUnmount(() => ctrl?.abort())

usePageTitle(() => (embedded.value ? null : rec.value?.customer))
watch(
  () => rec.value?.customer,
  (name) => name && embedded.value && emit('meta', { title: name }),
  { immediate: true },
)

// A record in a locked status (approved, paid) is not edited; the header's slot says which status locks it
const canEdit = computed(() => !auth.viewAs && auth.can('Quotes.edit') && !headerLocked.value)
const canDelete = computed(() => !auth.viewAs && auth.can('Quotes.delete') && !headerLocked.value)

const tabs = useExtraTabs('Quotes', (): DetailsTab[] => [
  { key: 'overview', label: t('quotes.tabs.overview') },
  { key: 'lines', label: t('quotes.tabs.lines') },
  { key: 'history', label: t('quotes.tabs.history') },
])
const urlTab = useTabQuery(() => tabs.value.map((x) => x.key))
const tab = computed({
  get: () => (embedded.value ? (props.embedTab ?? 'overview') : urlTab.value),
  set: (v: string) => (embedded.value ? emit('update:embedTab', v) : (urlTab.value = v)),
})
watch(tabs, (list) => embedded.value && emit('tabs', list), { immediate: true })

const breadcrumb = computed<Crumb[]>(() => (rec.value ? [{ label: t('quotes.title'), to: listPath.value }, { label: rec.value.customer }] : []))
/* the record's declared actions (module.ts "actions"): buttons beside Edit, items in More. */
const { header: actionButtons, more: actionItems, run: runAction, onMore: onActionMore } = useRecordActions<QuotesRow>({
  module: 'Quotes',
  path: 'quotes',
  record: () => rec.value,
  name: (r) => r.customer,
  // the page's own view of it (relations included), not the action's bare record
  done: () => void load(true),
})
const moreItems = computed(() => [...actionItems.value, { id: 'link', label: t('quotes.copyLink'), icon: 'Link' }, ...(canDelete.value ? [{ id: 'delete', label: t('quotes.delete'), icon: 'Trash2', destructive: true }] : [])])
/* Copy link puts the record's address on the clipboard; the rest are its declared actions (Delete opens itself). */
function onMore(item: Parameters<typeof onActionMore>[0]) {
  if (item.id !== 'link') return void onActionMore(item)
  void navigator.clipboard?.writeText(location.origin + router.currentRoute.value.fullPath).then(() => toast(t('quotes.linkCopied'), rec.value?.customer ?? '', 'Link'))
}

const statuses = useWorkflow('quote')
/* the quote's lines, read-only here (they are changed in its form while it is Draft). */
const lines = computed(() => toDocLines(rec.value?.lines))
const itemOf = computed(() => itemsOf(rec.value?.lines))
/* The header's icon and status pill. */
const headerIcon = 'FileText'
const headerStatus = computed<StatusPill | null>(() => {
  const s = rec.value ? statuses.byId(rec.value.quote_status_id) : undefined
  return s ? { label: statuses.label(s, locale.value), cls: TONES[s.tone].cls, dot: TONES[s.tone].dot } : null
})
/* The header's code (its number) and meta line (a document's total). */
const headerCode = computed(() => rec.value?.number)
const headerMeta = computed<string | null>(() => (rec.value ? `${t('quotes.columns.total')} ${money(Number(rec.value.total))}` : null))
/* The locked status's name when the record's status is locked, else null. */
const headerLocked = computed<string | null>(() => {
  const s = rec.value ? statuses.byId(rec.value.quote_status_id) : undefined
  return s?.locked ? statuses.label(s, locale.value) : null
})

const day = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString(intl(locale.value), { day: 'numeric', month: 'short', year: 'numeric' }) : '')
/**
 * The Overview: sections of related fields, each a card; an empty optional field is left out, and so is a
 * section with nothing to show. A related record shows as its link. The Timeline is always last.
 */
const sections = computed<FactSection[]>(() => {
  const r = rec.value
  if (!r) return []
  return [
    { key: 'dates', title: t('quotes.sections.dates'), facts: [
      { icon: 'CalendarDays', label: t('quotes.columns.validUntil'), value: day(r.valid_until) },
    ] },
    { key: 'notes', title: t('quotes.sections.notes'), facts: [
      { icon: 'AlignLeft', label: t('quotes.columns.notes'), value: r.notes, long: true },
    ] },
    { key: 'timeline', title: t('quotes.sections.timeline'), facts: [
      { icon: 'CalendarPlus', label: t('quotes.columns.created'), value: day(r.created_at), required: true },
      { icon: 'UserRound', label: t('quotes.overview.creator'), value: r.creator?.name },
      // changed after it was made: when, and by whom
      { icon: 'CalendarClock', label: t('quotes.columns.updated'), value: r.updated_at && r.updated_at !== r.created_at ? day(r.updated_at) : null },
      { icon: 'UserRound', label: t('quotes.overview.updater'), value: r.updated_at !== r.created_at ? r.updater?.name : null },
    ] },
  ]
})

function edit() {
  const r = rec.value
  if (!r) return
  openModal(QuotesFormDialog, {
    row: r,
    onSaved: () => {
      // the page's own view of it again: the form's answer is the bare record, without who made or changed it
      void load(true)
      updatedAt.value = Date.now()
      toast(t('quotes.form.updated'), rec.value?.customer ?? '', 'CircleCheck')
    },
  })
}
function onDeleted() {
  toast(t('quotes.deleted'), rec.value?.customer ?? '', 'Trash2')
  void router.push(listPath.value)
}
const navigate = (to: RouteLocationRaw) => void router.push(to)
</script>

<template>
  <div v-if="failed !== null && !rec" class="mx-auto grid max-w-md place-items-center gap-2 py-16 text-center">
    <span class="grid h-12 w-12 place-items-center rounded-full bg-muted"><Icon name="SearchX" :size="22" class="text-muted-foreground" /></span>
    <h2 class="text-lg font-semibold">{{ t('quotes.page.notFound') }}</h2>
    <p class="text-sm text-muted-foreground">{{ failed === 0 ? t('quotes.page.failed') : t('quotes.page.notFoundHelp') }}</p>
    <Button class="mt-2" variant="outline" @click="navigate(listPath)"><Icon name="ArrowLeft" :size="14" />{{ t('quotes.page.all') }}</Button>
  </div>
  <div v-else-if="!rec" class="page-detail grid gap-4" role="status" :aria-label="t('quotes.page.loading')">
    <Skeleton class="h-6 w-64" /><Skeleton class="h-11 w-96" /><Skeleton class="h-40 w-full" />
  </div>
  <CoreModulePage
    v-else
    :tabs="tabs"
    record-module="Quotes"
    :active-tab="tab"
    :bare="embedded"
    :endpoint="`/quotes/${rec.uuid}/activity`"
    :record="rec"
    :breadcrumb="breadcrumb"
    :title="rec.customer"
    :icon="headerIcon"
    :status="headerStatus"
    :code="headerCode"
    :updated-at="updatedAt"
    :refreshing="loading"
    :more-items="moreItems"
    module="quotes"
    :uuid="rec.uuid"
    @update:active-tab="tab = $event"
    @refresh="load(true)"
    @navigate="navigate"
    @deleted="onDeleted"
    @more="onMore"
  >
    <template v-if="headerMeta" #meta><span class="tnum font-medium text-foreground" data-testid="header-meta">{{ headerMeta }}</span></template>
    <template #actions>
      <Button v-for="a in actionButtons" :key="a.key" :variant="a.danger ? 'destructive' : a === actionButtons.find((x) => !x.danger) ? 'default' : 'outline'" @click="runAction(a.key)"><Icon :name="a.icon ?? 'Zap'" :size="14" />{{ t(a.label) }}</Button>
      <Button v-if="canEdit" variant="outline" @click="edit"><Icon name="Pencil" :size="14" />{{ t('quotes.edit') }}</Button>
    </template>
    <template #default="{ tab: current }">
      <p v-if="headerLocked" class="flex items-center gap-2 rounded-lg border bg-muted/40 px-3 py-2 text-sm text-muted-foreground" data-testid="locked-note"><Icon name="Lock" :size="14" class="shrink-0" />{{ t('quotes.locked', { status: headerLocked }) }}</p>
      <div v-if="current === 'overview'" class="grid gap-4">
        <FactSections :sections="sections" />
      </div>
      <Card v-else-if="current === 'lines'" class="p-4"><DocLines :model-value="lines" readonly kind="sale" item-module="products" :item-of="itemOf" /></Card>
    </template>
  </CoreModulePage>
</template>
