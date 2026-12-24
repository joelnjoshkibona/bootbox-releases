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
import { tasksApi, tasksBase, type TasksRow } from '@/modules/tasks/api'
import TasksFormDialog from '@/modules/tasks/pages/TasksFormDialog.vue'
import { useWorkflow } from '@/app/lib/workflowStatuses'
import { RowPicture } from '@/components/app/media'
import { RecordLink } from '@/components/app/record-link'
import { StatusPill } from '@/components/app/status-pill'

/* /:org/tasks: one ListCard. Search, sort, filters and the page are in the link. */
/* given `parent`, this is a parent's child tab: its rows only, through the parent's routes, with its own search
   and no heading; a new record is created with the parent locked. */
const props = defineProps<{ parent?: ChildParent }>()
const { t, locale } = useI18n()
const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const LS = useListQuery<TasksRow>(props.parent ? `${tasksBase(props.parent)}/list` : tasksApi.listPath, {
  local: props.parent ? true : undefined,
  searchParam: props.parent ? 'q' : undefined,
  noun: t('tasks.search.noun'),
  sorts: [
    { value: 'created_at', label: t('tasks.sorts.newest') },
    { value: 'due_date', label: t('tasks.sorts.due') },
    { value: 'name', label: t('tasks.sorts.name') },
  ],
  defaultSort: 'created_at',
  defaultOrder: 'desc',
  perPage: 25,
})

/* Quick tabs: one filter's values as tabs, in step with the Filters dialog. None until the module has a
   status: then the filter's key and its tabs, with their counts. */
const statuses = useWorkflow('task')
const counts = ref<Record<string, number>>({})
// once per load of the list (it loads on mount); a refused count keeps the last ones
watch(LS.updatedAt, () => void tasksApi.counts().then((c) => (counts.value = Object.fromEntries(c.map((x) => [String(x.value), Number(x.count)])))).catch(() => undefined))
const quickFilter = (): string => 'task_status_id'
const quickTabs = (): QuickTab[] => [
  { value: 'all', label: t('tasks.tabs.all'), count: Object.values(counts.value).reduce((a, b) => a + b, 0) },
  ...statuses.rows.value.map((s) => ({ value: String(s.id), label: statuses.label(s, locale.value), count: counts.value[String(s.id)] ?? 0 })),
]
/* A row in a locked status (approved, paid) has no Edit or Delete; the server refuses both. */
const rowLocked: (row: TasksRow) => boolean = (row) => !!statuses.byId(row.task_status_id)?.locked
const tabs = computed(() => (quickFilter() ? quickTabs() : undefined))
const quick = useQuickFilter(LS, quickFilter() || 'none')
/* A gallery ("list": "grid") shows its records as thumbnails, not rows. */
const gallery: boolean = false

