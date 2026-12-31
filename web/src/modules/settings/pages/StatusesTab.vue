<script setup lang="ts">
import { StatusPill } from '@/components/app/status-pill'
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { ApiError, api } from '@/app/lib/api'
import { languages } from '@/app/i18n'
import { forgetWorkflow, inLanguage, type Tone, type WorkflowStatus } from '@/app/lib/workflowStatuses'
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { NotSavedYet } from '@/app/lib/held'

/*
 * Settings › Statuses: each workflow a module declares, its statuses renamed, translated, recolored and reordered.
 * Codes are fixed (the system runs on them) and shown read-only; Reset to defaults brings back the module's words,
 * colors and order. A save updates every pill, filter and tab at once (forgetWorkflow).
 */
defineProps<{ readOnly?: boolean }>()
const { t, locale } = useI18n()

interface Workflow { key: string; name: string; names: Record<string, string> }
const workflows = ref<Workflow[] | null>(null)
const failed = ref(false)
const picked = ref('')
const rows = ref<WorkflowStatus[]>([])
const busy = ref(false)

const TONE_NAMES: Tone[] = ['muted', 'info', 'wait', 'warn', 'live', 'ok', 'bad', 'off']
const tones = computed(() => TONE_NAMES.map((value) => ({ value, label: t(`settingsPage.statuses.tones.${value}`) })))
const options = computed(() => (workflows.value ?? []).map((w) => ({ value: w.key, label: inLanguage(w.name, w.names, locale.value) })))
/** The product's languages other than English: one input each, beside the English label. */
const others = languages.filter((l) => l.code !== 'en')

async function loadWorkflows() {
  failed.value = false
  try {
    workflows.value = (await api<{ data?: Workflow[] }>('/workflow-statuses/workflows')).data ?? []
    if (!picked.value && workflows.value.length) picked.value = workflows.value[0].key
  } catch {
    failed.value = true
  }
}
async function loadRows() {
  if (!picked.value) return
  try {
    rows.value = (await api<{ data?: WorkflowStatus[] }>('/workflow-statuses', { query: { workflow: picked.value } })).data ?? []
  } catch {
    failed.value = true
  }
}
onMounted(loadWorkflows)
watch(picked, loadRows)

const reason = (e: unknown) => (e instanceof ApiError ? (Object.values(e.errors ?? {})[0]?.[0] ?? e.message) : t('settingsPage.saveFailed'))
function adopt(next: WorkflowStatus[]) {
  rows.value = next
  forgetWorkflow(picked.value, next)
}

async function patch(row: WorkflowStatus, body: Partial<Pick<WorkflowStatus, 'label' | 'labels' | 'tone' | 'sort_order'>>): Promise<WorkflowStatus[]> {
  return (await api<{ data: WorkflowStatus[] }>(`/workflow-statuses/${picked.value}/${row.id}`, { method: 'PATCH', body })).data
}

async function save(row: WorkflowStatus, body: Partial<Pick<WorkflowStatus, 'label' | 'labels' | 'tone'>>, what: string) {
  try {
    adopt(await patch(row, body))
    toast(t('settingsPage.saved'), t('settingsPage.statuses.savedBody', { what }), 'Check')
  } catch (e) {
    if (!(e instanceof NotSavedYet)) toast(t('settingsPage.statuses.notSaved'), reason(e), 'CircleAlert')
    await loadRows()
  }
}
function saveLabel(row: WorkflowStatus, value: string) {
  const label = value.trim()
  if (label === row.label) return
  if (!label) return void loadRows() // a status always has a label: the old one comes back
  void save(row, { label }, t('settingsPage.statuses.label'))
}
function saveIn(row: WorkflowStatus, code: string, name: string, value: string) {
  if (value.trim() === (row.labels?.[code] ?? '')) return
  void save(row, { labels: { [code]: value.trim() } }, t('settingsPage.statuses.inLanguage', { language: name }))
}

/** Moves a status one place up or down: every status is numbered again in its new order, so equal numbers can't tie. */
async function move(i: number, by: -1 | 1) {
  const order = [...rows.value]
  const j = i + by
  if (j < 0 || j >= order.length) return
  ;[order[i], order[j]] = [order[j], order[i]]
  busy.value = true
  try {
    let next = rows.value
    for (const [n, row] of order.entries()) if (row.sort_order !== n + 1) next = await patch(row, { sort_order: n + 1 })
    adopt(next)
    toast(t('settingsPage.saved'), t('settingsPage.statuses.savedBody', { what: t('settingsPage.statuses.order') }), 'Check')
  } catch (e) {
    if (!(e instanceof NotSavedYet)) toast(t('settingsPage.statuses.notSaved'), reason(e), 'CircleAlert')
    await loadRows()
  } finally {
    busy.value = false
  }
}

