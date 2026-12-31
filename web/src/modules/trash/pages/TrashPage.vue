<script setup lang="ts">
import { announceChange } from '@/app/dialogs/changes'
import { backend } from '@/app/backend'
import { DeleteDialog } from '@/components/app/delete-dialog'
import { ListCard, ListRows, useQuickFilter, type ListColumn, type QuickTab } from '@/components/app/list-card'
import type { ListResponse } from '@/app/composables/useListQuery'
import { EmptyState } from '@/components/app/states'
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { DropdownMenu, type MenuItem } from '@/components/ui/dropdown-menu'
import { Icon } from '@/components/ui/icon'
import { useListQuery } from '@/app/composables/useListQuery'
import { absoluteTime } from '@/app/lib/logs'
import { whenParts } from '@/app/lib/relativeTime'
import { useAuthStore } from '@/app/stores/auth'
import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { emptyTrash, purgeRecord, restoreRecord, withText, type TrashModule, type TrashRow } from '@/modules/trash/pages/trash'
import { NotSavedYet } from '@/app/lib/held'
import { ApiError } from '@/app/lib/apiError'

/*
 * /:org/trash (prototype TrashPage in parts_system.js): every deleted record the user may see, from every module
 * that soft-deletes, as one ListCard: module quick tabs (the `module` filter), who deleted it and when, the days left
 * before it goes for good (a warning under a week) and what was deleted with it. Restore (Trash.restore) puts it back
 * with what went with it; Delete for good and Empty trash (Trash.purge) are behind the YES gate. Records go for good
 * after 30 days (trash:purge, a scheduled task).
 */
const { t, locale } = useI18n()
const auth = useAuthStore()

const modules = ref<TrashModule[]>([])
const LS = useListQuery<TrashRow>('/trash/list', {
  noun: t('trash.noun'),
  sorts: [
    { value: 'deleted_at', label: t('trash.sorts.deleted') },
    { value: 'days_left', label: t('trash.sorts.left') },
    { value: 'label', label: t('trash.sorts.label') },
    { value: 'module_label', label: t('trash.sorts.module') },
  ],
  defaultSort: 'deleted_at',
  defaultOrder: 'desc',
  perPage: 25,
  fetcher: async (endpoint, query, signal) => {
    const res = (await backend().list<TrashRow>(endpoint, query, signal)) as ListResponse<TrashRow> & { modules?: TrashModule[] }
    modules.value = res.modules ?? []
    return res
  },
})

const canRestore = computed(() => auth.can('Trash.restore'))
const canPurge = computed(() => auth.can('Trash.purge'))

const tabs = computed<QuickTab[]>(() => [
  { value: 'all', label: t('trash.tabs.all'), count: modules.value.reduce((n, m) => n + m.count, 0) },
  ...modules.value.map((m) => ({ value: m.value, label: m.label, count: m.count })),
])
const quick = useQuickFilter(LS, 'module')

const when = (iso: string | null) => {
  if (!iso) return '–'
  const p = whenParts(iso)
  return t(`trash.when.${p.key}`, 'n' in p ? { n: p.n } : {})
}
const deletedBy = (r: TrashRow) => t('trash.deletedBy', { name: r.deleted_by?.name ?? t('trash.someone'), when: when(r.deleted_at) })
const left = (r: TrashRow) => (r.days_left < 1 ? t('trash.leftToday') : t('trash.left', { n: r.days_left }, r.days_left))

const columns = computed<ListColumn<TrashRow>[]>(() => [
  { key: 'label', label: t('trash.columns.record'), identity: true, priority: 1, sort: 'label', text: (r) => r.label },
  { key: 'module', label: t('trash.columns.module'), priority: 4, fold: 'badge', sort: 'module_label', text: (r) => r.module_label, variant: () => 'outline' },
  { key: 'by', label: t('trash.columns.by'), priority: 3, sort: 'deleted_at', text: deletedBy },
  { key: 'left', label: t('trash.columns.left'), status: true, priority: 2, sort: 'days_left', text: left, variant: (r) => (r.warn ? 'warning' : 'secondary') },
])
const baseMeta = (r: TrashRow) => (r.with.length ? t('trash.with', { list: withText(t, r.with) }) : '')

const menuFor = (): MenuItem[] => [
  ...(canRestore.value ? [{ id: 'restore', label: t('trash.restore'), icon: 'Undo2' }] : []),
  ...(canPurge.value ? [...(canRestore.value ? [{ separator: true } as MenuItem] : []), { id: 'purge', label: t('trash.purge'), icon: 'Trash2' }] : []),
]
const busy = ref<string | null>(null)

async function restore(r: TrashRow) {
  busy.value = r.uuid
  try {
    const res = await restoreRecord(r)
    const w = res?.data?.with ?? []
    toast(t('trash.restored', { name: r.label }), w.length ? t('trash.restoredWith', { list: withText(t, w) }) : t('trash.restoredAlone'), 'Undo2')
    // back in its module: what is open of it shows it again
    announceChange({ module: r.module, id: r.uuid, change: 'created' })
    for (const x of w) announceChange({ module: x.module, id: null, change: 'created' })
    LS.load()
  } catch (e) {
    if (e instanceof NotSavedYet) return
    // the module's own reason (its parent is in the trash too, its name is taken), in the server's words
    if (e instanceof ApiError && e.status === 422 && e.message) toast(t('trash.notRestored', { name: r.label }), { description: e.message, tone: 'danger', icon: 'CircleAlert' })
    else toast(t('trash.restoreFailed'), { tone: 'danger', icon: 'CircleAlert' })
  } finally {
    busy.value = null
  }
}

