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
import type { QuotesRow } from './types'
import { STATUSES } from './types'
import { INPUT, TEXTAREA } from '@/app/lib/systemInput'
import { useWorkflow } from '@/app/lib/workflowStatuses'
import LinesField from '@/components/app/documents/LinesField.vue'
import { type SavedLine } from '@/components/app/documents/lines'
import DateField from '@/components/ui/DateField.vue'
import Label from '@/components/ui/Label.vue'
import OptionPick from '@/components/ui/OptionPick.vue'

/** A new quote, or one to change or delete. The field errors are the store's (the API, or the phone's rules). */
/** `context`: opened with settings (openForm('quotes.create', …)): fields filled, locked, hidden or disabled. */
const props = defineProps<{ open: boolean; row: QuotesRow | null; parent?: ParentScope; context?: FormContext | null }>()
const emit = defineEmits<{ close: []; changed: []; saved: [record: unknown] }>()
const { t } = useI18n()
const { can } = useMe()
/** The buttons' words while a save or a delete waits for approval. */
const waits = useWaits('Quotes', () => !!props.row)
const { locale } = useI18n()
const statuses = useWorkflow('quote', STATUSES)
const statusOptions = computed(() => statuses.rows.value.map((s) => ({ value: s.id, label: statuses.label(s, locale.value) })))
const customer = ref('')
const quote_status_id = ref<number | null>(null)
const valid_until = ref<string | null>(null)
const notes = ref('')
const lines = ref<SavedLine[]>([])
const errors = ref<Record<string, string>>({})
const saving = ref(false)
const editing = computed(() => !!props.row)

watch(() => props.open, (o) => {
  if (!o) return
  customer.value = props.row?.customer ?? ''
  quote_status_id.value = props.row?.quote_status_id ?? null
  valid_until.value = props.row?.valid_until ?? null
  notes.value = props.row?.notes ?? ''
  lines.value = [...(props.row?.lines ?? [])]
  errors.value = {}
  if (!props.row) applyContext(props.context, { customer, valid_until, notes })
}, { immediate: true })

/** B5: what is typed here is kept on the phone, so it survives the app being killed; the banner offers it back. */
const draft = useDraft({
  key: () => 'quotes.' + (props.row?.uuid ?? 'new'),
  open: () => props.open,
  get: () => ({
    customer: customer.value,
    quote_status_id: quote_status_id.value,
    valid_until: valid_until.value,
    notes: notes.value,
    lines: lines.value,
  }),
  apply: (p) => {
    customer.value = p.customer
    quote_status_id.value = p.quote_status_id
    valid_until.value = p.valid_until
    notes.value = p.notes
    lines.value = p.lines
  },
})

/** The form can be saved. */
const valid = computed(() => {
  return customer.value.trim().length > 0 && lines.value.length > 0
})

async function save() {
  saving.value = true
  errors.value = {}
  try {
    const saved = await data.save(
      'Quotes',
      {
        customer: customer.value.trim(),
        ...(quote_status_id.value !== null ? { quote_status_id: quote_status_id.value } : {}),
        valid_until: valid_until.value,
        notes: notes.value.trim() || null,
        lines: lines.value,
      },
      props.row?.uuid,
      props.parent,
      props.row ? undefined : savedContext(props.context),
    )
    await draft.done()
    toast(t('quotes.saved'), '', 'Check')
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
  const yes = waits.remove || (await ask({ title: t('quotes.deleteTitle'), text: t('quotes.deleteText', { name: String(props.row.customer) }), action: t('quotes.delete'), tone: 'destructive', cancel: t('quotes.keep') }))
  if (!yes) return
  await data.remove('Quotes', props.row.uuid)
  toast(t('quotes.deleted'), '', 'Trash2')
  emit('changed')
  emit('close')
}
</script>

<template>
  <Sheet :open="open" :title="editing ? t('quotes.edit') : context?.title || t('quotes.new')" @close="emit('close')">
    <DraftBanner :draft="draft" />
    <div class="space-y-3 px-4 pb-4">
      <FormField name="customer" :label="t('quotes.customer')" :context="context">
        <input v-model="customer" type="text" :class="INPUT" :aria-label="t('quotes.customer')" data-testid="quotes-customer" />
        <ErrorLine :show="!!errors.customer">{{ errors.customer }}</ErrorLine>
      </FormField>
      <div v-if="row">
        <Label>{{ t('quotes.status') }}</Label>
        <OptionPick :model-value="quote_status_id" :options="statusOptions" :label="t('quotes.status')" :placeholder="t('quotes.statusFirst')" testid="quotes-quote_status_id" @update:model-value="(v) => (quote_status_id = v === null ? null : Number(v))" />
        <ErrorLine :show="!!errors.quote_status_id">{{ errors.quote_status_id }}</ErrorLine>
      </div>
      <FormField name="valid_until" :label="t('quotes.validUntil')" :context="context">
        <DateField v-model="valid_until" :label="t('quotes.validUntil')" nullable testid="quotes-valid_until" />
        <ErrorLine :show="!!errors.valid_until">{{ errors.valid_until }}</ErrorLine>
      </FormField>
      <FormField name="notes" :label="t('quotes.notes')" :context="context">
        <textarea v-model="notes" :class="TEXTAREA" :aria-label="t('quotes.notes')" data-testid="quotes-notes" />
        <ErrorLine :show="!!errors.notes">{{ errors.notes }}</ErrorLine>
      </FormField>
      <LinesField v-model="lines" item-module="Products" item-price="price" :label="t('quotes.lines')" :disabled="!!props.row && statuses.byId(props.row.quote_status_id)?.code !== 'draft'" />
    </div>
    <template #footer>
      <div :class="editing && can('Quotes.delete') ? 'grid grid-cols-2 gap-2' : ''">
        <Btn v-if="editing && can('Quotes.delete')" v="destructive-outline" @click="remove">{{ waits.remove ?? t('quotes.delete') }}</Btn>
        <Btn full :disabled="saving || !valid" @click="save">{{ waits.save ?? t('quotes.save') }}</Btn>
      </div>
    </template>
  </Sheet>
</template>
