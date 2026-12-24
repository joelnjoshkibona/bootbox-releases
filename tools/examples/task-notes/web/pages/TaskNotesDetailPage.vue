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
import { taskNotesApi, type TaskNotesRow } from '@/modules/task-notes/api'
import TaskNotesFormDialog from '@/modules/task-notes/pages/TaskNotesFormDialog.vue'

/*
 * /:org/task-notes/:uuid: one task note. Overview and History in ?tab=; Edit opens the form, Delete is in More.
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
const listPath = computed(() => orgPath(String(route.params.org), '/task-notes'))

const rec = ref<TaskNotesRow | null>(null)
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
    const res = await taskNotesApi.view(uuid.value)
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

usePageTitle(() => (embedded.value ? null : rec.value?.title))
watch(
  () => rec.value?.title,
  (name) => name && embedded.value && emit('meta', { title: name }),
  { immediate: true },
)

// A record in a locked status (approved, paid) is not edited; the header's slot says which status locks it
const canEdit = computed(() => !auth.viewAs && auth.can('TaskNotes.edit') && !headerLocked.value)
const canDelete = computed(() => !auth.viewAs && auth.can('TaskNotes.delete') && !headerLocked.value)

const tabs = useExtraTabs('TaskNotes', (): DetailsTab[] => [
  { key: 'overview', label: t('taskNotes.tabs.overview') },
  { key: 'history', label: t('taskNotes.tabs.history') },
])
const urlTab = useTabQuery(() => tabs.value.map((x) => x.key))
const tab = computed({
  get: () => (embedded.value ? (props.embedTab ?? 'overview') : urlTab.value),
  set: (v: string) => (embedded.value ? emit('update:embedTab', v) : (urlTab.value = v)),
})
watch(tabs, (list) => embedded.value && emit('tabs', list), { immediate: true })

const breadcrumb = computed<Crumb[]>(() => (rec.value ? [{ label: t('taskNotes.title'), to: listPath.value }, { label: rec.value.title }] : []))
/* the record's declared actions (module.ts "actions"): buttons beside Edit, items in More. */
const { header: actionButtons, more: actionItems, run: runAction, onMore: onActionMore } = useRecordActions<TaskNotesRow>({
  module: 'TaskNotes',
  path: 'task-notes',
  record: () => rec.value,
  name: (r) => r.title,
  // the page's own view of it (relations included), not the action's bare record
  done: () => void load(true),
})
const moreItems = computed(() => [...actionItems.value, { id: 'link', label: t('taskNotes.copyLink'), icon: 'Link' }, ...(canDelete.value ? [{ id: 'delete', label: t('taskNotes.delete'), icon: 'Trash2', destructive: true }] : [])])
/* Copy link puts the record's address on the clipboard; the rest are its declared actions (Delete opens itself). */
function onMore(item: Parameters<typeof onActionMore>[0]) {
  if (item.id !== 'link') return void onActionMore(item)
  void navigator.clipboard?.writeText(location.origin + router.currentRoute.value.fullPath).then(() => toast(t('taskNotes.linkCopied'), rec.value?.title ?? '', 'Link'))
}

/* The header's icon and status pill. */
const headerIcon = 'StickyNote'
const headerStatus = computed<StatusPill | null>(() => null)
/* The header's code (its number) and meta line (a document's total). */
const headerCode: string | undefined = undefined
const headerMeta = computed<string | null>(() => null)
/* The locked status's name when the record's status is locked, else null. */
const headerLocked = computed<string | null>(() => null)

const day = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString(intl(locale.value), { day: 'numeric', month: 'short', year: 'numeric' }) : '')
/**
 * The Overview: sections of related fields, each a card; an empty optional field is left out, and so is a
 * section with nothing to show. A related record shows as its link. The Timeline is always last.
 */
