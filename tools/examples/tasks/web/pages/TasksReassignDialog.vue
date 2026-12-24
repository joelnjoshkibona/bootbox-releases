<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { ApiError } from '@/app/lib/api'
import { reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { TasksRow } from '@/modules/tasks/api'
import { ApiSelect } from '@/components/app/api-select'

/* Reassign a task (module.json "actions.reassign"). Written once by the generator: this file is yours. */
const props = defineProps<{ open?: boolean; row: TasksRow; submit: (data: Record<string, unknown>) => Promise<void> }>()
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()

const form = reactive({
  assignee_id: (props.row.assignee_id ?? null) as number | null,
})
const errors = ref<Record<string, string[]>>({})
const error = ref('')
const busy = ref(false)
const valid = () => form.assignee_id !== null

async function save() {
  if (busy.value || !valid()) return
  busy.value = true
  errors.value = {}
  error.value = ''
  try {
    await props.submit({
      assignee_id: Number(form.assignee_id),
    })
    emit('update:open', false)
  } catch (e) {
    if (e instanceof ApiError && e.status === 422 && Object.keys(e.errors).length) errors.value = e.errors
    else error.value = e instanceof ApiError ? e.message : t('tasks.actions.failed')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <AppDialog :open="open" :title="t('tasks.actions.reassign.label')" :description="row.name" @update:open="emit('update:open', $event)">
    <form class="grid gap-4" @submit.prevent="save">
      <ApiSelect v-model="form.assignee_id" module="users" required :label="t('tasks.form.assignee')" :error="errors.assignee_id?.[0]" />
      <p v-if="error" class="text-sm text-destructive" role="alert">{{ error }}</p>
    </form>
    <template #footer>
      <Button variant="outline" @click="emit('update:open', false)">{{ t('common.cancel') }}</Button>
      <Button :disabled="busy || !valid()" @click="save"><Icon :name="busy ? 'LoaderCircle' : 'UserRoundCog'" :size="14" :class="busy && 'animate-spin'" />{{ t('tasks.actions.reassign.label') }}</Button>
    </template>
  </AppDialog>
</template>
