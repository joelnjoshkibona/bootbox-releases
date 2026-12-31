<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { ApiError } from '@/app/lib/api'
import { ask } from '@/app/lib/confirm'
import { languages } from '@/app/i18n'
import { orgPath } from '@/app/lib/nav'
import { useMe } from '@/app/lib/session'
import { INPUT } from '@/app/lib/systemInput'
import { TONES, adoptWorkflow, inLanguage, type WorkflowStatus } from '@/app/lib/workflowStatuses'
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import Btn from '@/components/ui/Btn.vue'
import Empty from '@/components/ui/Empty.vue'
import ErrorLine from '@/components/ui/ErrorLine.vue'
import Header from '@/components/ui/Header.vue'
import { Icon } from '@/components/ui/icon'
import Label from '@/components/ui/Label.vue'
import ListState from '@/components/ui/ListState.vue'
import Sheet from '@/components/ui/Sheet.vue'
import { TONE_NAMES, statusForm, statusPatch, statusesApi, type StatusForm, type Workflow } from './organization'
import { NotSavedYet } from '@/app/lib/held'

/*
 * Settings › Statuses (prototype Statuses; website Settings › Statuses): each workflow's statuses, grouped by what they
 * describe, each as its colored pill and its code. A status opens a sheet to rename it, give its name in the product's
 * other languages and choose its color; the code is fixed, the system runs on it. Reset to defaults asks first. A save
 * reaches every pill, tab and choice in the app at once. Without Settings.edit the page only shows. The order is set
 * on the website.
 */
const { t, locale } = useI18n()
const { can } = useMe()
const canEdit = computed(() => can('Settings.edit'))
/** The product's languages other than English: one field each, beside the English name. */
const others = languages.filter((l) => l.code !== 'en')
const codes = others.map((l) => l.code)

const groups = ref<{ workflow: Workflow; rows: WorkflowStatus[] }[]>([])
const loading = ref(true)
const failed = ref(false)

async function load() {
  loading.value = true
  failed.value = false
  try {
    const workflows = await statusesApi.workflows()
    groups.value = await Promise.all(workflows.map(async (workflow) => ({ workflow, rows: await statusesApi.rows(workflow.key) })))
  } catch {
    failed.value = true
  } finally {
    loading.value = false
  }
}
onMounted(load)

function adopt(workflow: string, rows: WorkflowStatus[]) {
  const g = groups.value.find((x) => x.workflow.key === workflow)
  if (g) g.rows = rows
  adoptWorkflow(workflow, rows)
}

/* the status sheet */
const open = ref<{ workflow: string; row: WorkflowStatus } | null>(null)
const E = reactive<StatusForm>({ label: '', labels: {}, tone: 'muted' })
const tried = ref(false)
const busy = ref(false)
const failure = ref('')
function edit(workflow: string, row: WorkflowStatus) {
  if (!canEdit.value) return
  Object.assign(E, statusForm(row, codes))
  tried.value = false
  failure.value = ''
  open.value = { workflow, row }
}
async function save() {
  tried.value = true
  const o = open.value
  if (!o || busy.value || !E.label.trim()) return
  const body = statusPatch(o.row, E, codes)
  if (!body) {
    open.value = null
    return
  }
  busy.value = true
  failure.value = ''
  try {
    adopt(o.workflow, await statusesApi.save(o.workflow, o.row.id, body))
    toast(t('orgSettings.statuses.saved'), t('orgSettings.statuses.savedBody'), 'Check')
    open.value = null
  } catch (e) {
    failure.value = e instanceof ApiError ? (Object.values(e.errors ?? {})[0]?.[0] ?? e.message) : t('orgSettings.statuses.notSaved')
  } finally {
    busy.value = false
  }
}

async function reset() {
  const yes = await ask({ title: t('orgSettings.statuses.resetTitle'), text: t('orgSettings.statuses.resetText'), action: t('orgSettings.statuses.resetAction'), cancel: t('orgSettings.statuses.keepMine') })
  if (!yes) return
  busy.value = true
  try {
    for (const g of groups.value) adopt(g.workflow.key, await statusesApi.reset(g.workflow.key))
    toast(t('orgSettings.statuses.resetDone'), t('orgSettings.statuses.resetBody'), 'RotateCcw')
  } catch (e) {
    if (!(e instanceof NotSavedYet)) toast(t('orgSettings.statuses.notSaved'), e instanceof ApiError ? e.message : '', 'CircleAlert')
    void load()
  } finally {
    busy.value = false
  }
}

