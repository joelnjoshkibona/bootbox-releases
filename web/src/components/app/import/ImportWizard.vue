<script setup lang="ts">
import { ApiSelect } from '@/components/app/api-select'
import { FilePicker } from '@/components/app/media'
import { LockedField } from '@/components/app/locked-field'
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { RadioGroupItem } from '@/components/ui/radio-group'
import { Select, type SelectOption } from '@/components/ui/select'
import { ApiError, apiContext } from '@/app/lib/api'
import { NotSavedYet } from '@/app/lib/held'
import { useAuthStore } from '@/app/stores/auth'
import { importApi, type ImportCheck, type ImportPlan, type ImportRead, type ImportValue } from '@/components/app/import/importApi'
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'

/**
 * The import wizard (the kit prototype's ImportWizard): Upload · Map · Values · Check, then the import as a run.
 * The API reads the file and suggests the mapping (the user's last one first), lists each value that names nothing
 * or more than one, and checks the file as a dry run; nothing is written until Import. Opened by openImport().
 */
const props = defineProps<{
  open?: boolean
  /** The module's key (Tasks): /imports/Tasks/… and its Tasks.import. */
  module: string
  /** What the rows are called, in the title ("tasks"). */
  noun: string
  /** A scoped list's fixed fields, as a form opened with settings fixes them: { lock: { location_id: uuid } }. */
  context?: Record<string, unknown>
  /** The fixed fields as the user reads them ("Location: Arusha Branch"). */
  fixed?: { label: string; value: string }[]
}>()
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()
const auth = useAuthStore()
const router = useRouter()

const NONE = '-'
const STEPS = ['upload', 'map', 'values', 'check'] as const
const step = ref(0)
const busy = ref(false)
const error = ref('')
const tried = ref(false)
const file = ref<File | null>(null)
const read = ref<ImportRead | null>(null)
const mapping = ref<Record<string, string>>({})
const pending = ref<ImportValue[]>([])
const answers = reactive<Record<string, Record<string, number | string>>>({})
const check = ref<ImportCheck | null>(null)
const exists = ref<'skip' | 'update'>('skip')
const wrong = ref<'nothing' | 'skip'>('nothing')

const fail = (e: unknown) => (error.value = e instanceof ApiError ? e.message : String(e))

/* Upload: the API reads the file at once, and refuses what is over the limits with the count */
watch(file, async (f) => {
  read.value = null
  error.value = ''
  if (!f) return
  busy.value = true
  try {
    const r = await importApi.read(props.module, f)
    read.value = r
    mapping.value = Object.fromEntries(r.headers.map((h) => [h, r.mapping[h] ?? NONE]))
  } catch (e) {
    fail(e)
  } finally {
    busy.value = false
  }
})
const template = async () => {
  if (!(await importApi.template(props.module))) toast(t('importWizard.templateFailed'), { icon: 'TriangleAlert', tone: 'danger' })
}

/* Map: a field goes into one column at most */
const fields = computed(() => read.value?.fields ?? [])
const mapOptions = computed<SelectOption[]>(() => [{ value: NONE, label: t('importWizard.dontImport') }, ...fields.value.map((f) => ({ value: f.key, label: f.required ? t('importWizard.required', { label: f.label }) : f.label }))])
function setMap(header: string, key: string | number) {
  const k = String(key)
  if (k !== NONE) for (const h of Object.keys(mapping.value)) if (mapping.value[h] === k && h !== header) mapping.value[h] = NONE
  mapping.value[header] = k
}
const missing = computed(() => fields.value.filter((f) => f.required && !Object.values(mapping.value).includes(f.key)))
const sent = computed(() => Object.fromEntries(Object.entries(mapping.value).map(([h, k]) => [h, k === NONE ? null : k])))
const plan = (): ImportPlan => ({ token: read.value!.token, mapping: sent.value, values: answers, context: props.context, exists: exists.value, wrong: wrong.value })