async function reset() {
  busy.value = true
  try {
    adopt((await api<{ data: WorkflowStatus[] }>(`/workflow-statuses/${picked.value}/reset`, { method: 'POST' })).data)
    toast(t('settingsPage.statuses.resetDone'), t('settingsPage.statuses.resetBody'), 'RotateCcw')
  } catch (e) {
    if (!(e instanceof NotSavedYet)) toast(t('settingsPage.statuses.notSaved'), reason(e), 'CircleAlert')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <Card class="kpi">
    <div class="grid gap-3 p-4 sm:p-5">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
          <h3 class="font-semibold">{{ t('settingsPage.statuses.title') }}</h3>
          <p class="text-sm text-muted-foreground">{{ t('settingsPage.statuses.body') }}</p>
        </div>
        <Button v-if="!readOnly && rows.length" variant="outline" size="sm" :disabled="busy" data-statuses-reset @click="reset"><Icon name="RotateCcw" :size="14" />{{ t('settingsPage.statuses.reset') }}</Button>
      </div>

      <div v-if="failed" class="flex items-center gap-3 rounded-lg border border-destructive/40 bg-destructive/5 p-3 text-sm"><Icon name="CircleAlert" :size="16" class="text-destructive" /><span class="flex-1">{{ t('settingsPage.loadFailed') }}</span><Button size="sm" variant="outline" @click="loadWorkflows().then(loadRows)">{{ t('settingsPage.retry') }}</Button></div>
      <p v-else-if="workflows && !workflows.length" class="rounded-lg border border-dashed p-4 text-sm text-muted-foreground" data-statuses-none>{{ t('settingsPage.statuses.none') }}</p>
      <template v-else-if="workflows">
        <div class="grid min-w-0 gap-1.5 sm:max-w-xs">
          <span class="text-sm font-medium">{{ t('settingsPage.statuses.workflow') }}</span>
          <Select v-model="picked" :aria-label="t('settingsPage.statuses.workflow')" :options="options" />
        </div>
        <div class="grid gap-2">
          <div v-for="(r, i) in rows" :key="picked + r.code" class="grid grid-cols-[auto_minmax(0,1fr)] items-center gap-x-3 gap-y-2 rounded-lg border p-2.5 sm:grid-cols-[auto_minmax(0,13rem)_minmax(0,1fr)_minmax(0,1fr)_8rem]" data-status-row>
            <div class="flex flex-col">
              <button type="button" class="rounded p-0.5 text-muted-foreground hover:bg-muted disabled:opacity-30" :disabled="readOnly || busy || i === 0" :aria-label="t('settingsPage.statuses.moveUp', { name: r.label })" @click="move(i, -1)"><Icon name="ChevronUp" :size="14" /></button>
              <button type="button" class="rounded p-0.5 text-muted-foreground hover:bg-muted disabled:opacity-30" :disabled="readOnly || busy || i === rows.length - 1" :aria-label="t('settingsPage.statuses.moveDown', { name: r.label })" @click="move(i, 1)"><Icon name="ChevronDown" :size="14" /></button>
            </div>
            <div class="flex min-w-0 flex-wrap items-center gap-2">
              <code class="truncate rounded bg-muted px-1.5 py-0.5 font-mono text-[11px] text-muted-foreground" :title="t('settingsPage.statuses.code')">{{ r.code }}</code>
              <StatusPill :workflow="picked" :code="r.code" />
            </div>
            <div class="col-span-2 flex min-w-0 flex-col gap-2 sm:flex-row">
              <Input :model-value="r.label" :disabled="readOnly" :aria-label="t('settingsPage.statuses.labelFor', { code: r.code })" class="min-w-0 sm:flex-1" @change="(e: Event) => saveLabel(r, (e.target as HTMLInputElement).value)" />
              <Input v-for="l in others" :key="l.code" :model-value="r.labels?.[l.code] ?? ''" :disabled="readOnly" :aria-label="t('settingsPage.statuses.inLanguageFor', { language: l.name, code: r.code })" :placeholder="l.name" class="min-w-0 sm:flex-1" @change="(e: Event) => saveIn(r, l.code, l.name, (e.target as HTMLInputElement).value)" />
            </div>
            <div class="col-span-2 sm:col-span-1"><Select :model-value="r.tone" :disabled="readOnly" :options="tones" :aria-label="t('settingsPage.statuses.colorFor', { code: r.code })" @update:model-value="(v) => save(r, { tone: v as Tone }, t('settingsPage.statuses.color'))" /></div>
          </div>
        </div>
        <p class="text-xs text-muted-foreground">{{ t('settingsPage.statuses.foot') }}</p>
      </template>
      <div v-else class="h-24 animate-pulse rounded-lg bg-muted" role="status"></div>
    </div>
  </Card>
</template>
