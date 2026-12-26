<script setup lang="ts">
import { locationsClient } from '@/modules/locations/pages/lib'
import { ApiSelect } from '@/components/app/api-select'
import { DraftBanner, DraftStatus, useFormDraft } from '@/components/app/drafts'
import { toast } from '@/components/app/toast'
import { Field } from '@/components/ui/field'
import { Button } from '@/components/ui/button'
import { FormHost, useFormContext } from '@/components/app/forms'
import { LockedField } from '@/components/app/locked-field'
import type { FormContext } from '@/app/forms'
import { orgPath } from '@/app/lib/menus'
import { useRoute, useRouter } from 'vue-router'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { ApiError } from '@/app/lib/api'
import { NotSavedYet } from '@/app/lib/held'
import { computed, nextTick, onMounted, reactive, ref, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { backend } from '@/app/backend'
import { collectExtraFields, modules } from '@/app/modules'
import { filled, hiddenFields } from '@/app/extensions'
import { useAuthStore } from '@/app/stores/auth'
import { locationTypeOptions, STATUS_ACTIVE, type TypeOption } from '@/modules/locations/pages/lib'

/*
 * New location (prototype NewLocationDialog): name, code, type and a parent that is always chosen (a root
 * is an organization and is made elsewhere). Drafts keep half-filled forms (several; picker in the banner).
 * The module's create form (openForm('locations.create', …)): "Add child" opens it with the parent locked
 * (`lock: { parent_id: <uuid> }`, titled "New location under X"); a link may also prefill, hide or disable a field.
 * Fields other modules declare for a location (extendModule('Locations', { form })) follow the parent.
 * After saving it opens the new location (`after: 'open'`, the default), starts another (`stay`) or goes back.
 */
const props = withDefaults(defineProps<{ open?: boolean; page?: boolean; context?: FormContext; onCreated?: (uuid: string) => void }>(), {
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
// its own ids: a New location opened from this one's Parent picker stacks on top, and its button must submit its own form
const formId = `nl-${useId()}`
const parentLocked = computed(() => fc.locked('parent_id'))

const auth = useAuthStore()
const hidden = hiddenFields('Locations', modules)
const declared = computed(() => (backend().capabilities.locationExtras ? collectExtraFields('Locations').filter((x) => (!x.feature || auth.feature(x.feature)) && !hidden.has(x.key)) : []))
const fresh = () => ({ name: String(fc.start('name', '')), code: String(fc.start('code', '')), type: fc.start('location_type_id', '') as string | number, parent: fc.start('parent_id', null) as string | number | null, extra: Object.fromEntries(declared.value.map((x) => [x.key, fc.start(x.key, null)])) as Record<string, unknown> })
const N = reactive<{ name: string; code: string; type: string | number; parent: string | number | null; extra: Record<string, unknown> }>(fresh())
const tried = ref(false)
const saving = ref(false)
const errors = reactive<Record<string, string>>({})
const types = ref<TypeOption[]>([])

// the type starts as Branch, once the types are here; a save pressed before that waits for them
let typesReady: Promise<void> = Promise.resolve()
async function loadTypes() {
  types.value = await locationTypeOptions()
  startType()
}
function startType() {
  const branch = types.value.find((x) => x.code === 'BRANCH') ?? types.value[0]
  if (!N.type && branch) N.type = branch.value
}
onMounted(() => {
  typesReady = loadTypes()
})

const draft = useFormDraft({
  module: 'Locations',
  title: () => t('locations.new.draftTitle', { name: N.name.trim() || t('locations.new.untitled') }),
  getPayload: () => ({ name: N.name, code: N.code, type: N.type, parent: N.parent, extra: { ...N.extra } }),
  // a draft never undoes a fixed field: the parent the form was opened for stays.
  applyPayload: (p) => {
    const f = fresh()
    Object.assign(N, p, fc.fixed('parent_id') ? { parent: f.parent } : {}, fc.fixed('location_type_id') ? { type: f.type } : {}, fc.fixed('code') ? { code: f.code } : {})
  },
})
watch(
  () => props.open || props.page,
  (v) => {
    if (v) void nextTick(() => draft.arm())
  },
  { immediate: true },
)

const ok = computed(() => N.name.trim().length > 1 && !!N.code.trim() && !!N.parent && !!N.type)

async function save() {
  tried.value = true
  Object.keys(errors).forEach((k) => delete errors[k])
  if (saving.value) return
  saving.value = true
  try {
    if (!N.type) await typesReady
    if (!ok.value) return
    const res = await locationsClient().create({ name: N.name.trim(), code: N.code.trim().toUpperCase(), location_type_id: N.type, parent_id: N.parent, status_id: Number(STATUS_ACTIVE), ...filled(N.extra), ...fc.body() })
    await draft.discardOnSuccess()
    toast(t('locations.new.created'), t('locations.new.createdHelp', { parent: parentLocked.value?.label || t('locations.new.parentFallback') }), 'MapPin')
    const after = fc.after('open')
    if (after === 'stay') {
      Object.assign(N, fresh())
      startType()
      tried.value = false
      return
    }
    emit('update:open', false)
    if (props.onCreated) props.onCreated(res.uuid)
    else if (after === 'open') void router.replace({ path: orgPath(String(route.params.org), `/locations/${res.uuid}`), query: { tab: 'details' } })
    else if (props.page) router.back()
  } catch (e) {
    if (e instanceof NotSavedYet) return
    if (e instanceof ApiError) {
      const map: Record<string, string> = { name: 'name', code: 'code', location_type_id: 'type', parent_id: 'parent' }
      for (const [k, v] of Object.entries(e.errors ?? {})) errors[map[k] ?? k] = Array.isArray(v) ? String(v[0]) : String(v)
      if (!Object.keys(errors).length) errors.form = e.message
    } else errors.form = t('locations.toast.failed')
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <FormHost :open="open" :page="page" :context="context" :draft="draft" :title="fc.title(t('locations.new.title'))" :description="t('locations.new.description')" @update:open="emit('update:open', $event)">
    <form :id="formId" class="grid grid-cols-[minmax(0,1fr)] gap-3" @submit.prevent="save">
      <DraftBanner :draft="draft" />
      <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_8rem]">
        <Field :id="`${formId}-n`" :label="t('locations.fields.name')" required :error="errors.name || (tried && N.name.trim().length < 2) ? errors.name || t('locations.new.nameError') : ''">
          <Input v-model="N.name" :placeholder="t('locations.new.namePlaceholder')" />
        </Field>
        <Field :id="`${formId}-c`" :label="t('locations.fields.code')" required :help="fc.disabled('code') || ''" :error="errors.code || (tried && !N.code.trim()) ? errors.code || t('locations.new.codeError') : ''">
          <Input v-model="N.code" placeholder="DOD-01" class="font-mono uppercase" :disabled="!!fc.disabled('code') || fc.fixed('code')" />
        </Field>
      </div>
      <LockedField v-if="fc.locked('location_type_id')" :label="t('locations.fields.type')" :value="fc.locked('location_type_id')!.label" />
      <Field v-else-if="!fc.hidden('location_type_id')" :label="t('locations.fields.type')" :help="fc.disabled('location_type_id') || ''" :error="errors.type">
        <Select v-model="N.type" :aria-label="t('locations.fields.type')" :options="types" :disabled="!!fc.disabled('location_type_id')" />
      </Field>
      <LockedField v-if="parentLocked" :label="t('locations.fields.parent')" :value="parentLocked.label" />
      <ApiSelect v-else-if="!fc.hidden('parent_id')" v-model="N.parent as string" module="locations" :label="t('locations.fields.parent')" required :placeholder="t('locations.new.parentPlaceholder')" :disabled="!!fc.disabled('parent_id')" :error="errors.parent || (tried && !N.parent ? t('locations.new.parentError') : '')" />
      <p v-if="errors.parent && parentLocked" class="text-xs text-destructive">{{ errors.parent }}</p>
      <component :is="x.component" v-for="x in declared" :key="x.key" v-model="N.extra[x.key]" :record="{}" :error="errors[x.key]" />
      <p v-if="errors.form" class="text-xs text-destructive">{{ errors.form }}</p>
    </form>
    <template #status><DraftStatus :draft="draft" /></template>
    <template #footer>
      <Button type="submit" :form="formId" :disabled="saving"><Icon :name="saving ? 'LoaderCircle' : 'Plus'" :size="14" :class="saving && 'animate-spin'" />{{ t('locations.new.submit') }}</Button>
    </template>
  </FormHost>
</template>
