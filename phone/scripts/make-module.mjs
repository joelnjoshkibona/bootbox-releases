#!/usr/bin/env node
/**
 * The phone's module generator:  npm run make:module -- tasks [--key Tasks] [--label Task] [--labels Tasks] [--label-column name] [--scope organization|location|global] [--generated] [--force | --catch-up]
 *
 * Writes src/modules/<name>/ (module.ts with its menu link, routes.ts, a list screen, a record page and a form sheet, English and
 * Swahili) and the phone's rules for it, app/Local/Modules/<Key>.php. The screens read and write only through
 * @/app/data, so the module works in all three data modes: connected (the API module of the same key, made by
 * `php artisan bootbox:module`), on the phone, and sync (make the API module with --sync).
 */
import { existsSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

// MAKE_MODULE_ROOT: a stand-in phone app root (tests write there): <root>/ui and <root>/app
const APP = process.env.MAKE_MODULE_ROOT ?? path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..')
const SPA = path.join(APP, 'ui')
const args = process.argv.slice(2)
const flag = (n) => { const i = args.indexOf(`--${n}`); return i >= 0 ? args[i + 1] : undefined }
const name = args.find((a, i) => !a.startsWith('--') && !(args[i - 1]?.startsWith('--') && !['--generated', '--force', '--catch-up'].includes(args[i - 1])))
if (!name || !/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/.test(name)) {
  console.error('Usage: npm run make:module -- <kebab-name> [--key StudlyKey] [--label "One record"] [--labels "Records"] [--label-column name] [--scope organization|location|global] [--generated] [--force]')
  process.exit(1)
}
const key = flag('key') ?? name.split('-').map((p) => p[0].toUpperCase() + p.slice(1)).join('')
const Label = flag('label') ?? key.replace(/([a-z])([A-Z])/g, '$1 $2').replace(/s$/, '')
const label = Label.toLowerCase()
const Labels = flag('labels') ?? `${Label}s` // --labels for a plural that is not +s
const lc = flag('label-column') ?? 'name' // the column a record is named by
const lcLabel = lc === 'name' ? 'Name' : lc.replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase())
// The module's own words (its name is `title`): a label column named like one of them keeps its label under `fields`
const OWN_WORDS = ['title', 'empty', 'loadFailed', 'new', 'edit', 'save', 'saved', 'delete', 'keep', 'deleteTitle', 'deleteText', 'deleted', 'lines', 'values', 'tabs', 'sections', 'fields']
const lcClash = OWN_WORDS.includes(lc)
const lcKey = lcClash ? `fields.${lc}` : lc
const scope = (flag('scope') ?? 'organization').replace('organis', 'organiz') // the British spelling, which older definitions pass, means the same; recorded for the generator; the phone reads through the data client either way
if (!['organization', 'location', 'global'].includes(scope)) {
  console.error(`--scope must be organization, location or global (got ${scope})`)
  process.exit(1)
}
// keep the slot markers for a code generator. --catch-up on a generated module knows it by its markers, so it never
// adds the hand-written form of a slot the module already has (which doubled the slots when --generated was left out)
const moduleTs = path.join(SPA, 'src/modules', name, 'module.ts')
const generated = args.includes('--generated') || (args.includes('--catch-up') && existsSync(moduleTs) && readFileSync(moduleTs, 'utf8').includes('@generated:'))
/** A slot marker line: kept with --generated, removed otherwise. */
const SLOT_MARKER = /^[ \t]*(\/\/ @generated:[a-z-]+ (begin|end)|<!-- @generated:[a-z-]+ (begin|end) -->)[ \t]*\n/gm
const ns = name.replace(/-([a-z0-9])/g, (_, c) => c.toUpperCase())
const camelKey = key[0].toLowerCase() + key.slice(1)
const dir = path.join(SPA, 'src/modules', name)
const php = path.join(APP, 'app/Local/Modules', `${key}.php`)
const catchUp = existsSync(dir) && args.includes('--catch-up')
if (existsSync(dir) && !catchUp && !args.includes('--force')) {
  console.error(`${path.relative(SPA, dir)} exists; --force replaces it, --catch-up adds what a later contract brought.`)
  process.exit(1)
}
if (!catchUp) rmSync(dir, { recursive: true, force: true })

