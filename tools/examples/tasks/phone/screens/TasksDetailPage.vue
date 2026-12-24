<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { data } from '@/app/data'
import { useMe } from '@/app/lib/session'
import { useRecord } from '@/app/lib/useRecord'
import RecordPage from '@/components/app/record/RecordPage.vue'
import { useRecordActions } from '@/components/app/record/useRecordActions'
import TasksSheet from './TasksSheet.vue'
import type { TasksRow } from './types'
import { STATUSES } from './types'
import { DATA_MODE } from '@/app/data'
import { intl } from '@/app/i18n'
import { TONES, useWorkflow } from '@/app/lib/workflowStatuses'
import Card from '@/components/ui/Card.vue'
import MediaView from '@/components/ui/MediaView.vue'
import Row from '@/components/ui/Row.vue'

/** One task: its facts, its declared actions and Edit (the form sheet); it works in every data mode. */
const { t } = useI18n()
const { can } = useMe()
const route = useRoute()
const router = useRouter()
const uuid = computed(() => String(route.params.uuid))
const R = useRecord<TasksRow>((signal) => data.view<TasksRow>('Tasks', uuid.value, signal), uuid)
const rec = computed(() => R.record.value)
onMounted(() => void R.load())
const { locale } = useI18n()
const statuses = useWorkflow('task', STATUSES)
const day = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString(intl(locale.value), { day: 'numeric', month: 'short', year: 'numeric' }) : '')
const status = computed(() => statuses.byId(rec.value?.task_status_id))
const workflow = { statuses, statusColumn: 'task_status_id' }
// A record in a locked status (approved, paid) is not edited
const locked = computed(() => !!status.value && statuses.locked(status.value))
const top = undefined
const actions = useRecordActions<TasksRow>({ module: 'Tasks', record: () => rec.value, label: () => String(rec.value?.name ?? ''), ...workflow, onDone: () => void R.load() })
const sheet = ref(false)
const listPath = computed(() => `/${String(route.params.org)}/tasks`)
/** After Edit: the page reads it again; a deleted task goes back to the list. */
async function changed() {
  await R.load()
  if (R.notFound.value) void router.replace(listPath.value)
}
</script>

<template>
  <RecordPage :title="rec ? String(rec.name) : ''" :parent="listPath" :loading="R.loading.value" :not-found="R.notFound.value" :failed="R.failed.value" :header="actions.header.value" :more="actions.more.value" :can-edit="can('Tasks.edit') && !locked" :locked="locked" :top="top" module="Tasks" :record="rec" @retry="R.load()" @edit="sheet = true" @run="actions.run">
    <template #status>
      <span v-if="status" :class="['inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium', TONES[status.tone].cls]" data-testid="record-status"><span :class="['h-1.5 w-1.5 rounded-full', TONES[status.tone].dot]"></span>{{ statuses.label(status, locale) }}</span>
    </template>
    <template #facts>
      <Card v-if="rec?.photo || rec?.assignee || DATA_MODE !== 'phone' || rec?.due_date" :title="t('phone.sections.details')" icon="ListChecks">
        <Row v-if="rec?.photo" :k="t('tasks.photo')" data-testid="tasks-photo-file"><MediaView :value="rec.photo" :size="56" /></Row>
        <Row v-if="rec?.assignee" :k="t('tasks.assignee')" :v="rec.assignee.name" />
        <Row v-if="DATA_MODE !== 'phone'" :k="t('tasks.location')" :v="rec?.location?.name || '–'" />
        <Row v-if="rec?.due_date" :k="t('tasks.due')" :v="day(rec.due_date)" />
      </Card>
      <Card v-if="rec?.description" :title="t('tasks.description')" icon="AlignLeft"><p class="whitespace-pre-line py-2 text-sm">{{ rec.description }}</p></Card>
    </template>
    <template #lines>
    </template>
  </RecordPage>
  <TasksSheet :open="sheet" :row="rec" @close="sheet = false" @changed="changed" />
</template>
