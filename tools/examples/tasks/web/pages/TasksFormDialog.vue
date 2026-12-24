<script setup lang="ts">
import { DraftBanner, DraftStatus } from '@/components/app/drafts'
import { provideUploads } from '@/components/app/media'
import { Field } from '@/components/ui/field'
import { Button } from '@/components/ui/button'
import { FormHost, useFormContext } from '@/components/app/forms'
import type { FormContext } from '@/app/forms'
import { ApiSelect } from '@/components/app/api-select'
import { useFormDraft } from '@/app/composables/useDraft'
import { ApiError } from '@/app/lib/api'
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ChildParent } from '@/app/modules'
import { tasksApi, type TasksRow } from '@/modules/tasks/api'
import { useWorkflow } from '@/app/lib/workflowStatuses'
import { DatePicker } from '@/components/app/date-picker'
import { LockedField } from '@/components/app/locked-field'
import { FilePicker } from '@/components/app/media'
import { Input } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'

/* New / edit task: a form keeps a draft while typed, and a server error lands on its field. */
const props = defineProps<{ open?: boolean; row?: TasksRow; parent?: ChildParent; onSaved?: (row: TasksRow) => void; page?: boolean; context?: FormContext }>()
// the settings it was opened with (openForm): what was prefilled, and the fixed fields the server checks again on save
const fc = useFormContext(() => props.context)
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()
const { locale } = useI18n()
const statuses = useWorkflow('task')
/* the organization's statuses in their order; a new task starts in the first, and a status an action leads to is reached by that action. */
const statusOptions = computed(() => statuses.rows.value.filter((s) => !['done'].includes(s.code)).map((s) => ({ value: s.id, label: statuses.label(s, locale.value) })))

const form = reactive({
  name: props.row?.name ?? '',
  description: props.row?.description ?? '',
  task_status_id: props.row?.task_status_id as number | undefined,
  due_date: props.row?.due_date ?? '',
  assignee_id: (props.row?.assignee_id ?? null) as number | null,
  photo: props.row?.photo ?? '',
  location_id: (props.row?.location_id ?? null) as number | null,
})
// a new one starts from what its link prefilled
if (!props.row) Object.assign(form, fc.context.value.prefill)
const errors = ref<Record<string, string[]>>({})
/* The dialog's width (a priced document's lines want the widest). */
const size = 'lg'
const saving = ref(false)
// It is not saved while one of its files is still uploading (it would be saved without it)
const uploads = provideUploads()

const draft = useFormDraft({
  module: 'Tasks',
  moduleGroup: 'Custom',
  uuid: props.row?.uuid,
  title: () => `${t(props.row ? 'tasks.form.editTitle' : 'tasks.form.newTitle')}: ${form.name || '…'}`,
  getPayload: () => ({ ...form }),
  applyPayload: (p) => Object.assign(form, p),
})
onMounted(() => void draft.arm())

/** The form can be saved: its own fields are filled in. */
function fieldsValid(): boolean {
  return form.name.trim().length > 0
}
const valid = computed(() => fieldsValid() && form.location_id !== null)

/** What the API takes from the form's own fields. */
function payload() {
  return {
    name: form.name.trim(),
    description: form.description.trim() || null,
    ...(form.task_status_id !== undefined ? { task_status_id: Number(form.task_status_id) } : {}),
    due_date: form.due_date || null,
    assignee_id: form.assignee_id !== null ? Number(form.assignee_id) : null,
    photo: form.photo || null,
  }
}

async function save() {
  if (!valid.value || saving.value) return
  saving.value = true
  errors.value = {}
  try {
    const body = { ...payload(), ...fc.body(), location_id: Number(form.location_id) }
    // on a parent's child tab the link to the parent is the route's, never the form's
    if (props.parent) delete (body as Record<string, unknown>)[props.parent.via]
    const saved = props.row ? await tasksApi.edit(props.row.uuid, body, props.parent) : await tasksApi.create(body, props.parent)
    await draft.discardOnSuccess()
    emit('update:open', false)
    props.onSaved?.(saved)
  } catch (e) {
    // field errors land on their fields; any other refusal (a 409, a reason) shows under the first one
    errors.value = e instanceof ApiError && Object.values(e.errors).some(Array.isArray) ? e.errors : { name: [e instanceof ApiError && e.message ? e.message : t('tasks.form.failed')] }
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <FormHost :open="open" :page="page" :context="context" :draft="draft" :title="row ? t('tasks.form.editTitle') : fc.title(t('tasks.form.newTitle'))" :size="size" @update:open="emit('update:open', $event)">
    <DraftBanner :draft="draft" />
    <!-- two columns from sm; long fields span both (sm:col-span-2); one column on a phone -->
    <div class="grid grid-cols-[minmax(0,1fr)] gap-4 sm:grid-cols-2" data-testid="form-fields">
      <Field id="tasks-name" :label="t('tasks.form.name')" required :error="errors.name">
        <Input v-model="form.name" />
      </Field>
      <Field v-if="row" :label="t('tasks.form.status')" :error="errors.task_status_id">
        <Select v-model="form.task_status_id" :aria-label="t('tasks.form.status')" :options="statusOptions" :placeholder="t('tasks.form.statusFirst')" />
      </Field>
      <ApiSelect v-model="form.location_id" module="locations" required :label="t('tasks.form.location')" :error="errors.location_id?.[0]" />
      <ApiSelect v-if="parent?.via !== 'assignee_id'" v-model="form.assignee_id" module="users" :label="t('tasks.form.assignee')" :error="errors.assignee_id?.[0]" />
      <LockedField v-else :label="t('tasks.form.assignee')" :value="parent?.label ?? ''" />
      <Field :label="t('tasks.form.due')" :error="errors.due_date">
        <DatePicker v-model="form.due_date" :label="t('tasks.form.due')" />
      </Field>
      <Field class="sm:col-span-2" data-testid="tasks-photo" :error="errors.photo">
        <FilePicker v-model="form.photo" accept="image" :label="t('tasks.form.photo')" />
      </Field>
      <Field id="tasks-description" class="sm:col-span-2" :label="t('tasks.form.description')" :error="errors.description">
        <Textarea v-model="form.description" :rows="3" />
      </Field>
    </div>
    <template #status><DraftStatus :draft="draft" /></template>
    <template #footer>
      <Button :disabled="!valid || saving || uploads.busy > 0" @click="save">{{ t('tasks.form.save') }}</Button>
    </template>
  </FormHost>
</template>