const files = {
  'module.ts': `import { defineModule } from '@/app/modules'
import { routes } from './routes'

// @generated:menu begin
const icon = 'ListChecks'
// @generated:menu end

/** ${key} on the phone: a list and a form, through the data layer, so it works in every data mode. */
export default defineModule({
  key: '${key}',
  routes,
  menu: [{ key: '${camelKey}', title: '${ns}.title', icon, path: '/${name}', perm: '${key}.list' }],
  // a place in the bottom bar (at most three across modules, by order); remove it if the module is not an everyday screen
  // @generated:tabs begin
  tabs: [{ key: '${name}', title: '${ns}.title', icon, path: '/${name}', perm: '${key}.list' }],
  // @generated:tabs end
  // what the round + in the bottom bar adds: the page opens its form on ?new=1
  quickAdd: [{ key: '${name}', title: '${ns}.new', icon: 'Plus', path: '/${name}', perm: '${key}.create' }],
  // its record actions (module.json's keys), on its record page
  // @generated:actions begin
  actions: {},
  // @generated:actions end
  // its form, opened with settings by any screen or a link: openForm('${name}.create', { lock: { … } }); \`fixable\` names the
  // fields that may be locked or hidden and the module each one names (the API's form_context names the same)
  // @generated:forms begin
  forms: { create: { component: () => import('./screens/${key}Sheet.vue'), title: '${ns}.new', fixable: {} } },
  // @generated:forms end
  // this module as a tab on a parent's record page
  // @generated:tab-on begin
  tabOn: {},
  // @generated:tab-on end
})
`,
  'routes.ts': `import type { RouteRecordRaw } from 'vue-router'

/** The ${key} module's pages under /:org. */
export const routes: RouteRecordRaw[] = [
  { path: '${name}', name: '${name}', component: () => import('@/modules/${name}/screens/${key}Page.vue'), meta: { perm: '${key}.list', tab: true } },
  // one ${label}'s page
  { path: '${name}/:uuid', name: '${name}-record', component: () => import('@/modules/${name}/screens/${key}DetailPage.vue'), meta: { perm: '${key}.view' } },
]
`,
  [`screens/${key}Page.vue`]: `<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { data } from '@/app/data'
import { useMe } from '@/app/lib/session'
import { usePagedList } from '@/app/lib/usePagedList'
import Empty from '@/components/ui/Empty.vue'
import Header from '@/components/ui/Header.vue'
import ListState from '@/components/ui/ListState.vue'
import LoadMore from '@/components/ui/LoadMore.vue'
import RowsCard from '@/components/ui/RowsCard.vue'
import SystemFab from '@/components/ui/SystemFab.vue'
import ${key}Sheet from './${key}Sheet.vue'
import type { ${key}Row } from './types'
// @generated:imports begin
// @generated:imports end

/** ${key}: the list (newest first, Show more), tap one to open its page, the round button adds one. */
const { t } = useI18n()
const { can } = useMe()
// @generated:setup begin
// @generated:setup end
// @generated:sort begin
const SORT = { sort: 'updated_at', order: 'desc' as const }
// @generated:sort end
/* A gallery ("list": "grid") shows its records as photos, not rows. */
// @generated:list-as begin
const gallery: boolean = false
// @generated:list-as end
const L = usePagedList<${key}Row>('${key}', { ...SORT, fetcher: (module, query, signal) => data.list<${key}Row>(module, query, signal) })
const open = ref<${key}Row | null>(null)
const sheet = ref(false)
function show(row: ${key}Row | null) {
  open.value = row
  sheet.value = true
}
const route = useRoute()
const router = useRouter()
/** a row opens its record's page. */
const openRow = (row: ${key}Row) => void router.push({ name: '${name}-record', params: { ...route.params, uuid: row.uuid } })
onMounted(() => {
  void L.load()
  // the round + sends ?new=1: open the form, and take the mark off the address so Back does not open it again
  if (route.query.new && can('${key}.create')) {
    show(null)
    void router.replace({ query: { ...route.query, new: undefined } })
  }
})
</script>

<template>
  <div class="relative flex min-h-0 flex-1 flex-col">
    <Header :title="t('${ns}.title')" />
    <div v-if="!can('${key}.list')" class="scroll min-h-0 flex-1 overflow-y-auto"><Empty icon="Lock" :title="t('phone.system.noAccess')" :text="t('phone.system.noAccessText')" /></div>
    <div v-else class="scroll min-h-0 flex-1 overflow-y-auto" data-testid="${name}-list">
      <div class="p-3 pb-20">
        <!-- @generated:tabs begin -->
        <!-- @generated:tabs end -->
        <ListState :loading="L.loading.value" :failed="L.failed.value" :empty="!L.rows.value.length" empty-icon="ListChecks" :empty-title="t('${ns}.empty')" :failed-text="t('${ns}.loadFailed')" @retry="L.refresh">
          <!-- @generated:gallery begin -->
          <!-- @generated:gallery end -->
          <RowsCard v-if="!gallery">
            <button v-for="row in L.rows.value" :key="row.uuid" type="button" class="press flex w-full items-center gap-3 px-3.5 py-2.5 text-left" @click="openRow(row)">
              <!-- @generated:cells begin -->
              <span class="min-w-0 flex-1"><span class="block break-words text-sm font-medium">{{ row.${lc} }}</span><span v-if="row.description" class="block break-words text-xs text-muted-foreground">{{ row.description }}</span></span>
              <!-- @generated:cells end -->
            </button>
          </RowsCard>
          <div class="mt-3"><LoadMore :show="L.hasMore()" :loading="L.loadingMore.value" @more="L.more" /></div>
        </ListState>
      </div>
    </div>
    <SystemFab v-if="can('${key}.create')" :label="t('${ns}.new')" @click="show(null)" />
    <${key}Sheet :open="sheet" :row="open" @close="sheet = false" @changed="L.refresh" />
  </div>
</template>
`,
  [`screens/${key}DetailPage.vue`]: `<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { data } from '@/app/data'
import { useMe } from '@/app/lib/session'
import { useRecord } from '@/app/lib/useRecord'
import RecordPage from '@/components/app/record/RecordPage.vue'
import { useRecordActions } from '@/components/app/record/useRecordActions'
import ${key}Sheet from './${key}Sheet.vue'
import type { ${key}Row } from './types'
// @generated:imports begin
import Card from '@/components/ui/Card.vue'
import Row from '@/components/ui/Row.vue'
// @generated:imports end

/** One ${label}: its facts, its declared actions and Edit (the form sheet); it works in every data mode. */
const { t } = useI18n()
const { can } = useMe()
const route = useRoute()
const router = useRouter()
const uuid = computed(() => String(route.params.uuid))
const R = useRecord<${key}Row>((signal) => data.view<${key}Row>('${key}', uuid.value, signal), uuid)
const rec = computed(() => R.record.value)
onMounted(() => void R.load())
// @generated:setup begin
const workflow = {}
const locked = false
const top = undefined
// @generated:setup end
const actions = useRecordActions<${key}Row>({ module: '${key}', record: () => rec.value, label: () => String(rec.value?.${lc} ?? ''), ...workflow, onDone: () => void R.load() })
const sheet = ref(false)
const listPath = computed(() => \`/\${String(route.params.org)}/${name}\`)
/** After Edit: the page reads it again; a deleted ${label} goes back to the list. */
async function changed() {
  await R.load()
  if (R.notFound.value) void router.replace(listPath.value)
}
</script>

<template>
  <RecordPage :title="rec ? String(rec.${lc}) : ''" :parent="listPath" :loading="R.loading.value" :not-found="R.notFound.value" :failed="R.failed.value" :header="actions.header.value" :more="actions.more.value" :can-edit="can('${key}.edit') && !locked" :locked="locked" :top="top" module="${key}" :record="rec" @retry="R.load()" @edit="sheet = true" @run="actions.run">
    <template #status>
      <!-- @generated:header begin -->
      <!-- @generated:header end -->
    </template>
    <template #facts>
      <!-- @generated:facts begin -->
      <Card v-if="rec?.description" :title="t('phone.record.details')" icon="ListChecks"><Row :k="t('${ns}.description')" :v="rec.description" /></Card>
      <!-- @generated:facts end -->
    </template>
    <template #lines>
      <!-- @generated:lines begin -->
      <!-- @generated:lines end -->
    </template>
  </RecordPage>
  <${key}Sheet :open="sheet" :row="rec" @close="sheet = false" @changed="changed" />
</template>
`,
  [`screens/${key}Sheet.vue`]: `<script setup lang="ts">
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
import type { ${key}Row } from './types'
// @generated:imports begin
import { INPUT, TEXTAREA } from '@/app/lib/systemInput'
// @generated:imports end

/** A new ${label}, or one to change or delete. The field errors are the store's (the API, or the phone's rules). */
/** \`context\`: opened with settings (openForm('${name}.create', …)): fields filled, locked, hidden or disabled. */
const props = defineProps<{ open: boolean; row: ${key}Row | null; parent?: ParentScope; context?: FormContext | null }>()
const emit = defineEmits<{ close: []; changed: []; saved: [record: unknown] }>()
const { t } = useI18n()
const { can } = useMe()
/** The buttons' words while a save or a delete waits for approval. */
const waits = useWaits('${key}', () => !!props.row)
// @generated:setup begin
// @generated:setup end
// @generated:state begin
const ${lc} = ref('')
const description = ref('')
// @generated:state end
const errors = ref<Record<string, string>>({})
const saving = ref(false)
const editing = computed(() => !!props.row)

watch(() => props.open, (o) => {
  if (!o) return
  // @generated:reset begin
  ${lc}.value = props.row?.${lc} ?? ''
  description.value = props.row?.description ?? ''
  // @generated:reset end
  errors.value = {}
  // @generated:context begin
  if (!props.row) applyContext(props.context, { ${lc}, description })
  // @generated:context end
}, { immediate: true })

/** B5: what is typed here is kept on the phone, so it survives the app being killed; the banner offers it back. */
const draft = useDraft({
  key: () => '${ns}.' + (props.row?.uuid ?? 'new'),
  open: () => props.open,
  get: () => ({
    // @generated:draft-get begin
    ${lc}: ${lc}.value,
    description: description.value,
    // @generated:draft-get end
  }),
  apply: (p) => {
    // @generated:draft-apply begin
    ${lc}.value = p.${lc}
    description.value = p.description
    // @generated:draft-apply end
  },
})

/** The form can be saved. */
const valid = computed(() => {
  // @generated:valid begin
  return ${lc}.value.trim().length > 0
  // @generated:valid end
})

async function save() {
  saving.value = true
  errors.value = {}
  try {
    const saved = await data.save(
      '${key}',
      {
        // @generated:input begin
        ${lc}: ${lc}.value.trim(),
        description: description.value.trim() || null,
        // @generated:input end
      },
      props.row?.uuid,
      props.parent,
      props.row ? undefined : savedContext(props.context),
    )
    await draft.done()
    toast(t('${ns}.saved'), '', 'Check')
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
  const yes = waits.remove || (await ask({ title: t('${ns}.deleteTitle'), text: t('${ns}.deleteText', { name: String(props.row.${lc}) }), action: t('${ns}.delete'), tone: 'destructive', cancel: t('${ns}.keep') }))
  if (!yes) return
  await data.remove('${key}', props.row.uuid)
  toast(t('${ns}.deleted'), '', 'Trash2')
  emit('changed')
  emit('close')
}
</script>

<template>
  <Sheet :open="open" :title="editing ? t('${ns}.edit') : context?.title || t('${ns}.new')" @close="emit('close')">
    <DraftBanner :draft="draft" />
    <div class="space-y-3 px-4 pb-4">
      <!-- @generated:fields begin -->
      <FormField name="${lc}" :label="t('${ns}.${lcKey}')" :context="context">
        <input v-model="${lc}" type="text" :class="INPUT" :aria-label="t('${ns}.${lcKey}')" data-testid="${name}-${lc}" />
        <ErrorLine :show="!!errors.${lc}">{{ errors.${lc} }}</ErrorLine>
      </FormField>
      <FormField name="description" :label="t('${ns}.description')" :context="context">
        <textarea v-model="description" :class="TEXTAREA" :aria-label="t('${ns}.description')" />
        <ErrorLine :show="!!errors.description">{{ errors.description }}</ErrorLine>
      </FormField>
      <!-- @generated:fields end -->
    </div>
    <template #footer>
      <div :class="editing && can('${key}.delete') ? 'grid grid-cols-2 gap-2' : ''">
        <Btn v-if="editing && can('${key}.delete')" v="destructive-outline" @click="remove">{{ waits.remove ?? t('${ns}.delete') }}</Btn>
        <Btn full :disabled="saving || !valid" @click="save">{{ waits.save ?? t('${ns}.save') }}</Btn>
      </div>
    </template>
  </Sheet>
</template>
`,
  'screens/types.ts': `/** One ${label} as the list and the form read it (the API's record, or the phone's copy of it). */
export interface ${key}Row {
  uuid: string
  // @generated:row begin
  ${lc}: string
  description: string | null
  // @generated:row end
  version?: number
  updated_at?: string
}
// @generated:types begin
// @generated:types end
`,
  [`locales/en/${ns}.json`]: JSON.stringify({ title: Labels, empty: `No ${Labels.toLowerCase()} yet`, loadFailed: `The ${Labels.toLowerCase()} could not be loaded.`, new: `New ${label}`, edit: `Change ${label}`, ...(lcClash ? {} : { [lc]: lcLabel }), description: 'Description', save: 'Save', saved: 'Saved', delete: 'Delete', keep: 'Keep it', deleteTitle: `Delete this ${label}?`, deleteText: '{name} will be deleted.', deleted: 'Deleted', ...(lcClash ? { fields: { [lc]: lcLabel } } : {}) }, null, 2) + '\n',
  [`locales/sw/${ns}.json`]: JSON.stringify({ save: 'Hifadhi', saved: 'Imehifadhiwa', delete: 'Futa', keep: 'Ibaki', ...(lcClash ? {} : { [lc]: lc === 'name' ? 'Jina' : lcLabel }), description: 'Maelezo', deleted: 'Imefutwa', deleteText: '{name} itafutwa.', ...(lcClash ? { fields: { [lc]: lc === 'title' ? 'Kichwa' : lcLabel } } : {}) }, null, 2) + '\n',
}
// Swahili only when the phone has it: another of the product's languages shows the English until it is translated
if (!existsSync(path.join(SPA, 'src', 'app', 'i18n', 'locales', 'sw')) && existsSync(path.join(SPA, 'src', 'app', 'i18n', 'locales'))) delete files[`locales/sw/${ns}.json`]
const out = (text) => (generated ? text : text.replace(SLOT_MARKER, ''))
if (catchUp) {
  // --catch-up: a phone module made before contract 5 gets its record page, its route, its actions slot and rows that
  // open the page; nothing else of it changes. A piece whose place is not found is named, to add by hand.
  const added = []
  // done: a sign the piece is there in another wording (a label the module was made with, not today's)
  const edit = (rel, from, to, what, done) => {
    const p = path.join(dir, rel)
    const text = existsSync(p) ? readFileSync(p, 'utf8') : ''
    if (text.includes(to) || (done && text.includes(done))) return
    if (!text.includes(from)) return console.log(`${rel}: add ${what} by hand.`)
    writeFileSync(p, text.replace(from, to))
    added.push(`${rel}: ${what}`)
  }
  const page = path.join(dir, `screens/${key}DetailPage.vue`)
  if (!existsSync(page)) {
    writeFileSync(page, out(files[`screens/${key}DetailPage.vue`]))
    added.push(`screens/${key}DetailPage.vue`)
  }
  edit('routes.ts', `meta: { perm: '${key}.list', tab: true } },\n`, `meta: { perm: '${key}.list', tab: true } },\n  // one ${label}'s page\n  { path: '${name}/:uuid', name: '${name}-record', component: () => import('@/modules/${name}/screens/${key}DetailPage.vue'), meta: { perm: '${key}.view' } },\n`, 'the record page route', `name: '${name}-record'`)
  const slot = generated ? `  // @generated:actions begin\n  actions: {},\n  // @generated:actions end\n` : '  actions: {},\n'
  edit('module.ts', `perm: '${key}.create' }],\n`, `perm: '${key}.create' }],\n  // its record actions (module.json's keys), on its record page\n${slot}`, 'the actions slot', '// its record actions (module.json')
  edit(`screens/${key}Page.vue`, 'const router = useRouter()\nonMounted(', `const router = useRouter()\n/** a row opens its record's page. */\nconst openRow = (row: ${key}Row) => void router.push({ name: '${name}-record', params: { ...route.params, uuid: row.uuid } })\nonMounted(`, 'openRow')
  edit(`screens/${key}Page.vue`, 'text-left" @click="show(row)">', 'text-left" @click="openRow(row)">', 'a row that opens the page')
  // contract 6: the record page's children and lines, a form made under a parent, and the tab-on slot
  {
    // with or without contract 10's lock on Edit
    const detail = existsSync(path.join(dir, `screens/${key}DetailPage.vue`)) ? readFileSync(path.join(dir, `screens/${key}DetailPage.vue`), 'utf8') : ''
    const lock = detail.includes(`:can-edit="can('${key}.edit') && !locked" :locked="locked"`) ? ' && !locked" :locked="locked' : detail.includes(`:can-edit="can('${key}.edit') && !locked"`) ? ' && !locked' : ''
    edit(`screens/${key}DetailPage.vue`, `:can-edit="can('${key}.edit')${lock}" @retry=`, `:can-edit="can('${key}.edit')${lock}" module="${key}" :record="rec" @retry=`, 'its module and record (for the child tabs)')
  }
  const linesSlot = generated ? `    <template #lines>\n      <!-- @generated:lines begin -->\n      <!-- @generated:lines end -->\n    </template>\n` : `    <template #lines>\n    </template>\n`
  edit(`screens/${key}DetailPage.vue`, '    </template>\n  </RecordPage>', `    </template>\n${linesSlot}  </RecordPage>`, 'the lines slot')
  const tabOn = generated ? `  // this module as a tab on a parent's record page\n  // @generated:tab-on begin\n  tabOn: {},\n  // @generated:tab-on end\n` : `  // this module as a tab on a parent's record page\n  tabOn: {},\n`
  edit('module.ts', generated ? '  // @generated:actions end\n})' : '  actions: {},\n})', generated ? `  // @generated:actions end\n${tabOn}})` : `  actions: {},\n${tabOn}})`, 'the tab-on slot')
  edit(`screens/${key}Sheet.vue`, "import { data } from '@/app/data'", "import { data, type ParentScope } from '@/app/data'", 'ParentScope')
  edit(`screens/${key}Sheet.vue`, `const props = defineProps<{ open: boolean; row: ${key}Row | null }>()`, `const props = defineProps<{ open: boolean; row: ${key}Row | null; parent?: ParentScope }>()`, 'the parent prop')
  edit(`screens/${key}Sheet.vue`, '      props.row?.uuid,\n    )', '      props.row?.uuid,\n      props.parent,\n    )', 'saving under the parent')
  // contract 10: Edit hidden in a locked status, and the list's gallery slots
  edit(`screens/${key}DetailPage.vue`, `:can-edit="can('${key}.edit')" module=`, `:can-edit="can('${key}.edit') && !locked" module=`, 'Edit hidden in a locked status', `&& !locked`)
  edit(`screens/${key}DetailPage.vue`, `:can-edit="can('${key}.edit') && !locked" module=`, `:can-edit="can('${key}.edit') && !locked" :locked="locked" module=`, 'no Delete in a locked status', `:locked="locked"`)
  {
    // the template's own setup gets its `locked` (a module with a workflow has the generator's, which writes it)
    const p = path.join(dir, `screens/${key}DetailPage.vue`)
    const text = existsSync(p) ? readFileSync(p, 'utf8') : ''
    const from = generated ? 'const workflow = {}\n// @generated:setup end\n' : 'const workflow = {}\nconst actions = '
    if (text && !text.includes('const locked') && text.includes(from)) {
      writeFileSync(p, text.replace(from, from.replace('const workflow = {}\n', 'const workflow = {}\nconst locked = false\n')))
      added.push(`screens/${key}DetailPage.vue: its locked status`)
    }
  }
  // contract 14: a generated page's Card and Row imports are the generator's (its imports slot), so a page that draws no
  // row never keeps an unused import; the next generation writes only what its facts draw. A generated page is known by
  // its slot markers (a hand-written page has none and keeps its imports).
  {
    const p = path.join(dir, `screens/${key}DetailPage.vue`)
    const text = existsSync(p) ? readFileSync(p, 'utf8') : ''
    const own = ["import Card from '@/components/ui/Card.vue'\n", "import Row from '@/components/ui/Row.vue'\n"].filter((l) => text.split('// @generated:imports begin\n')[0].includes(l))
    if (own.length && text.includes('// @generated:imports begin\n')) {
      let next = text
      for (const l of own) next = next.replace(l, '')
      next = next.replace('// @generated:imports begin\n', `// @generated:imports begin\n${own.join('')}`)
      writeFileSync(p, next)
      added.push(`screens/${key}DetailPage.vue: its Card and Row imports in the generator's slot`)
    }
  }
  const listAs = generated
    ? `/* A gallery ("list": "grid") shows its records as photos, not rows. */\n// @generated:list-as begin\nconst gallery: boolean = false\n// @generated:list-as end\n`
    : `/* A gallery ("list": "grid") shows its records as photos, not rows. */\nconst gallery: boolean = false\n`
  edit(`screens/${key}Page.vue`, generated ? '// @generated:sort end\n' : "const SORT = { sort: 'updated_at', order: 'desc' as const }\n", generated ? `// @generated:sort end\n${listAs}` : `const SORT = { sort: 'updated_at', order: 'desc' as const }\n${listAs}`, 'the gallery switch')
  edit(`screens/${key}Page.vue`, '          <RowsCard>\n', generated ? '          <!-- @generated:gallery begin -->\n          <!-- @generated:gallery end -->\n          <RowsCard v-if="!gallery">\n' : '          <RowsCard v-if="!gallery">\n', 'the gallery slot')
  if (generated && existsSync(php)) {
    const before = readFileSync(php, 'utf8')
    const from = '    {\n        return $record;\n    }'
    const to = '    {\n        // @generated:saving begin\n        return $record;\n        // @generated:saving end\n    }'
    if (!before.includes('@generated:saving') && before.includes(from)) {
      writeFileSync(php, before.replace(from, to))
      added.push(`app/Local/Modules/${key}.php: the saving slot`)
    }
  }
  // contract 16: its form opened with settings (openForm('<name>.create', …) and the ?form= link): the sheet takes a
  // \`context\` (fields filled, locked, hidden or disabled), saves the create with it and says what it saved; module.ts
  // declares the form. The fields given to applyContext are the form's own (its draft's), the workflow status left out.
  {
    const rel = `screens/${key}Sheet.vue`
    const p = path.join(dir, rel)
    let text = existsSync(p) ? readFileSync(p, 'utf8') : ''
    if (text && !text.includes('applyContext(')) {
      const got = /get: \(\) => \(\{\n([\s\S]*?)\n\s*\}\),/.exec(text)?.[1] ?? ''
      const refs = [...got.matchAll(/^\s*([a-z_][a-z0-9_]*): \1\.value,$/gim)].map((m) => m[1]).filter((k) => !k.endsWith('_status_id'))
      const ctx = `  if (!props.row) applyContext(props.context, { ${refs.join(', ')} })\n`
      const steps = [
        ["import { useDraft } from '@/app/draft/useDraft'\n", "import { useDraft } from '@/app/draft/useDraft'\nimport { applyContext, savedContext, type FormContext } from '@/app/forms'\nimport FormField from '@/components/ui/FormField.vue'\n"],
        [`const props = defineProps<{ open: boolean; row: ${key}Row | null; parent?: ParentScope }>()\nconst emit = defineEmits<{ close: []; changed: [] }>()`, `/** \`context\`: opened with settings (openForm('${name}.create', …)): fields filled, locked, hidden or disabled. */\nconst props = defineProps<{ open: boolean; row: ${key}Row | null; parent?: ParentScope; context?: FormContext | null }>()\nconst emit = defineEmits<{ close: []; changed: []; saved: [record: unknown] }>()`],
        ['  errors.value = {}\n})\n', `  errors.value = {}\n${generated ? `  // @generated:context begin\n${ctx}  // @generated:context end\n` : ctx}}, { immediate: true })\n`],
        ['    await data.save(\n', '    const saved = await data.save(\n'],
        ['      props.parent,\n    )\n', '      props.parent,\n      props.row ? undefined : savedContext(props.context),\n    )\n'],
        ["    emit('changed')\n    emit('close')\n", "    emit('changed')\n    emit('saved', saved)\n    emit('close')\n"],
        [`:title="editing ? t('${ns}.edit') : t('${ns}.new')"`, `:title="editing ? t('${ns}.edit') : context?.title || t('${ns}.new')"`],
      ]
      const missing = steps.filter(([from]) => !text.includes(from))
      if (missing.length) console.log(`${rel}: add its form settings by hand (context, applyContext, savedContext, saved; docs/guide/10-phone-app.md).`)
      else {
        for (const [from, to] of steps) text = text.replace(from, to)
        // a generated sheet's Label is the generator's (its imports slot): written only when a field draws it
        const label = "import Label from '@/components/ui/Label.vue'\n"
        if (generated && text.split('// @generated:imports begin\n')[0].includes(label)) text = text.replace(label, '').replace('// @generated:imports begin\n', `// @generated:imports begin\n${label}`)
        writeFileSync(p, text)
        added.push(`${rel}: its form settings`)
      }
    }
    const forms = `  // its form, opened with settings by any screen or a link: openForm('${name}.create', { lock: { … } }); \`fixable\` names the\n  // fields that may be locked or hidden and the module each one names (the API's form_context names the same)\n${generated ? '  // @generated:forms begin\n' : ''}  forms: { create: { component: () => import('./screens/${key}Sheet.vue'), title: '${ns}.new', fixable: {} } },\n${generated ? '  // @generated:forms end\n' : ''}`
    const anchor = generated ? '  // @generated:actions end\n' : null
    const m = path.join(dir, 'module.ts')
    const mod = existsSync(m) ? readFileSync(m, 'utf8') : ''
    if (mod && !mod.includes('forms:')) {
      const at = anchor && mod.includes(anchor) ? mod.indexOf(anchor) + anchor.length : mod.indexOf("  // this module as a tab on a parent's record page\n")
      if (at < 0) console.log("module.ts: declare its form by hand (forms: { create: … }).")
      else {
        writeFileSync(m, mod.slice(0, at) + forms + mod.slice(at))
        added.push('module.ts: its form')
      }
    }
  }
  // contract 17: the form's buttons while a save or a delete waits for approval, and a record's top (a document's total)
  {
    const rel = `screens/${key}Sheet.vue`
    const text = existsSync(path.join(dir, rel)) ? readFileSync(path.join(dir, rel), 'utf8') : ''
    const ask = /  const yes = (await ask\(\{.*\}\))\n/.exec(text)?.[0]
    const del = `>{{ t('${ns}.delete') }}</Btn>`
    const save = `>{{ t('${ns}.save') }}</Btn>`
    if (text && !text.includes('useWaits(')) {
      const steps = [
        ["import { useMe } from '@/app/lib/session'\n", "import { useMe } from '@/app/lib/session'\nimport { useWaits } from '@/app/lib/useWaits'\n"],
        ['const { can } = useMe()\n', `const { can } = useMe()\n/** The buttons' words while a save or a delete waits for approval. */\nconst waits = useWaits('${key}', () => !!props.row)\n`],
        [ask, ask && `  // while deleting waits, asking for the approval is the question\n${ask.replace('const yes = ', 'const yes = waits.remove || (').replace(/\n$/, ')\n')}`],
        [del, del.replace('{{ ', '{{ waits.remove ?? ')],
        [save, save.replace('{{ ', '{{ waits.save ?? ')],
      ]
      if (steps.some(([from]) => !from || !text.includes(from))) console.log(`${rel}: add its waiting words by hand (useWaits; docs/guide/10-phone-app.md).`)
      else {
        writeFileSync(path.join(dir, rel), steps.reduce((s, [from, to]) => s.replace(from, () => to), text))
        added.push(`${rel}: its buttons while a save or a delete waits for approval`)
      }
    }
    const detail = path.join(dir, `screens/${key}DetailPage.vue`)
    const pageText = existsSync(detail) ? readFileSync(detail, 'utf8') : ''
    const at = generated ? pageText.indexOf('// @generated:setup end\n') : pageText.indexOf('const actions = useRecordActions')
    if (pageText && !pageText.includes(':top=')) {
      if (at < 0 || !pageText.includes(` module="${key}" :record=`)) console.log(`screens/${key}DetailPage.vue: give RecordPage its \`top\` by hand.`)
      else {
        const own = /const top\b/.test(pageText) ? '' : 'const top = undefined\n'
        writeFileSync(detail, (pageText.slice(0, at) + own + pageText.slice(at)).replace(` module="${key}" :record=`, ` :top="top" module="${key}" :record=`))
        added.push(`screens/${key}DetailPage.vue: its top`)
      }
    }
  }
  console.log(added.length ? `${key} on the phone caught up: ${added.join(', ')}` : `${key} on the phone is up to date.`)
  process.exit(0)
}
for (const [rel, text] of Object.entries(files)) {
  const p = path.join(dir, rel)
  mkdirSync(path.dirname(p), { recursive: true })
  writeFileSync(p, out(text))
}

if (!existsSync(php) || args.includes('--force')) {
  mkdirSync(path.dirname(php), { recursive: true })
  writeFileSync(php, (generated ? (t) => t : (t) => t.replace(SLOT_MARKER, ''))(`<?php

namespace App\\Local\\Modules;

use App\\Local\\LocalModule;

/**
 * ${key} on the phone: the rules a save must pass here, the same as the API's generated services start with.
 * In sync mode the server checks the change again when it arrives; keep the two alike.
 */
class ${key} implements LocalModule
{
    /** The column a record is named by: the Sync page names a waiting change by it. */
    public const LABEL = '${lc}';

    public function rules(string $op): array
    {
        return [
            // @generated:rules begin
            '${lc}' => [$op === 'create' ? 'required' : 'sometimes', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            // @generated:rules end
        ];
    }

    public function saving(array $record, string $op): array
    {
        // @generated:saving begin
        return $record;
        // @generated:saving end
    }
}
`))
}

console.log(`Made the ${key} phone module:\n  src/modules/${name}/ (module.ts, routes.ts, screens/, locales/)\n  app/Local/Modules/${key}.php`)
console.log('Swahili: only the common words are filled; the rest shows in English until you translate them.')
