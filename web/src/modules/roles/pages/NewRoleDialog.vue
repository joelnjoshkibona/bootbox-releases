<script setup lang="ts">
import { DraftBanner, DraftStatus } from '@/components/app/drafts'
import { FormHost, useFormContext } from '@/components/app/forms'
import { toast } from '@/components/app/toast'
import { Field } from '@/components/ui/field'
import { Button } from '@/components/ui/button'
import type { FormContext } from '@/app/forms'
import { orgPath } from '@/app/lib/menus'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import { Select } from '@/components/ui/select'
import { useFormDraft } from '@/app/composables/useDraft'
import { NotSavedYet } from '@/app/lib/held'
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { roleIcon } from '@/modules/roles/pages/roleIcon'
import { createRole, fieldError, loadAllRoles, type RoleRow } from '@/modules/roles/pages/roles'

/*
 * New custom role (prototype NewRoleDialog): a name, a description and "Start from", which copies another
 * role's permissions once. Main roles are never created here. Drafts keep a half-typed role.
 * The module's create form (openForm('roles.create', …), ?form=roles.create): a link may prefill name, description
 * or start_from. After saving it opens the new role on its permissions (`after: 'open'`, the default, or the caller's
 * onCreated), starts another (`stay`) or goes back.
 */
const props = withDefaults(defineProps<{ open?: boolean; page?: boolean; context?: FormContext; onCreated?: (role: RoleRow, from: RoleRow | null) => void }>(), {
  open: false,
  page: false,
  context: undefined,
  onCreated: undefined,
})
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const fc = useFormContext(() => props.context)

const NONE = '__none'
const fresh = () => ({ name: String(fc.start('name', '')), description: String(fc.start('description', '')), from: String(fc.start('start_from', NONE)) })
const form = reactive(fresh())
const roles = ref<RoleRow[]>([])
const saving = ref(false)
const serverName = ref('')
const failed = ref(false)

const draft = useFormDraft({
  module: 'Roles',
  title: () => `${t('roles.new_dialog.title')}: ${form.name || '…'}`,
  getPayload: () => ({ name: form.name, description: form.description, from: form.from }),
  // a draft never undoes a fixed field.
  applyPayload: (p) => {
    const f = fresh()
    Object.assign(form, p, fc.fixed('name') ? { name: f.name } : {}, fc.fixed('description') ? { description: f.description } : {}, fc.fixed('start_from') ? { from: f.from } : {})
  },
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
    roles.value = await loadAllRoles()
  } catch {
    roles.value = []
  }
})

const options = computed(() => [
  { value: NONE, label: t('roles.new_dialog.startEmpty') },
  ...roles.value.filter((r) => !r.locked).map((r) => ({ value: r.uuid, label: t('roles.new_dialog.optionLabel', { name: r.name, n: r.perms_count }), icon: roleIcon(r) })),
])
const taken = computed(() => roles.value.some((r) => r.name.toLowerCase() === form.name.trim().toLowerCase()))
const nameError = computed(() => (taken.value ? t('roles.new_dialog.nameTaken') : serverName.value))
const valid = computed(() => form.name.trim().length >= 2 && !taken.value)

async function create() {
  if (!valid.value || saving.value) return
  saving.value = true
  serverName.value = ''
  failed.value = false
  try {
    const from = roles.value.find((r) => r.uuid === form.from) ?? null
    const role = await createRole({ name: form.name.trim(), description: form.description.trim() || undefined, ...(from ? { start_from: from.uuid } : {}), ...fc.body() })
    await draft.discardOnSuccess()
    toast(t('roles.new_dialog.toast'), from ? t('roles.new_dialog.toastCopied', { n: from.perms_count, name: from.name }) : t('roles.new_dialog.toastEmpty'), 'ShieldPlus')
    const after = fc.after('open')
    if (after === 'stay') {
      Object.assign(form, fresh())
      roles.value = [...roles.value, role]
      return
    }
    emit('update:open', false)
    if (props.onCreated) props.onCreated(role, from)
    else if (after === 'open') void router.replace({ path: orgPath(String(route.params.org), `/roles/${role.uuid}`), query: { tab: 'perms' } })
    else if (props.page) router.back()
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
  <FormHost :open="open" :page="page" :context="context" :draft="draft" :title="fc.title(t('roles.new_dialog.title'))" :description="t('roles.new_dialog.description')" @update:open="emit('update:open', $event)">
    <DraftBanner :draft="draft" />
    <div class="grid gap-3">
      <Field id="nr-name" :label="t('roles.new_dialog.name')" required :error="nameError">
        <Input v-model="form.name" :placeholder="t('roles.new_dialog.namePlaceholder')" />
      </Field>
      <div class="grid gap-1.5">
        <label for="nr-desc" class="text-sm font-medium">{{ t('roles.new_dialog.description_label') }}</label>
        <Textarea id="nr-desc" v-model="form.description" :rows="2" :placeholder="t('roles.new_dialog.descriptionPlaceholder')" />
      </div>
      <div class="grid gap-1.5">
        <span class="text-sm font-medium">{{ t('roles.new_dialog.startFrom') }}</span>
        <Select v-model="form.from" :options="options" trigger-class="" :aria-label="t('roles.new_dialog.startFrom')" />
        <p class="text-xs text-muted-foreground">{{ t('roles.new_dialog.startHelp') }}</p>
      </div>
      <p v-if="failed" class="text-xs text-destructive" role="alert">{{ t('roles.new_dialog.failed') }}</p>
    </div>
    <template #status><DraftStatus :draft="draft" /></template>
    <template #footer>
      <Button :disabled="!valid || saving" @click="create"><Icon :name="saving ? 'LoaderCircle' : 'ShieldPlus'" :size="14" :class="saving && 'animate-spin'" />{{ t('roles.new_dialog.create') }}</Button>
    </template>
  </FormHost>
</template>
