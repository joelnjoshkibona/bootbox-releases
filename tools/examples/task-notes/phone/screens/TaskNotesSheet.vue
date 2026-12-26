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
import type { TaskNotesRow } from './types'
import { INPUT, TEXTAREA } from '@/app/lib/systemInput'
import RecordPick from '@/components/ui/RecordPick.vue'

/** A new task note, or one to change or delete. The field errors are the store's (the API, or the phone's rules). */
/** `context`: opened with settings (openForm('task-notes.create', …)): fields filled, locked, hidden or disabled. */
const props = defineProps<{ open: boolean; row: TaskNotesRow | null; parent?: ParentScope; context?: FormContext | null }>()
const emit = defineEmits<{ close: []; changed: []; saved: [record: unknown] }>()
const { t } = useI18n()
const { can } = useMe()
/** The buttons' words while a save or a delete waits for approval. */
const waits = useWaits('TaskNotes', () => !!props.row)
const title = ref('')
const body = ref('')
const task_id = ref<number | string | null>(null)
const errors = ref<Record<string, string>>({})
const saving = ref(false)
const editing = computed(() => !!props.row)

watch(() => props.open, (o) => {
  if (!o) return
  title.value = props.row?.title ?? ''
  body.value = props.row?.body ?? ''
  task_id.value = props.row?.task_id ?? null
  errors.value = {}
  if (!props.row) applyContext(props.context, { title, body, task_id })
}, { immediate: true })

/** B5: what is typed here is kept on the phone, so it survives the app being killed; the banner offers it back. */
const draft = useDraft({
  key: () => 'taskNotes.' + (props.row?.uuid ?? 'new'),
  open: () => props.open,
  get: () => ({
    title: title.value,
    body: body.value,
    task_id: task_id.value,
  }),
  apply: (p) => {
    title.value = p.title
    body.value = p.body
    task_id.value = p.task_id
  },
})

/** The form can be saved. */
const valid = computed(() => {
  return title.value.trim().length > 0 && (!!props.parent || task_id.value !== null)
})

async function save() {
  saving.value = true
  errors.value = {}
  try {
    const saved = await data.save(
      'TaskNotes',
      {
        title: title.value.trim(),
        body: body.value.trim() || null,
        task_id: task_id.value,
      },
      props.row?.uuid,
      props.parent,
      props.row ? undefined : savedContext(props.context),
    )
    await draft.done()
    toast(t('taskNotes.saved'), '', 'Check')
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
  const yes = waits.remove || (await ask({ title: t('taskNotes.deleteTitle'), text: t('taskNotes.deleteText', { name: String(props.row.title) }), action: t('taskNotes.delete'), tone: 'destructive', cancel: t('taskNotes.keep') }))
  if (!yes) return
  await data.remove('TaskNotes', props.row.uuid)
  toast(t('taskNotes.deleted'), '', 'Trash2')
  emit('changed')
  emit('close')
}
</script>

<template>
  <Sheet :open="open" :title="editing ? t('taskNotes.edit') : context?.title || t('taskNotes.new')" @close="emit('close')">
    <DraftBanner :draft="draft" />
    <div class="space-y-3 px-4 pb-4">
      <FormField name="title" :label="t('taskNotes.fields.title')" :context="context">
        <input v-model="title" type="text" :class="INPUT" :aria-label="t('taskNotes.fields.title')" data-testid="task-notes-title" />
        <ErrorLine :show="!!errors.title">{{ errors.title }}</ErrorLine>
      </FormField>
      <FormField name="body" :label="t('taskNotes.body')" :context="context">
        <textarea v-model="body" :class="TEXTAREA" :aria-label="t('taskNotes.body')" data-testid="task-notes-body" />
        <ErrorLine :show="!!errors.body">{{ errors.body }}</ErrorLine>
      </FormField>
      <FormField v-if="!parent" name="task_id" :label="t('taskNotes.task')" :context="context">
        <RecordPick v-model="task_id" module="Tasks" :label="t('taskNotes.task')" :display="row?.task?.name" testid="task-notes-task_id" />
        <ErrorLine :show="!!errors.task_id">{{ errors.task_id }}</ErrorLine>
      </FormField>
    </div>
    <template #footer>
      <div :class="editing && can('TaskNotes.delete') ? 'grid grid-cols-2 gap-2' : ''">
        <Btn v-if="editing && can('TaskNotes.delete')" v="destructive-outline" @click="remove">{{ waits.remove ?? t('taskNotes.delete') }}</Btn>
        <Btn full :disabled="saving || !valid" @click="save">{{ waits.save ?? t('taskNotes.save') }}</Btn>
      </div>
    </template>
  </Sheet>
</template>