/* Values: each value once, grouped by field */
const groups = computed(() => {
  const out: { field: string; label: string; items: ImportValue[] }[] = []
  for (const v of pending.value) {
    let g = out.find((x) => x.field === v.field)
    if (!g) out.push((g = { field: v.field, label: v.label, items: [] }))
    g.items.push(v)
  }
  return out
})
const answer = (v: ImportValue) => answers[v.field]?.[v.value]
function setAnswer(v: ImportValue, means: unknown) {
  const id = Array.isArray(means) ? means[0] : means
  answers[v.field] ??= {}
  if (id === null || id === undefined || id === '' || id === NONE) delete answers[v.field][v.value]
  else answers[v.field][v.value] = id as number | string
}
const choiceOptions = (v: ImportValue): SelectOption[] => [
  { value: NONE, label: t('importWizard.leaveIt') },
  ...(v.candidates.length ? [{ group: t('importWizard.itMatches') }, ...v.candidates.map((c) => ({ value: c.id, label: c.label }))] : []),
  ...v.options.filter((o) => !v.candidates.some((c) => c.id === o.id)).map((o) => ({ value: o.id, label: o.label })),
]

/* Check: the dry run */
const matchFields = computed(() => (read.value?.match ?? []).filter((k) => Object.values(mapping.value).includes(k)).map((k) => fields.value.find((f) => f.key === k)?.label ?? k))
const allMatch = computed(() => (read.value?.match ?? []).map((k) => fields.value.find((f) => f.key === k)?.label ?? k).join(t('importWizard.or')))
const writes = computed(() => {
  const c = check.value
  if (!c || (wrong.value === 'nothing' && c.wrong)) return 0
  return c.new + (exists.value === 'update' && matchFields.value.length ? c.existing : 0)
})

/** Creating what is new, or changing what exists, waits for approval: the file is asked for. */
const asks = computed(() => {
  const c = check.value
  return !!c && ((c.new > 0 && auth.waits(`${props.module}.create`)) || (c.existing > 0 && exists.value === 'update' && auth.waits(`${props.module}.edit`)))
})

