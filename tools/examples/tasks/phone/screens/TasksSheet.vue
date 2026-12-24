<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { ApiError } from '@/app/lib/api'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { data, type ParentScope } from '@/app/data'
import { useDraft } from '@/app/draft/useDraft'
import { applyContext, savedContext, type FormContext } from '@/app/forms'
import FormField from '@/components/ui/FormField.vue'
import { ask } from '@/app/lib/confirm'
import { useMe } from '@/app/lib/session'
import { useWaits } from '@/app/lib/useWaits'
import { DraftBanner } from '@/components/app/phone-app'
import Btn from '@/components/ui/Btn.vue'
import ErrorLine from '@/components/ui/ErrorLine.vue'
import Sheet from '@/components/ui/Sheet.vue'
import type { TasksRow } from './types'
import { STATUSES } from './types'
import { DATA_MODE } from '@/app/data'
import { INPUT, TEXTAREA } from '@/app/lib/systemInput'
import { useWorkflow } from '@/app/lib/workflowStatuses'
import DateField from '@/components/ui/DateField.vue'
import Label from '@/components/ui/Label.vue'
import MediaField from '@/components/ui/MediaField.vue'
import OptionPick from '@/components/ui/OptionPick.vue'
import RecordPick from '@/components/ui/RecordPick.vue'

/** A new task, or one to change or delete. The field errors are the store's (the API, or the phone's rules). */
/** `context`: opened with settings (openForm('tasks.create', …)): fields filled, locked, hidden or disabled. */
const props = defineProps<{ open: boolean; row: TasksRow | null; parent?: ParentScope; context?: FormContext | null }>()
const emit = defineEmits<{ close: []; changed: []; saved: [record: unknown] }>()
const { t } = useI18n()
const { can } = useMe()
/** The buttons' words while a save or a delete waits for approval. */
const waits = useWaits('Tasks', () => !!props.row)
const { locale } = useI18n()
const statuses = useWorkflow('task', STATUSES)
const statusOptions = computed(() => statuses.rows.value.filter((s) => !['done'].includes(s.code)).map((s) => ({ value: s.id, label: statuses.label(s, locale.value) })))
const name = ref('')
const description = ref('')
const task_status_id = ref<number | null>(null)
const due_date = ref<string | null>(null)
const assignee_id = ref<number | string | null>(null)
const photo = ref<string | null>(null)
const location_id = ref<number | string | null>(null)
const errors = ref<Record<string, string>>({})
const saving = ref(false)
const editing = computed(() => !!props.row)

watch(() => props.open, (o) => {
  if (!o) return
  name.value = props.row?.name ?? ''
  description.value = props.row?.description ?? ''
  task_status_id.value = props.row?.task_status_id ?? null
  due_date.value = props.row?.due_date ?? null
  assignee_id.value = props.row?.assignee_id ?? null
  photo.value = props.row?.photo ?? null
  location_id.value = props.row?.location_id ?? null
  errors.value = {}
  if (!props.row) applyContext(props.context, { name, description, due_date, assignee_id, photo, location_id })
}, { immediate: true })

/** B5: what is typed here is kept on the phone, so it survives the app being killed; the banner offers it back. */
const draft = useDraft({
  key: () => 'tasks.' + (props.row?.uuid ?? 'new'),
  open: () => props.open,
  get: () => ({
    name: name.value,
    description: description.value,
    task_status_id: task_status_id.value,
    due_date: due_date.value,
    assignee_id: assignee_id.value,
    photo: photo.value,
    location_id: location_id.value,
  }),
  apply: (p) => {
    name.value = p.name
    description.value = p.description
    task_status_id.value = p.task_status_id
    due_date.value = p.due_date
    assignee_id.value = p.assignee_id
    photo.value = p.photo
    location_id.value = p.location_id
  },
})

/** The form can be saved. */
const valid = computed(() => {
  return name.value.trim().length > 0 && (DATA_MODE === 'phone' || location_id.value !== null)
})