/* The YES gate: one record (Delete for good) or the whole trash (Empty trash). */
const D = reactive<{ open: boolean; row: TrashRow | null }>({ open: false, row: null })
const askPurge = (r: TrashRow) => Object.assign(D, { open: true, row: r })
const askEmpty = () => Object.assign(D, { open: true, row: null })
const dialogDeps = computed(() => (D.row?.with ?? []).map((w) => ({ label: t('trash.withItem', { n: w.count, module: w.module_label }, w.count), icon: 'Link' })))

async function purge() {
  const row = D.row
  D.open = false
  try {
    if (row) {
      await purgeRecord(row)
      toast(t('trash.purged'), row.label, 'Trash2')
    } else {
      const res = await emptyTrash()
      const deleted = res?.data?.deleted ?? 0
      const kept = res?.data?.kept ?? 0
      toast(t('trash.emptied'), kept ? t('trash.emptiedKept', { n: deleted, kept }) : t('trash.emptiedBody', { n: deleted }, deleted), 'Trash2')
    }
  } catch (e) {
    if (!(e instanceof NotSavedYet)) toast(row ? t('trash.purgeFailed') : t('trash.emptyFailed'), { tone: 'danger', icon: 'CircleAlert' })
  }
  LS.load()
}

function onMenu(r: TrashRow, it: MenuItem) {
  if (it.id === 'restore') void restore(r)
  else if (it.id === 'purge') askPurge(r)
}
const filtered = computed(() => LS.activeCount.value > 0 || !!LS.search.value)
</script>

<template>
  <div class="page-wide grid grid-cols-[minmax(0,1fr)] gap-4">
    <div class="flex items-center gap-3">
      <span class="grid h-11 w-11 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"><Icon name="Trash2" :size="20" /></span>
      <div class="min-w-0">
        <h2 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ t('trash.title') }}</h2>
        <p class="text-sm text-muted-foreground">{{ t('trash.subtitle') }}</p>
      </div>
    </div>

    <div v-if="LS.error.value && !LS.rows.value.length" class="grid justify-items-center gap-2 rounded-xl border border-dashed p-10 text-center" role="alert">
      <p class="flex items-center gap-2 text-sm text-destructive"><Icon name="CircleAlert" :size="15" />{{ t('trash.loadFailed') }}</p>
      <Button variant="outline" size="sm" @click="LS.load()">{{ t('trash.retry') }}</Button>
    </div>
    <ListCard v-else v-model:quick="quick" :list="LS" :tabs="tabs">
      <template #actions>
        <Button v-if="canPurge && LS.rows.value.length" size="sm" variant="outline" class="text-destructive" @click="askEmpty"><Icon name="Trash2" :size="15" /><span class="hidden sm:inline">{{ t('trash.empty') }}</span></Button>
      </template>
      <ListRows v-if="LS.rows.value.length" :list="LS" :rows="LS.rows.value" :columns="columns" :row-key="(r) => `${r.module}:${r.uuid}`" :clickable="false" :base-meta="baseMeta">
        <template #icon><span class="grid h-9 w-9 place-items-center rounded-lg bg-muted text-muted-foreground"><Icon name="Trash2" :size="16" /></span></template>
        <template #cell-by="{ row }"><span class="text-muted-foreground" :title="absoluteTime(row.deleted_at, locale)">{{ deletedBy(row) }}</span></template>
        <template #actions="{ row }">
          <div class="flex items-center gap-1">
            <Button v-if="canRestore" variant="outline" size="sm" class="hidden h-8 sm:inline-flex" :disabled="busy === row.uuid" @click="restore(row)"><Icon :name="busy === row.uuid ? 'LoaderCircle' : 'Undo2'" :size="14" :class="busy === row.uuid && 'animate-spin'" />{{ t('trash.restore') }}</Button>
            <DropdownMenu v-if="menuFor().length" :items="menuFor()" @select="onMenu(row, $event)"><template #trigger><Button variant="ghost" size="icon-sm" :aria-label="t('trash.actionsFor', { name: row.label })"><Icon name="EllipsisVertical" :size="15" /></Button></template></DropdownMenu>
          </div>
        </template>
      </ListRows>
      <EmptyState v-else-if="filtered" variant="list" icon="SearchX" :title="t('trash.noMatch')" :action="{ label: t('listToolbar.clearAll'), onClick: () => LS.clearAll() }" />
      <EmptyState v-else-if="!LS.loading.value" variant="list" icon="Trash2" :title="t('trash.emptyTitle')" :description="t('trash.emptyHint')" />
    </ListCard>

    <DeleteDialog v-model:open="D.open" :title="D.row ? t('trash.purgeTitle') : t('trash.emptyTrashTitle')" :name="D.row ? D.row.label : t('trash.everything')" :deps="dialogDeps" @confirm="purge" />
  </div>
</template>
