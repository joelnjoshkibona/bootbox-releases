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
import { quotesApi, type QuotesRow } from '@/modules/quotes/api'
import { useWorkflow } from '@/app/lib/workflowStatuses'
import { DatePicker } from '@/components/app/date-picker'
import { DocLines, docLineErrors, fromDocLines, linesTotals, savedLineIds, toDocLines, useLineItems, type DocLine } from '@/components/app/doc-lines'
import { Skeleton } from '@/components/app/states'
import { Input } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'

/* New / edit quote: a form keeps a draft while typed, and a server error lands on its field. */
const props = defineProps<{ open?: boolean; row?: QuotesRow; parent?: ChildParent; onSaved?: (row: QuotesRow) => void; page?: boolean; context?: FormContext }>()
// the settings it was opened with (openForm): what was prefilled, and the fixed fields the server checks again on save
const fc = useFormContext(() => props.context)
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()
const { locale } = useI18n()
const statuses = useWorkflow('quote')
/* the organization's statuses in their order; a new quote starts in the first. */
const statusOptions = computed(() => statuses.rows.value.map((s) => ({ value: s.id, label: statuses.label(s, locale.value) })))
/* the lines are in the same form, draft and save. A quote opened from the list comes without them: they load here. */
const items = useLineItems({ path: 'products', price: 'price' })
items.seed(props.row?.lines)
const savedLines = ref(savedLineIds(props.row?.lines))
onMounted(async () => {
  if (!props.row || props.row.lines) return
  const full = await quotesApi.view(props.row.uuid)
  items.seed(full.lines)
  savedLines.value = savedLineIds(full.lines)
  form.lines = toDocLines(full.lines)
})
/* Past Draft its lines are shown, not changed (the server refuses them too). */
const linesLocked = computed(() => !!props.row && statuses.byId(props.row.quote_status_id)?.code !== 'draft')
const lineErrors = computed(() => docLineErrors(errors.value))

const form = reactive({
  customer: props.row?.customer ?? '',
  quote_status_id: props.row?.quote_status_id as number | undefined,
  valid_until: props.row?.valid_until ?? '',
  notes: props.row?.notes ?? '',
  lines: (props.row && !props.row.lines ? null : toDocLines(props.row?.lines)) as DocLine[] | null,
})
// a new one starts from what its link prefilled
if (!props.row) Object.assign(form, fc.context.value.prefill)
const errors = ref<Record<string, string[]>>({})
/* The dialog's width (a priced document's lines want the widest). */
const size = '3xl'
const saving = ref(false)
// It is not saved while one of its files is still uploading (it would be saved without it)
const uploads = provideUploads()

const draft = useFormDraft({
  module: 'Quotes',
  moduleGroup: 'Custom',
  uuid: props.row?.uuid,
  title: () => `${t(props.row ? 'quotes.form.editTitle' : 'quotes.form.newTitle')}: ${form.customer || '…'}`,
  getPayload: () => ({ ...form }),
  applyPayload: (p) => Object.assign(form, p),
})
onMounted(() => void draft.arm())

/** The form can be saved: its own fields are filled in. */
function fieldsValid(): boolean {
  return form.customer.trim().length > 0 && form.lines !== null && form.lines.length > 0
}
const valid = computed(() => fieldsValid())

/** What the API takes from the form's own fields. */
function payload() {
  return {
    customer: form.customer.trim(),
    ...(form.quote_status_id !== undefined ? { quote_status_id: Number(form.quote_status_id) } : {}),
    valid_until: form.valid_until || null,
    notes: form.notes.trim() || null,
    ...(form.lines !== null && !linesLocked.value ? { lines: fromDocLines(form.lines, savedLines.value), total: linesTotals(form.lines).total } : {}),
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
    const saved = props.row ? await quotesApi.edit(props.row.uuid, body, props.parent) : await quotesApi.create(body, props.parent)
    await draft.discardOnSuccess()
    emit('update:open', false)
    props.onSaved?.(saved)
  } catch (e) {
    // field errors land on their fields; any other refusal (a 409, a reason) shows under the first one
    errors.value = e instanceof ApiError && Object.values(e.errors).some(Array.isArray) ? e.errors : { customer: [e instanceof ApiError && e.message ? e.message : t('quotes.form.failed')] }
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <FormHost :open="open" :page="page" :context="context" :draft="draft" :title="row ? t('quotes.form.editTitle') : fc.title(t('quotes.form.newTitle'))" :size="size" @update:open="emit('update:open', $event)">
    <DraftBanner :draft="draft" />
    <!-- two columns from sm; long fields span both (sm:col-span-2); one column on a phone -->
    <div class="grid grid-cols-[minmax(0,1fr)] gap-4 sm:grid-cols-2" data-testid="form-fields">
      <Field id="quotes-customer" :label="t('quotes.form.customer')" required :error="errors.customer">
        <Input v-model="form.customer" />
      </Field>
      <Field v-if="row" :label="t('quotes.form.status')" :error="errors.quote_status_id">
        <Select v-model="form.quote_status_id" :aria-label="t('quotes.form.status')" :options="statusOptions" :placeholder="t('quotes.form.statusFirst')" />
      </Field>
      <Field :label="t('quotes.form.validUntil')" :error="errors.valid_until">
        <DatePicker v-model="form.valid_until" :label="t('quotes.form.validUntil')" />
      </Field>
      <div class="grid min-w-0 gap-1.5 sm:col-span-2">
        <span class="text-sm font-medium">{{ t('quotes.form.lines') }}</span>
        <DocLines v-if="form.lines !== null" v-model="form.lines" kind="sale" item-module="products" :item-of="items.itemOf" :price-of="items.priceOf" :readonly="linesLocked" :errors="lineErrors" :error="errors.lines?.[0]" />
        <Skeleton v-else class="h-24 w-full" />
        <p v-if="linesLocked" class="text-xs text-muted-foreground">{{ t('quotes.form.linesLocked') }}</p>
      </div>
      <Field id="quotes-notes" class="sm:col-span-2" :label="t('quotes.form.notes')" :error="errors.notes">
        <Textarea v-model="form.notes" :rows="3" />
      </Field>
    </div>
    <template #status><DraftStatus :draft="draft" /></template>
    <template #footer>
      <Button :disabled="!valid || saving || uploads.busy > 0" @click="save">{{ t('quotes.form.save') }}</Button>
    </template>
  </FormHost>
</template>
