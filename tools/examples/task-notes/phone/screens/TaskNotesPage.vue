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
import TaskNotesSheet from './TaskNotesSheet.vue'
import type { TaskNotesRow } from './types'

/** TaskNotes: the list (newest first, Show more), tap one to open its page, the round button adds one. */
const { t } = useI18n()
const { can } = useMe()
const SORT = { sort: 'updated_at', order: 'desc' as const }
/* A gallery ("list": "grid") shows its records as photos, not rows. */
const gallery: boolean = false
const L = usePagedList<TaskNotesRow>('TaskNotes', { ...SORT, fetcher: (module, query, signal) => data.list<TaskNotesRow>(module, query, signal) })
const open = ref<TaskNotesRow | null>(null)
const sheet = ref(false)
function show(row: TaskNotesRow | null) {
  open.value = row
  sheet.value = true
}
const route = useRoute()
const router = useRouter()
/** a row opens its record's page. */
const openRow = (row: TaskNotesRow) => void router.push({ name: 'task-notes-record', params: { ...route.params, uuid: row.uuid } })
onMounted(() => {
  void L.load()
  // the round + sends ?new=1: open the form, and take the mark off the address so Back does not open it again
  if (route.query.new && can('TaskNotes.create')) {
    show(null)
    void router.replace({ query: { ...route.query, new: undefined } })
  }
})
</script>

<template>
  <div class="relative flex min-h-0 flex-1 flex-col">
    <Header :title="t('taskNotes.title')" />
    <div v-if="!can('TaskNotes.list')" class="scroll min-h-0 flex-1 overflow-y-auto"><Empty icon="Lock" :title="t('phone.system.noAccess')" :text="t('phone.system.noAccessText')" /></div>
    <div v-else class="scroll min-h-0 flex-1 overflow-y-auto" data-testid="task-notes-list">
      <div class="p-3 pb-20">
        <ListState :loading="L.loading.value" :failed="L.failed.value" :empty="!L.rows.value.length" empty-icon="ListChecks" :empty-title="t('taskNotes.empty')" :failed-text="t('taskNotes.loadFailed')" @retry="L.refresh">
          <RowsCard v-if="!gallery">
            <button v-for="row in L.rows.value" :key="row.uuid" type="button" class="press flex w-full items-center gap-3 px-3.5 py-2.5 text-left" @click="openRow(row)">
              <span class="min-w-0 flex-1"><span class="block break-words text-sm font-medium">{{ row.title }}</span><span class="block break-words text-xs text-muted-foreground">{{ [row.task?.name].filter(Boolean).join(' · ') }}</span></span>
            </button>
          </RowsCard>
          <div class="mt-3"><LoadMore :show="L.hasMore()" :loading="L.loadingMore.value" @more="L.more" /></div>
        </ListState>
      </div>
    </div>
    <SystemFab v-if="can('TaskNotes.create')" :label="t('taskNotes.new')" @click="show(null)" />
    <TaskNotesSheet :open="sheet" :row="open" @close="sheet = false" @changed="L.refresh" />
  </div>
</template>
