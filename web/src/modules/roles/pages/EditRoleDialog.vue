<script setup lang="ts">
import { DraftBanner, DraftStatus } from '@/components/app/drafts'
import { FormHost, useFormContext } from '@/components/app/forms'
import { Field } from '@/components/ui/field'
import { Button } from '@/components/ui/button'
import type { FormContext } from '@/app/forms'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import { useFormDraft } from '@/app/composables/useDraft'
import { NotSavedYet } from '@/app/lib/held'
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { editRole, fieldError, loadAllRoles, type RoleRow } from '@/modules/roles/pages/roles'

/* Edit role (prototype "Edit role" dialog): the name of a custom role and the description of any; main role names are fixed. */
const props = withDefaults(defineProps<{ open?: boolean; page?: boolean; context?: FormContext; role: RoleRow; onSaved?: (role: RoleRow) => void }>(), {
  open: false,
  page: false,
  context: undefined,
  onSaved: undefined,
})
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()
const fc = useFormContext(() => props.context)

const form = reactive({ name: String(fc.start('name', props.role.name)), description: String(fc.start('description', props.role.description ?? '')) })
const names = ref<string[]>([])
const saving = ref(false)
const serverName = ref('')
const failed = ref(false)

const draft = useFormDraft({
  module: 'Roles',
  uuid: props.role.uuid,
  title: () => `${props.role.name}: ${t('roles.edit.title')}`,
  getPayload: () => ({ name: form.name, description: form.description }),
  applyPayload: (p) => Object.assign(form, p),
})
watch(
  () => props.open || props.page,
  (v) => {
    if (v) void nextTick(() => draft.arm())
  },
  { immediate: true },
)
onMounted(async () => {
  try {
    names.value = (await loadAllRoles()).filter((r) => r.uuid !== props.role.uuid).map((r) => r.name.toLowerCase())
  } catch {
    names.value = []
  }
})

const taken = computed(() => !props.role.is_main && names.value.includes(form.name.trim().toLowerCase()))
const nameError = computed(() => (taken.value ? t('roles.new_dialog.nameTaken') : serverName.value))
const valid = computed(() => form.name.trim().length >= 2 && !taken.value)

async function save() {
  if (!valid.value || saving.value) return
  saving.value = true
  serverName.value = ''
  failed.value = false
  try {
    const saved = await editRole(props.role.uuid, { name: form.name.trim(), description: form.description.trim(), ...fc.body() })
    await draft.discardOnSuccess()
    emit('update:open', false)
    props.onSaved?.(saved)
  } catch (e) {
    if (e instanceof NotSavedYet) return
    serverName.value = fieldError(e, 'name') ?? ''
    failed.value = !serverName.value
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <FormHost :open="open" :page="page" :context="context" :draft="draft" :title="fc.title(t('roles.edit.title'))" :description="role.is_main ? t('roles.edit.descMain') : t('roles.edit.descCustom')" @update:open="emit('update:open', $event)">
    <DraftBanner :draft="draft" />
    <div class="grid gap-3">
      <Field id="er-name" :label="t('roles.edit.name')" :error="nameError">
        <Input v-model="form.name" :disabled="role.is_main" />
      </Field>
      <div class="grid gap-1.5">
        <label for="er-desc" class="text-sm font-medium">{{ t('roles.edit.description') }}</label>
        <Textarea id="er-desc" v-model="form.description" :rows="3" />
      </div>
      <p v-if="failed" class="text-xs text-destructive" role="alert">{{ t('roles.edit.failed') }}</p>
    </div>
    <template #status><DraftStatus :draft="draft" /></template>
    <template #footer>
      <Button :disabled="!valid || saving" @click="save">{{ t('roles.edit.save') }}</Button>
    </template>
  </FormHost>
</template>