async function save() {
  saving.value = true
  errors.value = {}
  try {
    const saved = await data.save(
      'Tasks',
      {
        name: name.value.trim(),
        description: description.value.trim() || null,
        ...(task_status_id.value !== null ? { task_status_id: task_status_id.value } : {}),
        due_date: due_date.value,
        assignee_id: assignee_id.value,
        photo: photo.value,
        location_id: location_id.value,
      },
      props.row?.uuid,
      props.parent,
      props.row ? undefined : savedContext(props.context),
    )
    await draft.done()
    toast(t('tasks.saved'), '', 'Check')
    emit('changed')
    emit('saved', saved)
    emit('close')
  } catch (e) {
    if (e instanceof ApiError) errors.value = Object.fromEntries(Object.entries(e.errors).map(([k, v]) => [k, Array.isArray(v) ? v[0] : String(v)]))
    else toast(t('phone.common.loadFailed'), '', 'CircleAlert')
  } finally {
    saving.value = false
  }
}
async function remove() {
  if (!props.row) return
  // while deleting waits, asking for the approval is the question
  const yes = waits.remove || (await ask({ title: t('tasks.deleteTitle'), text: t('tasks.deleteText', { name: String(props.row.name) }), action: t('tasks.delete'), tone: 'destructive', cancel: t('tasks.keep') }))
  if (!yes) return
  await data.remove('Tasks', props.row.uuid)
  toast(t('tasks.deleted'), '', 'Trash2')
  emit('changed')
  emit('close')
}
</script>

<template>
  <Sheet :open="open" :title="editing ? t('tasks.edit') : context?.title || t('tasks.new')" @close="emit('close')">
    <DraftBanner :draft="draft" />
    <div class="space-y-3 px-4 pb-4">
      <FormField name="name" :label="t('tasks.name')" :context="context">
        <input v-model="name" type="text" :class="INPUT" :aria-label="t('tasks.name')" data-testid="tasks-name" />
        <ErrorLine :show="!!errors.name">{{ errors.name }}</ErrorLine>
      </FormField>
      <FormField name="description" :label="t('tasks.description')" :context="context">
        <textarea v-model="description" :class="TEXTAREA" :aria-label="t('tasks.description')" data-testid="tasks-description" />
        <ErrorLine :show="!!errors.description">{{ errors.description }}</ErrorLine>
      </FormField>
      <div v-if="row">
        <Label>{{ t('tasks.status') }}</Label>
        <OptionPick :model-value="task_status_id" :options="statusOptions" :label="t('tasks.status')" :placeholder="t('tasks.statusFirst')" testid="tasks-task_status_id" @update:model-value="(v) => (task_status_id = v === null ? null : Number(v))" />
        <ErrorLine :show="!!errors.task_status_id">{{ errors.task_status_id }}</ErrorLine>
      </div>
      <FormField name="due_date" :label="t('tasks.due')" :context="context">
        <DateField v-model="due_date" :label="t('tasks.due')" nullable testid="tasks-due_date" />
        <ErrorLine :show="!!errors.due_date">{{ errors.due_date }}</ErrorLine>
      </FormField>
      <FormField name="assignee_id" :label="t('tasks.assignee')" :context="context">
        <RecordPick v-model="assignee_id" module="Users" :label="t('tasks.assignee')" :display="row?.assignee?.name" nullable testid="tasks-assignee_id" />
        <ErrorLine :show="!!errors.assignee_id">{{ errors.assignee_id }}</ErrorLine>
      </FormField>
      <FormField name="photo" :label="t('tasks.photo')" :context="context">
        <MediaField v-model="photo" :label="t('tasks.photo')" accept="image" testid="tasks-photo" />
        <ErrorLine :show="!!errors.photo">{{ errors.photo }}</ErrorLine>
      </FormField>
      <!-- a phone with no server has no locations: the record is the phone's -->
      <FormField v-if="DATA_MODE !== 'phone'" name="location_id" :label="t('tasks.location')" :context="context">
        <RecordPick v-model="location_id" module="Locations" :label="t('tasks.location')" :display="row?.location?.name" testid="tasks-location_id" />
        <ErrorLine :show="!!errors.location_id">{{ errors.location_id }}</ErrorLine>
      </FormField>
    </div>
    <template #footer>
      <div :class="editing && can('Tasks.delete') ? 'grid grid-cols-2 gap-2' : ''">
        <Btn v-if="editing && can('Tasks.delete')" v="destructive-outline" @click="remove">{{ waits.remove ?? t('tasks.delete') }}</Btn>
        <Btn full :disabled="saving || !valid" @click="save">{{ waits.save ?? t('tasks.save') }}</Btn>
      </div>
    </template>
  </Sheet>
</template>
