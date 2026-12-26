<script setup lang="ts">
import { ApiSelect } from '@/components/app/api-select'
import { DraftBanner, DraftStatus } from '@/components/app/drafts'
import { DatePicker } from '@/components/app/date-picker'
import { FormHost, useFormContext } from '@/components/app/forms'
import { Field } from '@/components/ui/field'
import { Button } from '@/components/ui/button'
import type { FormContext } from '@/app/forms'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { useFormDraft } from '@/app/composables/useDraft'
import { ApiError } from '@/app/lib/api'
import { useAuthStore } from '@/app/stores/auth'
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { approvalsApi, type Delegation, type Workflow } from '@/modules/approvals/pages/approvals'

/*
 * New delegation (prototype DelegationsPage dialog): whose approvals (Owner and Admin may pick anyone; others
 * delegate their own), who they go to, for which request types (all, or some), from and until, and why. The delegate
 * approves with their own name, marked as acting for them.
 */
const props = withDefaults(defineProps<{ open?: boolean; page?: boolean; context?: FormContext; admin?: boolean }>(), { open: false, page: false, context: undefined, admin: false })
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [d: Delegation] }>()
const { t } = useI18n()
const auth = useAuthStore()
const fc = useFormContext(() => props.context)

const today = new Date().toISOString().slice(0, 10)
const N = reactive({
  from: String(fc.start('from_uuid', auth.user?.uuid ?? '')),
  to: String(fc.start('to_uuid', '')),
  types: [] as string[],
  starts: String(fc.start('starts', today)),
  ends: String(fc.start('ends', '')),
  reason: String(fc.start('reason', '')),
  tried: false,
})
const types = ref<Workflow[]>([])
/* a half-made delegation is kept as a draft. */
const draft = useFormDraft({
  module: 'ApprovalDelegations',
  title: () => `${t('delegations.form.title')}: ${N.reason || '…'}`,
  getPayload: () => ({ from: N.from, to: N.to, types: N.types, starts: N.starts, ends: N.ends, reason: N.reason }),
  applyPayload: (p) => Object.assign(N, p),
})
watch(
  () => props.open || props.page,
  (v) => {
    if (v) void nextTick(() => draft.arm())
  },
  { immediate: true },
)
onMounted(async () => {
  types.value = (await approvalsApi.workflows().catch(() => [])).filter((w) => w.active)
})
const errs = computed(() => ({
  to: !N.to ? t('delegations.form.errTo') : N.to === N.from ? t('delegations.form.errSame') : '',
  ends: !N.ends ? t('delegations.form.errEnds') : N.ends < N.starts ? t('delegations.form.errOrder') : '',
}))
const saving = ref(false)
const serverError = ref('')
const toggle = (uuid: string) => (N.types = N.types.includes(uuid) ? N.types.filter((x) => x !== uuid) : [...N.types, uuid])
async function save() {
  N.tried = true
  if (errs.value.to || errs.value.ends) return
  saving.value = true
  serverError.value = ''
  try {
    const d = await approvalsApi.createDelegation({ ...(props.admin ? { from_uuid: N.from } : {}), to_uuid: N.to, type_uuids: N.types, starts: N.starts, ends: N.ends, reason: N.reason.trim(), ...fc.body() })
    await draft.discardOnSuccess()
    emit('saved', d)
    emit('update:open', false)
  } catch (e) {
    serverError.value = e instanceof ApiError ? e.message : t('delegations.failed')
  } finally {
    saving.value = false
  }
}
const chip = (on: boolean) => ['h-8 rounded-full border px-3 text-xs font-medium', on ? 'border-primary bg-primary/10' : 'text-muted-foreground hover:bg-accent']
</script>

<template>
  <FormHost :open="open" :page="page" :context="context" :draft="draft" :title="fc.title(t('delegations.form.title'))" :description="t('delegations.form.description')" @update:open="emit('update:open', $event)">
    <DraftBanner :draft="draft" />
    <form id="delegation-form" class="grid grid-cols-[minmax(0,1fr)] gap-3" @submit.prevent="save">
      <ApiSelect v-if="admin" v-model="N.from" module="users" value-key="uuid" :label="t('delegations.form.of')" required />
      <ApiSelect v-model="N.to" module="users" value-key="uuid" :label="t('delegations.form.to')" required :exclude="N.from ? [N.from] : []" :error="N.tried ? errs.to : ''" />
      <div class="grid gap-1.5">
        <span class="text-sm font-medium">{{ t('delegations.form.for') }}</span>
        <div class="flex flex-wrap gap-1.5">
          <button type="button" :aria-pressed="!N.types.length" :class="chip(!N.types.length)" @click="N.types = []">{{ t('delegations.allTypes') }}</button>
          <button v-for="w in types" :key="w.uuid" type="button" :aria-pressed="N.types.includes(w.uuid!)" :class="chip(N.types.includes(w.uuid!))" @click="toggle(w.uuid!)">{{ w.name }}</button>
        </div>
      </div>
      <div class="grid grid-cols-2 gap-2">
        <Field :label="t('delegations.form.from')"><DatePicker v-model="N.starts" /></Field>
        <Field :label="t('delegations.form.until')" required :error="N.tried ? errs.ends : ''"><DatePicker v-model="N.ends" align="end" /></Field>
      </div>
      <div class="grid gap-1.5"><label for="dg-r" class="text-sm font-medium">{{ t('delegations.form.reason') }}</label><Input id="dg-r" v-model="N.reason" :placeholder="t('delegations.form.reasonPlaceholder')" /></div>
      <p v-if="serverError" class="text-sm text-destructive" role="alert">{{ serverError }}</p>
    </form>
    <template #status><DraftStatus :draft="draft" /></template>
    <template #footer>
      <Button type="submit" form="delegation-form" :disabled="saving"><Icon :name="saving ? 'LoaderCircle' : 'Check'" :size="14" :class="saving && 'animate-spin'" />{{ t('delegations.form.save') }}</Button>
    </template>
  </FormHost>
</template>
