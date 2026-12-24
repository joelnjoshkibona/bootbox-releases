<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { data } from '@/app/data'
import { useMe } from '@/app/lib/session'
import { useRecord } from '@/app/lib/useRecord'
import RecordPage from '@/components/app/record/RecordPage.vue'
import { useRecordActions } from '@/components/app/record/useRecordActions'
import TaskNotesSheet from './TaskNotesSheet.vue'
import type { TaskNotesRow } from './types'
import Card from '@/components/ui/Card.vue'
import Row from '@/components/ui/Row.vue'

/** One task note: its facts, its declared actions and Edit (the form sheet); it works in every data mode. */
const { t } = useI18n()
const { can } = useMe()
const route = useRoute()
const router = useRouter()
const uuid = computed(() => String(route.params.uuid))
const R = useRecord<TaskNotesRow>((signal) => data.view<TaskNotesRow>('TaskNotes', uuid.value, signal), uuid)
const rec = computed(() => R.record.value)
onMounted(() => void R.load())
const workflow = {}
const locked = false
const top = undefined
const actions = useRecordActions<TaskNotesRow>({ module: 'TaskNotes', record: () => rec.value, label: () => String(rec.value?.title ?? ''), ...workflow, onDone: () => void R.load() })
const sheet = ref(false)
const listPath = computed(() => `/${String(route.params.org)}/task-notes`)
/** After Edit: the page reads it again; a deleted task note goes back to the list. */
async function changed() {
  await R.load()
  if (R.notFound.value) void router.replace(listPath.value)
}
</script>

<template>
  <RecordPage :title="rec ? String(rec.title) : ''" :parent="listPath" :loading="R.loading.value" :not-found="R.notFound.value" :failed="R.failed.value" :header="actions.header.value" :more="actions.more.value" :can-edit="can('TaskNotes.edit') && !locked" :locked="locked" :top="top" module="TaskNotes" :record="rec" @retry="R.load()" @edit="sheet = true" @run="actions.run">
    <template #status>
    </template>
    <template #facts>
      <Card :title="t('phone.sections.links')" icon="Link"><Row :k="t('taskNotes.task')" :v="rec?.task?.name || '–'" /></Card>
      <Card v-if="rec?.body" :title="t('taskNotes.body')" icon="AlignLeft"><p class="whitespace-pre-line py-2 text-sm">{{ rec.body }}</p></Card>
    </template>
    <template #lines>
    </template>
  </RecordPage>
  <TaskNotesSheet :open="sheet" :row="rec" @close="sheet = false" @changed="changed" />
</template>
