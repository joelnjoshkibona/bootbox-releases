<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { data } from '@/app/data'
import { useMe } from '@/app/lib/session'
import { useRecord } from '@/app/lib/useRecord'
import RecordPage from '@/components/app/record/RecordPage.vue'
import { useRecordActions } from '@/components/app/record/useRecordActions'
import QuotesSheet from './QuotesSheet.vue'
import type { QuotesRow } from './types'
import { STATUSES } from './types'
import { intl } from '@/app/i18n'
import { TONES, useWorkflow } from '@/app/lib/workflowStatuses'
import LinesCard from '@/components/app/documents/LinesCard.vue'
import { documentTop } from '@/components/app/documents/lines'
import Card from '@/components/ui/Card.vue'
import Row from '@/components/ui/Row.vue'

/** One quote: its facts, its declared actions and Edit (the form sheet); it works in every data mode. */
const { t } = useI18n()
const { can } = useMe()
const route = useRoute()
const router = useRouter()
const uuid = computed(() => String(route.params.uuid))
const R = useRecord<QuotesRow>((signal) => data.view<QuotesRow>('Quotes', uuid.value, signal), uuid)
const rec = computed(() => R.record.value)
onMounted(() => void R.load())
const { locale } = useI18n()
const statuses = useWorkflow('quote', STATUSES)
const day = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString(intl(locale.value), { day: 'numeric', month: 'short', year: 'numeric' }) : '')
const status = computed(() => statuses.byId(rec.value?.quote_status_id))
const workflow = { statuses, statusColumn: 'quote_status_id' }
// A record in a locked status (approved, paid) is not edited
const locked = computed(() => !!status.value && statuses.locked(status.value))
// its total, large, at the top
const top = computed(() => documentTop(t, rec.value))
const actions = useRecordActions<QuotesRow>({ module: 'Quotes', record: () => rec.value, label: () => String(rec.value?.customer ?? ''), ...workflow, onDone: () => void R.load() })
const sheet = ref(false)
const listPath = computed(() => `/${String(route.params.org)}/quotes`)
/** After Edit: the page reads it again; a deleted quote goes back to the list. */
async function changed() {
  await R.load()
  if (R.notFound.value) void router.replace(listPath.value)
}
</script>

<template>
  <RecordPage :title="rec ? String(rec.customer) : ''" :parent="listPath" :loading="R.loading.value" :not-found="R.notFound.value" :failed="R.failed.value" :header="actions.header.value" :more="actions.more.value" :can-edit="can('Quotes.edit') && !locked" :locked="locked" :top="top" module="Quotes" :record="rec" @retry="R.load()" @edit="sheet = true" @run="actions.run">
    <template #status>
      <span v-if="status" :class="['inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium', TONES[status.tone].cls]" data-testid="record-status"><span :class="['h-1.5 w-1.5 rounded-full', TONES[status.tone].dot]"></span>{{ statuses.label(status, locale) }}</span>
    </template>
    <template #facts>
      <Card v-if="rec?.valid_until" :title="t('phone.sections.dates')" icon="CalendarDays"><Row :k="t('quotes.validUntil')" :v="day(rec.valid_until)" /></Card>
      <Card v-if="rec?.notes" :title="t('quotes.notes')" icon="AlignLeft"><p class="whitespace-pre-line py-2 text-sm">{{ rec.notes }}</p></Card>
    </template>
    <template #lines>
      <LinesCard :lines="rec?.lines ?? []" :totals="rec" />
    </template>
  </RecordPage>
  <QuotesSheet :open="sheet" :row="rec" @close="sheet = false" @changed="changed" />
</template>