const name = (s: WorkflowStatus) => inLanguage(s.label, s.labels, locale.value, s.label_sw)
const otherNames = (s: WorkflowStatus) => others.map((l) => s.labels?.[l.code] ?? (l.code === 'sw' ? s.label_sw : null)).filter((w) => w && w !== name(s)).join(' · ')
const PILL = 'inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2 py-0.5 text-[11px] font-medium'
const SECTION = 'mb-1.5 px-1 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground'
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col">
    <Header :title="t('orgSettings.statuses.title')" pushed hide-search :parent="orgPath('/settings')" />
    <div v-if="!can('Settings.list')" class="scroll min-h-0 flex-1 overflow-y-auto"><Empty icon="Lock" :title="t('phone.system.noAccess')" :text="t('phone.system.noAccessText')" /></div>
    <div v-else class="scroll min-h-0 flex-1 overflow-y-auto">
      <div class="space-y-4 p-3 pb-8" data-testid="statuses">
        <p class="px-1 text-sm text-muted-foreground">{{ t('orgSettings.statuses.intro') }}</p>
        <p v-if="!canEdit" class="flex items-center gap-2 rounded-xl border bg-muted/60 p-3 text-sm text-muted-foreground"><Icon name="Lock" :size="15" class="shrink-0" />{{ t('settingsPage.readOnly') }}</p>
        <ListState :loading="loading" :failed="failed" :empty="!groups.length" empty-icon="Tags" :empty-title="t('orgSettings.statuses.noneTitle')" :empty-text="t('orgSettings.statuses.none')" :failed-text="t('orgSettings.statuses.loadFailed')" @retry="load">
          <div class="space-y-4">
            <div v-for="g in groups" :key="g.workflow.key" :data-workflow="g.workflow.key">
              <p :class="SECTION">{{ inLanguage(g.workflow.name, g.workflow.names, locale) }}</p>
              <div class="divide-y overflow-hidden rounded-xl border bg-card">
                <button v-for="r in g.rows" :key="r.code" type="button" :disabled="!canEdit" class="press flex min-h-[48px] w-full items-center gap-3 px-4 py-2.5 text-left disabled:opacity-100" :data-status="`${g.workflow.key}.${r.code}`" @click="edit(g.workflow.key, r)">
                  <span class="min-w-0 flex-1"><span :class="[PILL, TONES[r.tone]?.cls]"><span :class="['h-1.5 w-1.5 shrink-0 rounded-full', TONES[r.tone]?.dot]"></span>{{ name(r) }}</span><span v-if="otherNames(r)" class="ml-2 text-xs text-muted-foreground">{{ otherNames(r) }}</span></span>
                  <code class="font-mono text-[11px] text-muted-foreground">{{ r.code }}</code>
                  <Icon v-if="canEdit" name="ChevronRight" :size="16" class="text-muted-foreground/60" />
                </button>
              </div>
            </div>
            <Btn v-if="canEdit" v="outline" full :disabled="busy" data-testid="statuses-reset" @click="reset"><Icon name="RotateCcw" :size="15" />{{ t('orgSettings.statuses.reset') }}</Btn>
          </div>
        </ListState>
      </div>
    </div>

    <Sheet :open="!!open" :title="t('orgSettings.statuses.status')" :sub="open ? t('orgSettings.statuses.codeFixed', { code: open.row.code }) : undefined" @close="open = null">
      <div v-if="open" class="grid gap-3 px-4 pb-4" data-testid="status-sheet">
        <div>
          <Label>{{ t('orgSettings.statuses.name') }}</Label>
          <input v-model="E.label" :class="INPUT" :aria-label="t('orgSettings.statuses.name')" data-testid="status-name" />
          <ErrorLine :show="tried && !E.label.trim()">{{ t('orgSettings.statuses.nameError') }}</ErrorLine>
        </div>
        <div v-for="l in others" :key="l.code">
          <Label>{{ l.name }}</Label>
          <input v-model="E.labels[l.code]" :class="INPUT" :aria-label="l.name" />
          <p class="mt-1 text-xs text-muted-foreground">{{ t('orgSettings.statuses.inLanguageHint', { language: l.name }) }}</p>
        </div>
        <div>
          <p class="mb-1.5 text-sm font-medium">{{ t('orgSettings.statuses.color') }}</p>
          <div class="flex flex-wrap gap-2" role="radiogroup" :aria-label="t('orgSettings.statuses.color')">
            <button v-for="tone in TONE_NAMES" :key="tone" type="button" role="radio" :aria-checked="E.tone === tone" :class="['press rounded-lg p-1', E.tone === tone ? 'ring-2 ring-primary' : '']" :data-tone="tone" @click="E.tone = tone">
              <span :class="[PILL, TONES[tone].cls]"><span :class="['h-1.5 w-1.5 shrink-0 rounded-full', TONES[tone].dot]"></span>{{ t(`orgSettings.statuses.tones.${tone}`) }}</span>
            </button>
          </div>
        </div>
        <div class="rounded-xl border bg-muted/40 p-3">
          <p class="text-xs text-muted-foreground">{{ t('orgSettings.statuses.looksLike') }}</p>
          <div class="mt-1.5"><span :class="[PILL, TONES[E.tone].cls]"><span :class="['h-1.5 w-1.5 shrink-0 rounded-full', TONES[E.tone].dot]"></span>{{ E.label || open.row.code }}</span></div>
        </div>
        <ErrorLine :show="!!failure">{{ failure }}</ErrorLine>
      </div>
      <template #footer><Btn full :disabled="busy" data-testid="status-save" @click="save">{{ t('phone.common.save') }}</Btn></template>
    </Sheet>
  </div>
</template>