const day = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString(intl(locale.value), { day: 'numeric', month: 'short', year: 'numeric' }) : '')
const columns = computed<ListColumn<TasksRow>[]>(() => [
  { key: 'name', label: t('tasks.columns.name'), identity: true, priority: 1, min: 220, sort: 'name', text: (r) => r.name },
  { key: 'status', label: t('tasks.columns.status'), status: true, priority: 2, min: 120, text: (r) => { const s = statuses.byId(r.task_status_id); return s ? statuses.label(s, locale.value) : '' } },
  { key: 'due', label: t('tasks.columns.due'), priority: 2, min: 110, fold: 'meta', metaLabel: true, sort: 'due_date', text: (r) => day(r.due_date) },
  { key: 'assignee', label: t('tasks.columns.assignee'), priority: 3, min: 150, fold: 'meta', foldSlot: true, text: (r) => r.assignee?.name ?? '' },
  { key: 'location', label: t('tasks.columns.location'), priority: 4, min: 150, fold: 'meta', foldSlot: true, text: (r) => r.location?.name ?? '' },
  { key: 'created', label: t('tasks.columns.created'), priority: 5, min: 120, fold: 'meta', metaLabel: true, sort: 'created_at', text: (r) => day(r.created_at) },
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
useDeclaredBatch(LS, { module: 'Tasks', path: 'tasks', noun: 'tasks', usable: () => !props.parent })

/* Export: the whole view as CSV, built by the API; not on a parent's tab, whose rows are the parent's. */
const exportRows = () => exportListFile(`${tasksApi.listPath}/export`, LS)

const canCreate = computed(() => !auth.viewAs && auth.can('Tasks.create'))
const canEdit = computed(() => !auth.viewAs && auth.can('Tasks.edit'))
const canDelete = computed(() => !auth.viewAs && auth.can('Tasks.delete'))

/* Nothing here yet, and nothing narrows the list (contract 13): the empty list offers the first one too. A search, a filter
   or a quick tab that matches nothing doesn't. */
const firstOne = computed(() => (canCreate.value && !LS.search.value && !LS.activeCount.value ? { label: t('tasks.new'), icon: 'Plus', onClick: () => openForm() } : undefined))

/* A row opens the task's details page. */
const openRow = (row: TasksRow) => void router.push(orgPath(String(route.params.org), `/tasks/${row.uuid}`))

function openForm(row?: TasksRow) {
  openModal(TasksFormDialog, {
    row,
    parent: props.parent,
    onSaved: (saved: TasksRow) => {
      // The toast names the record in words ("Task created · Inspect the roof")
      toast(t(row ? 'tasks.form.updated' : 'tasks.form.created'), saved.name, 'CircleCheck')
      void LS.load()
    },
  })
}
/* Delete through the gate: the dialog runs GET /tasks/{uuid}/delete/check, lists what still needs the record
   and deletes once YES is typed; the API runs the same check before it deletes. */
function remove(row: TasksRow) {
  openModal(DeleteDialog, {
    name: row.name,
    module: tasksBase(props.parent).slice(1),
    uuid: row.uuid,
    onDeleted: () => {
      toast(t('tasks.deleted'), row.name, 'Trash2')
      void LS.load()
    },
  })
}
</script>

<template>
  <!-- on a parent's tab as wide as its Overview; on its own page, a list's width -->
  <div :class="['grid grid-cols-[minmax(0,1fr)] gap-4', !parent && 'page-wide']">
    <div v-if="!parent">
      <h2 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ t('tasks.title') }}</h2>
      <p class="text-sm text-muted-foreground">{{ t('tasks.subtitle') }}</p>
    </div>
    <ListCard v-model:quick="quick" :list="LS" :tabs="tabs" :search="parent ? searchText : undefined" :refresh="!parent" @update:search="onSearch">
      <template #actions><ListShare v-if="!parent" :export-fn="exportRows" :import-of="{ module: 'Tasks', noun: t('tasks.title') }" /><Button v-if="canCreate" size="sm" @click="openForm()"><Icon name="Plus" :size="15" />{{ t('tasks.new') }}</Button></template>
      <ListRows v-if="LS.rows.value.length && !gallery" :list="LS" :rows="LS.rows.value" :columns="shown" :row-key="(r) => r.uuid" :actions-width="96" @open="openRow">
        <template #icon="{ row }"><RowPicture :uuid="row.photo" icon="ListChecks" /></template>
        <template #cell-status="{ row }"><StatusPill workflow="task" :code="statuses.byId(row.task_status_id)?.code" /></template>
        <template #cell-assignee="{ row }"><RecordLink v-if="row.assignee" module="Users" :value="{ id: row.assignee.id, uuid: row.assignee.uuid, label: row.assignee.name }" /></template>
        <template #cell-location="{ row }"><RecordLink v-if="row.location" module="Locations" :value="{ id: row.location.id, uuid: row.location.uuid, label: row.location.name }" /></template>
        <template #actions="{ row }">
          <Button v-if="canEdit && !rowLocked(row)" variant="ghost" size="icon" :aria-label="t('tasks.edit')" @click="openForm(row)"><Icon name="Pencil" :size="15" /></Button>
          <Button v-if="canDelete && !rowLocked(row)" variant="ghost" size="icon" :aria-label="t('tasks.delete')" @click="remove(row)"><Icon name="Trash2" :size="15" /></Button>
        </template>
      </ListRows>
      <EmptyState v-else-if="!LS.rows.value.length" variant="list" icon="Inbox" :title="t('tasks.empty')" :action="firstOne" />
    </ListCard>
  </div>
</template>
