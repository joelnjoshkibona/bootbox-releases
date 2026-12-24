<script setup lang="ts">
import { CopyField } from '@/components/app/copy-field'
import { DatePicker } from '@/components/app/date-picker'
import { DraftBanner, DraftStatus } from '@/components/app/drafts'
import { FormHost, useFormContext } from '@/components/app/forms'
import { Field } from '@/components/ui/field'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import type { FormContext } from '@/app/forms'
import { Input } from '@/components/ui/input'
import { useFormDraft } from '@/app/composables/useDraft'
import { ApiError } from '@/app/lib/api'
import { computed, nextTick, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { apiKeysClient, type ApiKey } from '@/modules/api-keys/pages/client'

/*
 * New API key. A name, what it can do (the permissions the user holds on the routes open to keys, grouped by
 * module), requests a minute and an optional expiry. Once made, the key is shown here once, with Copy; it is never shown
 * again. The form keeps a draft while it is filled; the key itself is never in one.
 */
const props = withDefaults(defineProps<{ open?: boolean; page?: boolean; context?: FormContext; scopes: string[]; onMade?: (key: ApiKey) => void }>(), {
  open: false,
  page: false,
  context: undefined,
  onMade: undefined,
})
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()
const fc = useFormContext(() => props.context)

const form = reactive({ name: String(fc.start('name', '')), scopes: [] as string[], rate_limit: Number(fc.start('rate_limit', 60)), expires_at: String(fc.start('expires_at', '')) })
const errors = ref<Record<string, string>>({})
const saving = ref(false)
const made = ref<ApiKey | null>(null)
const draft = useFormDraft({
  module: 'ApiKeys',
  moduleGroup: 'Kernel',
  title: () => `${t('apiKeys.form.title')}${form.name ? `: ${form.name}` : ''}`,
  getPayload: () => ({ ...form, scopes: [...form.scopes] }),
  applyPayload: (p) => Object.assign(form, p),
})
watch(
  () => props.open || props.page,
  (v) => {
    if (v) void nextTick(() => draft.arm())
  },
  { immediate: true },
)

/** Users.list, Users.view → Users: [list, view]. */
const groups = computed(() => {
  const out: Record<string, string[]> = {}
  for (const s of props.scopes) (out[s.split('.')[0]] ??= []).push(s)
  return Object.entries(out)
})
function toggle(scope: string, on: boolean) {
  form.scopes = on ? [...new Set([...form.scopes, scope])] : form.scopes.filter((s) => s !== scope)
}
const ready = computed(() => form.name.trim() !== '' && form.rate_limit > 0)

async function make() {
  if (!ready.value || saving.value) return
  saving.value = true
  errors.value = {}
  try {
    made.value = await apiKeysClient.make({ ...form, name: form.name.trim(), ...fc.body() })
    await draft.discardOnSuccess()
    props.onMade?.(made.value)
  } catch (e) {
    errors.value = e instanceof ApiError && Object.keys(e.errors).length ? Object.fromEntries(Object.entries(e.errors).map(([k, v]) => [k.startsWith('scopes') ? 'scopes' : k, v[0] ?? ''])) : { form: t('apiKeys.form.failed') }
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <FormHost :open="open" :page="page" :context="context" :draft="draft" :title="fc.title(t('apiKeys.form.title'))" size="lg" :close-label="made ? t('apiKeys.form.done') : undefined" @update:open="emit('update:open', $event)">
    <div v-if="made" class="grid gap-3" data-testid="api-key-made">
      <p class="rounded-md border border-warning/50 bg-warning/10 p-3 text-sm font-medium">{{ t('apiKeys.form.shownOnce') }}</p>
      <CopyField :value="made.secret ?? ''" :label="t('apiKeys.form.key')" />
    </div>
    <div v-else class="grid gap-4">
      <DraftBanner :draft="draft" />
      <Field id="api-key-name" :label="t('apiKeys.form.name')" :help="t('apiKeys.form.nameHint')" :error="errors.name">
        <Input v-model="form.name" />
      </Field>
      <fieldset class="grid gap-2">
        <legend class="text-sm font-medium">{{ t('apiKeys.form.scopes') }}</legend>
        <p class="text-xs text-muted-foreground">{{ scopes.length ? t('apiKeys.form.scopesHint') : t('apiKeys.noScopes') }}</p>
        <div v-for="[module, list] in groups" :key="module" class="grid gap-1.5 rounded-md border p-3">
          <p class="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{{ module }}</p>
          <label v-for="s in list" :key="s" class="flex items-center gap-2 text-sm">
            <Checkbox :model-value="form.scopes.includes(s)" @update:model-value="(v) => toggle(s, !!v)" />{{ s }}
          </label>
        </div>
        <p v-if="errors.scopes" class="text-xs text-destructive">{{ errors.scopes }}</p>
      </fieldset>
      <div class="grid gap-4 sm:grid-cols-2">
        <Field id="api-key-rate" :label="t('apiKeys.form.rate')" :error="errors.rate_limit">
          <Input v-model.number="form.rate_limit" type="number" min="1" max="600" />
        </Field>
        <Field :label="t('apiKeys.form.expires')" :help="t('apiKeys.form.expiresHint')" :error="errors.expires_at">
          <DatePicker v-model="form.expires_at" :label="t('apiKeys.form.expires')" />
        </Field>
      </div>
      <p v-if="errors.form" class="text-sm text-destructive">{{ errors.form }}</p>
    </div>
    <template v-if="!made" #status><DraftStatus :draft="draft" /></template>
    <template v-if="!made" #footer>
      <Button :disabled="!ready || saving" @click="make">{{ t('apiKeys.form.make') }}</Button>
    </template>
  </FormHost>
</template>