async function next() {
  tried.value = true
  error.value = ''
  if (step.value === 0 && !read.value) {
    if (!busy.value) error.value = t('importWizard.pickFirst')
    return
  }
  if (step.value === 1 && missing.value.length) return
  busy.value = true
  try {
    if (step.value === 1) pending.value = await importApi.values(props.module, { token: read.value!.token, mapping: sent.value, values: answers, context: props.context })
    if (step.value === 2) check.value = await importApi.check(props.module, plan())
    tried.value = false
    step.value++
  } catch (e) {
    fail(e)
  } finally {
    busy.value = false
  }
}
function back() {
  tried.value = false
  error.value = ''
  if (step.value > 0) step.value--
}
async function start() {
  busy.value = true
  try {
    const run = await importApi.start(props.module, { ...plan(), exists: matchFields.value.length ? exists.value : 'skip' })
    emit('update:open', false)
    if (run.uuid) {
      toast(t('importWizard.started'), {
        description: t('importWizard.startedBody'),
        icon: 'Clock',
        duration: 8000,
        actions: [{ label: t('importWizard.open'), onClick: () => void router.push(`/${apiContext.organization ?? ''}/reports/runs/${run.uuid}`) }],
      })
    } else toast(t('importWizard.done'), t('importWizard.doneBody', { n: Number(run.new ?? 0), updated: Number(run.updated ?? 0) }), 'CircleCheck')
  } catch (e) {
    if (e instanceof NotSavedYet) {
      if (e.sent) emit('update:open', false) // the file waits with its request
      return
    }
    fail(e)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <AppDialog :open="open" kind="form" size="lg" :title="t('importWizard.title', { noun })" :description="module" @update:open="emit('update:open', $event)">
    <div class="grid grid-cols-[minmax(0,1fr)] gap-4" data-testid="import-wizard" :data-step="STEPS[step]">
      <ol class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs" :aria-label="t('importWizard.stepOf', { n: step + 1 })">
        <template v-for="(s, i) in STEPS" :key="s">
          <li :class="['flex items-center gap-1.5', i === step ? 'font-semibold text-foreground' : 'text-muted-foreground']" :aria-current="i === step ? 'step' : undefined">
            <span :class="['grid h-5 w-5 place-items-center rounded-full text-[11px]', i < step ? 'bg-primary text-primary-foreground' : i === step ? 'border-2 border-primary text-primary' : 'border']"><Icon v-if="i < step" name="Check" :size="12" /><template v-else>{{ i + 1 }}</template></span>{{ t(`importWizard.steps.${s}`) }}
          </li>
          <Icon v-if="i < 3" name="ChevronRight" :size="12" class="text-muted-foreground/60" />
        </template>
      </ol>

      <p v-if="error" class="flex items-start gap-2 rounded-lg border border-destructive/40 bg-destructive/5 px-3 py-2 text-sm text-destructive" role="alert" data-testid="import-error"><Icon name="TriangleAlert" :size="15" class="mt-0.5 shrink-0" />{{ error }}</p>

      <template v-if="step === 0">
        <FilePicker v-model="file" local :extensions="['csv', 'xlsx', 'xls']" :max-size="10" :label="t('importWizard.file')" :help="t('importWizard.fileHelp')" />
        <p v-if="busy" class="text-sm text-muted-foreground" role="status">{{ t('importWizard.reading') }}</p>
        <div v-else-if="read" class="flex items-center gap-3 rounded-lg border bg-muted/30 px-3 py-2 text-sm" data-testid="import-file">
          <Icon name="FileSpreadsheet" :size="18" class="text-success" /><span class="min-w-0 flex-1 truncate font-medium">{{ read.file }}</span><span class="text-muted-foreground">{{ t('importWizard.fileRows', { n: read.rows }, read.rows) }}</span>
        </div>
        <div class="flex flex-wrap items-center gap-3 rounded-lg border p-3 text-sm">
          <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"><Icon name="FileDown" :size="16" /></span>
          <span class="min-w-0 flex-1"><span class="block font-medium">{{ t('importWizard.templateTitle') }}</span><span class="block text-xs text-muted-foreground">{{ t('importWizard.templateBody') }}</span></span>
          <Button size="sm" variant="outline" data-testid="import-template" @click="template"><Icon name="Download" :size="14" />{{ t('importWizard.template') }}</Button>
        </div>
        <LockedField v-for="x in fixed" :key="x.label" :label="x.label" :value="x.value" :sub="t('importWizard.everyRow')" />
      </template>

      <template v-else-if="step === 1 && read">
        <p class="text-sm text-muted-foreground">{{ t('importWizard.mapIntro', { file: read.file }) }}</p>
        <div class="divide-y rounded-lg border">
          <div class="hidden grid-cols-[minmax(0,1fr)_14rem] gap-3 bg-muted/40 px-3 py-2 text-xs font-medium text-muted-foreground sm:grid"><span>{{ t('importWizard.column') }}</span><span>{{ t('importWizard.goesInto') }}</span></div>
          <div v-for="h in read.headers" :key="h" class="grid grid-cols-[minmax(0,1fr)] gap-1.5 px-3 py-2.5 sm:grid-cols-[minmax(0,1fr)_14rem] sm:items-center sm:gap-3" data-testid="import-column">
            <span class="min-w-0 truncate text-sm font-medium">{{ h }}</span>
            <Select size="sm" :model-value="mapping[h]" :options="mapOptions" :aria-label="t('importWizard.fieldFor', { name: h })" @update:model-value="(k) => setMap(h, k)" />
          </div>
        </div>
        <p v-if="missing.length" :class="['flex items-start gap-2 rounded-lg border px-3 py-2 text-sm', tried ? 'border-destructive/40 bg-destructive/5 text-destructive' : 'bg-muted/30']" role="status" data-testid="import-missing">
          <Icon name="CircleAlert" :size="15" class="mt-0.5 shrink-0" />{{ t('importWizard.missing', { fields: missing.map((f) => f.label).join(', ') }) }}
        </p>
        <LockedField v-for="x in fixed" :key="x.label" :label="x.label" :value="x.value" :sub="t('importWizard.everyRow')" />
      </template>

      <template v-else-if="step === 2">
        <div v-if="!pending.length" class="grid place-items-center gap-2 rounded-lg border border-dashed p-8 text-center" data-testid="import-all-match">
          <Icon name="CircleCheck" :size="22" class="text-success" />
          <p class="font-medium">{{ t('importWizard.allMatch') }}</p>
          <p class="text-sm text-muted-foreground">{{ t('importWizard.allMatchBody') }}</p>
        </div>
        <template v-else>
          <p class="text-sm text-muted-foreground">{{ t('importWizard.valuesIntro') }}</p>
          <section v-for="g in groups" :key="g.field" class="grid gap-1.5">
            <h3 class="text-sm font-semibold">{{ g.label }}</h3>
            <div class="divide-y rounded-lg border">
              <div v-for="v in g.items" :key="v.value" class="grid grid-cols-[minmax(0,1fr)] gap-1.5 px-3 py-2.5 sm:grid-cols-[minmax(0,1fr)_15rem] sm:items-center sm:gap-3" data-testid="import-value">
                <span class="min-w-0">
                  <span class="font-medium">"{{ v.value }}"</span><span class="text-muted-foreground">: {{ t('importWizard.valueRows', { n: v.rows }, v.rows) }}</span>
                  <span :class="['block text-xs', v.state === 'ambiguous' ? 'text-warning' : 'text-muted-foreground']">{{ v.state === 'ambiguous' ? t('importWizard.matchesMany', { n: v.candidates.length, names: v.candidates.map((c) => c.label).join(', ') }) : t('importWizard.noMatch') }}</span>
                </span>
                <ApiSelect v-if="v.refers" :module="v.refers" :model-value="(answer(v) as number | undefined) ?? null" :placeholder="t('importWizard.leaveIt')" :aria-label="t('importWizard.means', { value: v.value })" @update:model-value="(id: unknown) => setAnswer(v, id)" />
                <Select v-else size="sm" :model-value="answer(v) ?? NONE" :options="choiceOptions(v)" :aria-label="t('importWizard.means', { value: v.value })" @update:model-value="(id) => setAnswer(v, id)" />
              </div>
            </div>
          </section>
        </template>
      </template>

      <template v-else-if="check">
        <div class="grid grid-cols-3 gap-2" data-testid="import-counts">
          <div class="rounded-lg border p-3"><p class="text-xs text-muted-foreground">{{ t('importWizard.new') }}</p><p class="tnum text-2xl font-semibold" data-testid="import-new">{{ check.new }}</p><p class="text-[11px] text-muted-foreground">{{ t('importWizard.newSub') }}</p></div>
          <div class="rounded-lg border p-3"><p class="text-xs text-muted-foreground">{{ t('importWizard.existing') }}</p><p class="tnum text-2xl font-semibold" data-testid="import-existing">{{ check.existing }}</p><p class="text-[11px] text-muted-foreground">{{ matchFields.length ? t('importWizard.existingSub', { fields: matchFields.join(t('importWizard.or')) }) : t('importWizard.existingNone') }}</p></div>
          <div :class="['rounded-lg border p-3', check.wrong && 'border-destructive/40 bg-destructive/5']"><p class="text-xs text-muted-foreground">{{ t('importWizard.wrong') }}</p><p :class="['tnum text-2xl font-semibold', check.wrong && 'text-destructive']" data-testid="import-wrong-count">{{ check.wrong }}</p><p class="text-[11px] text-muted-foreground">{{ t('importWizard.wrongSub') }}</p></div>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
          <fieldset class="grid gap-2">
            <legend class="mb-1 text-sm font-medium">{{ t('importWizard.ifExists') }}</legend>
            <template v-if="matchFields.length">
              <label v-for="o in (['skip', 'update'] as const)" :key="o" :class="['flex cursor-pointer items-start gap-2 rounded-lg border p-2.5', exists === o && 'border-primary bg-primary/5 ring-1 ring-primary']" :data-testid="`import-exists-${o}`">
                <RadioGroupItem :checked="exists === o" class="mt-0.5" @select="exists = o" />
                <span><span class="block text-sm font-medium">{{ t(o === 'skip' ? 'importWizard.skipIt' : 'importWizard.updateIt') }}</span><span class="block text-xs text-muted-foreground">{{ t(o === 'skip' ? 'importWizard.skipItBody' : 'importWizard.updateItBody') }}</span></span>
              </label>
            </template>
            <p v-else class="text-xs text-muted-foreground">{{ t('importWizard.noMatchField', { fields: allMatch }) }}</p>
          </fieldset>
          <fieldset class="grid gap-2">
            <legend class="mb-1 text-sm font-medium">{{ t('importWizard.ifWrong') }}</legend>
            <label v-for="o in (['nothing', 'skip'] as const)" :key="o" :class="['flex cursor-pointer items-start gap-2 rounded-lg border p-2.5', wrong === o && 'border-primary bg-primary/5 ring-1 ring-primary']" :data-testid="`import-wrong-${o}`">
              <RadioGroupItem :checked="wrong === o" class="mt-0.5" @select="wrong = o" />
              <span><span class="block text-sm font-medium">{{ t(o === 'nothing' ? 'importWizard.importNothing' : 'importWizard.skipWrong') }}</span><span class="block text-xs text-muted-foreground">{{ t(o === 'nothing' ? 'importWizard.importNothingBody' : 'importWizard.skipWrongBody') }}</span></span>
            </label>
          </fieldset>
        </div>
        <p v-if="wrong === 'nothing' && check.wrong" class="flex items-start gap-2 rounded-lg border border-warning/40 bg-warning/10 px-3 py-2 text-sm"><Icon name="TriangleAlert" :size="15" class="mt-0.5 shrink-0 text-warning" />{{ t('importWizard.nothingWarn') }}</p>
        <div v-if="check.wrong_rows.length" class="grid gap-1.5">
          <h3 class="text-sm font-semibold">{{ t('importWizard.wrongRows') }}</h3>
          <ul class="max-h-64 divide-y overflow-y-auto rounded-lg border" data-testid="import-wrong">
            <li v-for="r in check.wrong_rows" :key="r.row" class="flex gap-3 px-3 py-2 text-sm"><span class="w-16 shrink-0 font-medium text-muted-foreground">{{ t('importWizard.row', { n: r.row }) }}</span><span class="min-w-0">{{ r.why }}</span></li>
          </ul>
        </div>
      </template>
    </div>
    <template #status>{{ step === 3 ? t(asks ? 'importWizard.nothingUntilApproved' : 'importWizard.nothingYet') : t('importWizard.stepOf', { n: step + 1 }) }}</template>
    <template #footer>
      <Button v-if="step > 0" variant="outline" :disabled="busy" data-testid="import-back" @click="back">{{ t('importWizard.back') }}</Button>
      <Button v-if="step < 3" :disabled="busy" data-testid="import-next" @click="next">{{ t('importWizard.next') }}</Button>
      <Button v-else :disabled="busy" data-testid="import-start" @click="start"><Icon name="Upload" :size="14" />{{ writes ? t(asks ? 'importWizard.requestN' : 'importWizard.importN', { n: writes }, writes) : t('importWizard.import') }}</Button>
    </template>
  </AppDialog>
</template>
