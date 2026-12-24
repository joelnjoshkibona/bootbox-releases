<script setup lang="ts">
import { DraftBanner, DraftStatus } from '@/components/app/drafts'
import { provideUploads } from '@/components/app/media'
import { Field } from '@/components/ui/field'
import { Button } from '@/components/ui/button'
import { FormHost, useFormContext } from '@/components/app/forms'
import type { FormContext } from '@/app/forms'
import { useFormDraft } from '@/app/composables/useDraft'
import { ApiError } from '@/app/lib/api'
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ChildParent } from '@/app/modules'
import { taskNotesApi, type TaskNotesRow } from '@/modules/task-notes/api'
import { ApiSelect } from '@/components/app/api-select'
import { LockedField } from '@/components/app/locked-field'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'

/* New / edit task note: a form keeps a draft while typed, and a server error lands on its field. */
const props = defineProps<{ open?: boolean; row?: TaskNotesRow; parent?: ChildParent; onSaved?: (row: TaskNotesRow) => void; page?: boolean; context?: FormContext }>()
// the settings it was opened with (openForm): what was prefilled, and the fixed fields the server checks again on save
const fc = useFormContext(() => props.context)
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()

const form = reactive({
  title: props.row?.title ?? '',
  body: props.row?.body ?? '',
  task_id: (props.row?.task_id ?? null) as number | null,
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
  module: 'TaskNotes',
  moduleGroup: 'Custom',
  uuid: props.row?.uuid,
  title: () => `${t(props.row ? 'taskNotes.form.editTitle' : 'taskNotes.form.newTitle')}: ${form.title || '…'}`,
  getPayload: () => ({ ...form }),
  applyPayload: (p) => Object.assign(form, p),
})
onMounted(() => void draft.arm())

/** The form can be saved: its own fields are filled in. */
function fieldsValid(): boolean {
  return form.title.trim().length > 0 && (props.parent?.via === 'task_id' || form.task_id !== null)
}
const valid = computed(() => fieldsValid())

/** What the API takes from the form's own fields. */
function payload() {
  return {
    title: form.title.trim(),
    body: form.body.trim() || null,
    task_id: Number(form.task_id),
  }
}

async function save() {
  if (!valid.value || saving.value) return
  saving.value = true
  errors.value = {}
  try {
    const body = { ...payload(), ...fc.body() }
    // on a parent's child tab the link to the parent is the route's, never the form's
    if (props.parent) delete (body as Record<string, unknown>)[props.parent.via]
    const saved = props.row ? await taskNotesApi.edit(props.row.uuid, body, props.parent) : await taskNotesApi.create(body, props.parent)
    await draft.discardOnSuccess()
    emit('update:open', false)
    props.onSaved?.(saved)
  } catch (e) {
    // field errors land on their fields; any other refusal (a 409, a reason) shows under the first one
    errors.value = e instanceof ApiError && Object.values(e.errors).some(Array.isArray) ? e.errors : { title: [e instanceof ApiError && e.message ? e.message : t('taskNotes.form.failed')] }
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <FormHost :open="open" :page="page" :context="context" :draft="draft" :title="row ? t('taskNotes.form.editTitle') : fc.title(t('taskNotes.form.newTitle'))" :size="size" @update:open="emit('update:open', $event)">
    <DraftBanner :draft="draft" />
    <!-- two columns from sm; long fields span both (sm:col-span-2); one column on a phone -->
    <div class="grid grid-cols-[minmax(0,1fr)] gap-4 sm:grid-cols-2" data-testid="form-fields">
      <Field id="task-notes-title" :label="t('taskNotes.form.title')" required :error="errors.title">
        <Input v-model="form.title" />
      </Field>
      <ApiSelect v-if="parent?.via !== 'task_id'" v-model="form.task_id" module="tasks" required :label="t('taskNotes.form.task')" :error="errors.task_id?.[0]" />
      <LockedField v-else :label="t('taskNotes.form.task')" :value="parent?.label ?? ''" />
      <Field id="task-notes-body" class="sm:col-span-2" :label="t('taskNotes.form.body')" :error="errors.body">
        <Textarea v-model="form.body" :rows="3" />
      </Field>
    </div>
    <template #status><DraftStatus :draft="draft" /></template>
    <template #footer>
      <Button :disabled="!valid || saving || uploads.busy > 0" @click="save">{{ t('taskNotes.form.save') }}</Button>
    </template>
  </FormHost>
</template>