const sections = computed<FactSection[]>(() => {
  const r = rec.value
  if (!r) return []
  return [
    { key: 'links', title: t('taskNotes.sections.links'), facts: [
      { icon: 'ListChecks', label: t('taskNotes.columns.task'), required: true, link: r.task ? { module: 'Tasks', value: { id: r.task.id, uuid: r.task.uuid, label: r.task.name } } : null },
    ] },
    { key: 'notes', title: t('taskNotes.sections.notes'), facts: [
      { icon: 'AlignLeft', label: t('taskNotes.columns.body'), value: r.body, long: true },
    ] },
    { key: 'timeline', title: t('taskNotes.sections.timeline'), facts: [
      { icon: 'CalendarPlus', label: t('taskNotes.columns.created'), value: day(r.created_at), required: true },
      { icon: 'UserRound', label: t('taskNotes.overview.creator'), value: r.creator?.name },
      // changed after it was made: when, and by whom
      { icon: 'CalendarClock', label: t('taskNotes.columns.updated'), value: r.updated_at && r.updated_at !== r.created_at ? day(r.updated_at) : null },
      { icon: 'UserRound', label: t('taskNotes.overview.updater'), value: r.updated_at !== r.created_at ? r.updater?.name : null },
    ] },
  ]
})

function edit() {
  const r = rec.value
  if (!r) return
  openModal(TaskNotesFormDialog, {
    row: r,
    onSaved: () => {
      // the page's own view of it again: the form's answer is the bare record, without who made or changed it
      void load(true)
      updatedAt.value = Date.now()
      toast(t('taskNotes.form.updated'), rec.value?.title ?? '', 'CircleCheck')
    },
  })
}
function onDeleted() {
  toast(t('taskNotes.deleted'), rec.value?.title ?? '', 'Trash2')
  void router.push(listPath.value)
}
const navigate = (to: RouteLocationRaw) => void router.push(to)
</script>

<template>
  <div v-if="failed !== null && !rec" class="mx-auto grid max-w-md place-items-center gap-2 py-16 text-center">
    <span class="grid h-12 w-12 place-items-center rounded-full bg-muted"><Icon name="SearchX" :size="22" class="text-muted-foreground" /></span>
    <h2 class="text-lg font-semibold">{{ t('taskNotes.page.notFound') }}</h2>
    <p class="text-sm text-muted-foreground">{{ failed === 0 ? t('taskNotes.page.failed') : t('taskNotes.page.notFoundHelp') }}</p>
    <Button class="mt-2" variant="outline" @click="navigate(listPath)"><Icon name="ArrowLeft" :size="14" />{{ t('taskNotes.page.all') }}</Button>
  </div>
  <div v-else-if="!rec" class="page-detail grid gap-4" role="status" :aria-label="t('taskNotes.page.loading')">
    <Skeleton class="h-6 w-64" /><Skeleton class="h-11 w-96" /><Skeleton class="h-40 w-full" />
  </div>
  <CoreModulePage
    v-else
    :tabs="tabs"
    record-module="TaskNotes"
    :active-tab="tab"
    :bare="embedded"
    :endpoint="`/task-notes/${rec.uuid}/activity`"
    :record="rec"
    :breadcrumb="breadcrumb"
    :title="rec.title"
    :icon="headerIcon"
    :status="headerStatus"
    :code="headerCode"
    :updated-at="updatedAt"
    :refreshing="loading"
    :more-items="moreItems"
    module="task-notes"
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
      <Button v-if="canEdit" variant="outline" @click="edit"><Icon name="Pencil" :size="14" />{{ t('taskNotes.edit') }}</Button>
    </template>
    <template #default="{ tab: current }">
      <p v-if="headerLocked" class="flex items-center gap-2 rounded-lg border bg-muted/40 px-3 py-2 text-sm text-muted-foreground" data-testid="locked-note"><Icon name="Lock" :size="14" class="shrink-0" />{{ t('taskNotes.locked', { status: headerLocked }) }}</p>
      <div v-if="current === 'overview'" class="grid gap-4">
        <FactSections :sections="sections" />
      </div>
    </template>
  </CoreModulePage>
</template>
