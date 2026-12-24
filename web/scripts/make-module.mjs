// npm run make:module -- tasks [--key Tasks] [--label Task] [--labels Tasks] [--label-column name] [--scope organization|location|global] [--import] [--generated] [--force | --catch-up]
//
// Writes src/modules/<name>/ for an API module made with `php artisan bootbox:module` (same key): module.ts (it
// registers itself), routes.ts, api.ts, the list page (ListCard), the form dialog (AppDialog with drafts) and
// English and Swahili locales. --scope matches the API module's: `location` adds the location picker its rules
// require. Nothing else is edited: the router and the languages pick the folder up. The page shows
// in the sidebar through the module's own menu entry in its module.json.
import { execFileSync } from 'node:child_process'
import { existsSync, mkdirSync, readdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const args = process.argv.slice(2)
const flag = (name) => {
  const i = args.indexOf(`--${name}`)
  return i >= 0 ? args[i + 1] : undefined
}
const name = args.find((a) => !a.startsWith('--') && !Object.values({ k: flag('key'), l: flag('label'), p: flag('labels'), s: flag('scope'), c: flag('label-column') }).includes(a))
if (!name || !/^[a-z][a-z0-9-]*$/.test(name)) {
  console.error('Usage: npm run make:module -- <kebab-name> [--key StudlyKey] [--label "One record"] [--force]')
  process.exit(1)
}
const studly = name.replace(/(^|-)([a-z0-9])/g, (_, __, c) => c.toUpperCase())
const key = flag('key') ?? studly
const label = flag('label') ?? studly.replace(/s$/, '').replace(/([a-z])([A-Z])/g, '$1 $2')
const labels = flag('labels') ?? `${label}s` // --labels for a plural that is not +s (Currencies)
// the British spelling, which older definitions and generators still pass, means the same scope
const scope = (flag('scope') ?? 'organization').replace('organis', 'organiz')
if (!['organization', 'location', 'global'].includes(scope)) {
  console.error('The scope is organization, location or global, the same as the API module.')
  process.exit(1)
}
const located = scope === 'location'
const generated = args.includes('--generated') // keep the slot markers for a code generator
const lc = flag('label-column') ?? 'name' // the column a record is named by
const lcLabel = lc === 'name' ? 'Name' : lc.replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase())
const lcLabelSw = lc === 'name' ? 'Jina' : lcLabel
const ns = name.replace(/-([a-z0-9])/g, (_, c) => c.toUpperCase()) // locale namespace: camelCase
// the list's Import beside Export (the API module made with --import declares what a file may fill)
const importOf = args.includes('--import') ? ` :import-of="{ module: '${key}', noun: t('${ns}.title') }"` : ''
const SRC = process.env.MAKE_MODULE_SRC ?? join(dirname(fileURLToPath(import.meta.url)), '..', 'src') // tests write elsewhere
/** The product's languages: the folders of the app's words (English and Swahili where there are none, as in a test's folder). */
const LANGUAGES = existsSync(join(SRC, 'app', 'i18n', 'locales')) ? readdirSync(join(SRC, 'app', 'i18n', 'locales')).sort() : ['en', 'sw']
const dir = join(SRC, 'modules', name)
/** the API's CSV reads its headers from the web's words; refresh the API's copy (a new process, so a new module's
 * locales are among the ones it reads). Not for a scaffold written elsewhere (the tests'). */
const refreshExportStrings = () => {
  if (!process.env.MAKE_MODULE_SRC) execFileSync(process.execPath, [join(dirname(fileURLToPath(import.meta.url)), 'export-strings.mjs')], { stdio: 'ignore' })
}

/*
 * --catch-up: a module made before a later generator contract gets the skeleton pieces that contract added, and
 * nothing else changes. Contract 4: the list's Export (ListShare calling GET /<module>/list/export). A piece whose place
 * cannot be found is named, to be added by hand.
 */

/*
 * Contract 10: the details page's locked status (no Edit, a note), Copy link, the Timeline's
 * Updated, a fresh read after an edit; the list's gallery slots; the row's updated_at and updater. Each file's pieces go in
 * together or not at all (a piece not found is named, to add by hand).
 */
function catchUpContract10() {
  const parts = [
    [`pages/${studly}DetailPage.vue`, 'headerLocked', [
      [`const canEdit = computed(() => !auth.viewAs && auth.can('${key}.edit'))\nconst canDelete`, `// A record in a locked status (approved, paid) is not edited; the header's slot says which status locks it\nconst canEdit = computed(() => !auth.viewAs && auth.can('${key}.edit') && !headerLocked.value)\nconst canDelete`],
      [`...(canDelete.value ? [{ id: 'delete', label: t('${ns}.delete'), icon: 'Trash2', destructive: true }] : [])])\n`, `{ id: 'link', label: t('${ns}.copyLink'), icon: 'Link' }, ...(canDelete.value ? [{ id: 'delete', label: t('${ns}.delete'), icon: 'Trash2', destructive: true }] : [])])\n/* Copy link puts the record's address on the clipboard; the rest are its declared actions (Delete opens itself). */\nfunction onMore(item: Parameters<typeof onActionMore>[0]) {\n  if (item.id !== 'link') return void onActionMore(item)\n  void navigator.clipboard?.writeText(location.origin + router.currentRoute.value.fullPath).then(() => toast(t('${ns}.linkCopied'), rec.value?.${lc} ?? '', 'Link'))\n}\n`],
      ['const moreItems = computed(() => [...actionItems.value, ', 'const moreItems = computed(() => [...actionItems.value, '],
      ['// @generated:header end', `/* The locked status's name when the record's status is locked, else null. */\nconst headerLocked = computed<string | null>(() => null)\n// @generated:header end`],
      [`      { icon: 'UserRound', label: t('${ns}.overview.creator'), value: r.creator?.name },\n`, `      { icon: 'UserRound', label: t('${ns}.overview.creator'), value: r.creator?.name },\n      // changed after it was made: when, and by whom\n      { icon: 'CalendarClock', label: t('${ns}.columns.updated'), value: r.updated_at && r.updated_at !== r.created_at ? day(r.updated_at) : null },\n      { icon: 'UserRound', label: t('${ns}.overview.updater'), value: r.updated_at !== r.created_at ? r.updater?.name : null },\n`],
      [`    onSaved: (saved: ${studly}Row) => {\n      rec.value = saved\n`, `    onSaved: () => {\n      // the page's own view of it again: the form's answer is the bare record, without who made or changed it\n      void load(true)\n`],
      ['    @more="onActionMore"\n', '    @more="onMore"\n'],
      [`      toast(t('${ns}.form.updated'), '', 'CircleCheck')`, `      toast(t('${ns}.form.updated'), rec.value?.${lc} ?? '', 'CircleCheck')`],
      [`:variant="a.danger ? 'destructive' : 'outline'" @click="runAction(a.key)">`, `:variant="a.danger ? 'destructive' : a === actionButtons.find((x) => !x.danger) ? 'default' : 'outline'" @click="runAction(a.key)">`],
      [`const canDelete = computed(() => !auth.viewAs && auth.can('${key}.delete'))\n\nconst tabs`, `const canDelete = computed(() => !auth.viewAs && auth.can('${key}.delete') && !headerLocked.value)\n\nconst tabs`],
      [`    <template #default="{ tab: current }">\n`, `    <template #default="{ tab: current }">\n      <p v-if="headerLocked" class="flex items-center gap-2 rounded-lg border bg-muted/40 px-3 py-2 text-sm text-muted-foreground" data-testid="locked-note"><Icon name="Lock" :size="14" class="shrink-0" />{{ t('${ns}.locked', { status: headerLocked }) }}</p>\n`],
    ]],
    [`pages/${studly}Page.vue`, 'gallery', [
      ["const quick = useQuickFilter(LS, quickFilter() || 'none')\n", "const quick = useQuickFilter(LS, quickFilter() || 'none')\n/* A gallery (\"list\": \"grid\") shows its records as thumbnails, not rows. */\n// @generated:list-as begin\nconst gallery: boolean = false\n// @generated:list-as end\n"],
      ['      <ListRows v-if="LS.rows.value.length" :list="LS"', '      <!-- @generated:gallery begin -->\n      <!-- @generated:gallery end -->\n      <ListRows v-if="LS.rows.value.length && !gallery" :list="LS"'],
      ['      <EmptyState v-else variant="list"', '      <EmptyState v-else-if="!LS.rows.value.length" variant="list"'],
      [`    onSaved: () => {\n      toast(t(row ? '${ns}.form.updated' : '${ns}.form.created'), '', 'CircleCheck')`, `    onSaved: (saved: ${studly}Row) => {\n      // The toast names the record in words ("Task created · Inspect the roof")\n      toast(t(row ? '${ns}.form.updated' : '${ns}.form.created'), saved.${lc}, 'CircleCheck')`],
      ['const tabs = computed(() => (quickFilter() ? quickTabs() : undefined))\n', `/* A row in a locked status (approved, paid) has no Edit or Delete; the server refuses both. */\n// @generated:row-lock begin\nconst rowLocked: (row: ${studly}Row) => boolean = () => false\n// @generated:row-lock end\nconst tabs = computed(() => (quickFilter() ? quickTabs() : undefined))\n`],
      [`          <Button v-if="canEdit" variant="ghost" size="icon" :aria-label="t('${ns}.edit')" @click="openForm(row)">`, `          <Button v-if="canEdit && !rowLocked(row)" variant="ghost" size="icon" :aria-label="t('${ns}.edit')" @click="openForm(row)">`],
      [`          <Button v-if="canDelete" variant="ghost" size="icon" :aria-label="t('${ns}.delete')" @click="remove(row)">`, `          <Button v-if="canDelete && !rowLocked(row)" variant="ghost" size="icon" :aria-label="t('${ns}.delete')" @click="remove(row)">`],
    ]],
    ['api.ts', 'updater?:', [['  creator?: { name: string } | null\n', '  updated_at?: string | null\n  creator?: { name: string } | null\n  updater?: { name: string } | null\n']]],
  ]
  for (const [rel, done, steps] of parts) {
    const file = join(dir, rel)
    if (!existsSync(file)) continue
    let text = readFileSync(file, 'utf8')
    if (text.includes(done)) continue
    const missing = steps.filter(([from]) => !text.includes(from))
    if (missing.length) {
      console.log(`${rel}: contract 10's pieces not placed (add them by hand): ${missing.map(([from]) => JSON.stringify(from.split('\n')[0])).join(', ')}`)
      continue
    }
    for (const [from, to] of steps) text = text.replace(from, to)
    writeFileSync(file, text)
    console.log(`${key} on the web caught up: ${rel} (contract 10)`)
  }
  // the strings these pieces use
  for (const lang of existsSync(join(dir, 'locales')) ? readdirSync(join(dir, 'locales')) : []) {
    const file = join(dir, 'locales', lang, `${ns}.json`)
    if (!existsSync(file)) continue
    const sw = lang === 'sw' // the generator writes Swahili; another language gets the English to translate
    const j = JSON.parse(readFileSync(file, 'utf8'))
    j.copyLink ??= sw ? 'Nakili kiungo' : 'Copy link'
    j.linkCopied ??= sw ? 'Kiungo kimenakiliwa' : 'Link copied'
    j.locked ??= sw ? '{status}: haihaririwi wala kufutwa tena.' : `This ${label.toLowerCase()} is {status}: it can no longer be edited or deleted.`
    j.overview = { ...(j.overview ?? {}), updater: j.overview?.updater ?? (sw ? 'Aliyebadilisha' : 'Updated by') }
    j.columns = { ...(j.columns ?? {}), updated: j.columns?.updated ?? (sw ? 'Ilibadilishwa' : 'Updated') }
    writeFileSync(file, `${JSON.stringify(j, null, 2)}\n`)
  }
}
/*
 * Contract 13: the shared page widths (page-wide, page-detail) and, on an empty list that nothing narrows, the
 * first record's button. Each piece on its own; one not found is named (the module still builds without it).
 */
function catchUpContract13() {
  const pieces = [
    [`pages/${studly}Page.vue`, "'page-wide'", "!parent && 'mx-auto max-w-[1000px]'", "!parent && 'page-wide'"],
    [`pages/${studly}Page.vue`, 'const firstOne', `/* A row opens the ${label.toLowerCase()}'s details page. */`, `/* Nothing here yet, and nothing narrows the list (contract 13): the empty list offers the first one too. A search, a filter\n   or a quick tab that matches nothing doesn't. */\nconst firstOne = computed(() => (canCreate.value && !LS.search.value && !LS.activeCount.value ? { label: t('${ns}.new'), icon: 'Plus', onClick: () => openForm() } : undefined))\n\n/* A row opens the ${label.toLowerCase()}'s details page. */`],
    [`pages/${studly}Page.vue`, ':action="firstOne"', `:title="t('${ns}.empty')" />`, `:title="t('${ns}.empty')" :action="firstOne" />`],
    [`pages/${studly}DetailPage.vue`, 'page-detail grid', 'class="mx-auto grid max-w-[1200px] gap-4" role="status"', 'class="page-detail grid gap-4" role="status"'],
  ]
  for (const [rel, done, from, to] of pieces) {
    const file = join(dir, rel)
    if (!existsSync(file)) continue
    const text = readFileSync(file, 'utf8')
    if (text.includes(done)) continue
    if (!text.includes(from)) {
      console.log(`${rel}: contract 13's ${done} not placed (add it by hand)`)
      continue
    }
    writeFileSync(file, text.replace(from, to))
    console.log(`${key} on the web caught up: ${rel}: ${done} (contract 13)`)
  }
}
/*
 * Contract 15: the form is drawn by FormHost, which closes it from its footer and keeps its draft on every close
 * ("Kept as a draft"); its status sits in the footer's middle and it has no Cancel of its own. It reads the settings it
 * was opened with (openForm('<module>.create', …) or ?form=<module>.create): a new one starts from what was
 * prefilled, a save sends the context so the server checks fixed fields again, and the module declares the form.
 * The form's pieces go in together or not at all; the module's declaration on its own.
 */
function catchUpContract15() {
  const form = [
    ["import { AppDialog } from '@/components/ui/dialog'\n", "import { FormHost, useFormContext } from '@/components/app/forms'\nimport type { FormContext } from '@/app/forms'\n"],
    [`onSaved?: (row: ${studly}Row) => void }>()`, `onSaved?: (row: ${studly}Row) => void; page?: boolean; context?: FormContext }>()\n// the settings it was opened with (openForm): what was prefilled, and the fixed fields the server checks again on save\nconst fc = useFormContext(() => props.context)`],
    ['const errors = ref<Record<string, string[]>>({})', '// a new one starts from what its link prefilled\nif (!props.row) Object.assign(form, fc.context.value.prefill)\nconst errors = ref<Record<string, string[]>>({})'],
    ['const body = { ...payload()', 'const body = { ...payload(), ...fc.body()'],
    [`<AppDialog :open="open" :title="t(row ? '${ns}.form.editTitle' : '${ns}.form.newTitle')"`, `<FormHost :open="open" :page="page" :context="context" :draft="draft" :title="row ? t('${ns}.form.editTitle') : fc.title(t('${ns}.form.newTitle'))"`],
    [`    <template #footer>\n      <DraftStatus :draft="draft" />\n      <Button variant="outline" @click="emit('update:open', false)">{{ t('common.cancel') }}</Button>\n`, '    <template #status><DraftStatus :draft="draft" /></template>\n    <template #footer>\n'],
    ['  </AppDialog>\n', '  </FormHost>\n'],
  ]
  const rel = `pages/${studly}FormDialog.vue`
  const file = join(dir, rel)
  if (existsSync(file)) {
    const text = readFileSync(file, 'utf8')
    const missing = form.filter(([from]) => !text.includes(from))
    if (text.includes('<FormHost')) {
      // done before
    } else if (missing.length) {
      console.log(`${rel}: contract 15's pieces not placed (add them by hand): ${missing.map(([from]) => JSON.stringify(from.split('\n')[0])).join(', ')}`)
    } else {
      writeFileSync(file, form.reduce((t, [from, to]) => t.replace(from, to), text))
      console.log(`${key} on the web caught up: ${rel} (contract 15)`)
    }
  }
  const mod = join(dir, 'module.ts')
  const page = `  page: () => import('@/modules/${name}/pages/${studly}DetailPage.vue'),\n`
  if (existsSync(mod)) {
    const text = readFileSync(mod, 'utf8')
    if (text.includes('forms:')) return
    if (!text.includes(page)) {
      console.log(`module.ts: contract 15's forms not placed (add them by hand)`)
      return
    }
    writeFileSync(mod, text.replace(page, `${page}${FORMS_DECL}`))
    console.log(`${key} on the web caught up: module.ts: forms (contract 15)`)
  }
}
const FORMS_DECL = `  // openForm('${name}.create', { prefill }) and ?form=${name}.create open the form from anywhere.\n  forms: { create: { component: () => import('@/modules/${name}/pages/${studly}FormDialog.vue'), title: '${ns}.form.newTitle' } },\n`
if (existsSync(dir) && args.includes('--catch-up')) {
  catchUpContract10()
  catchUpContract13()
  catchUpContract15()
  const page = join(dir, 'pages', `${studly}Page.vue`)
  let text = existsSync(page) ? readFileSync(page, 'utf8') : ''
  const steps = [
    ["import { ListCard, ListRows, useQuickFilter, type ListColumn, type QuickTab } from '@/components/app/list-card'", "import { ListCard, ListRows, ListShare, exportListFile, useQuickFilter, type ListColumn, type QuickTab } from '@/components/app/list-card'"],
    [`const canCreate = computed(() => !auth.viewAs && auth.can('${key}.create'))`, `/* Export: the whole view as CSV, built by the API; not on a parent's tab, whose rows are the parent's. */\nconst exportRows = () => exportListFile(\`\${${ns}Api.listPath}/export\`, LS)\n\nconst canCreate = computed(() => !auth.viewAs && auth.can('${key}.create'))`],
    ['      <template #actions><Button v-if="canCreate" size="sm" @click="openForm()">', '      <template #actions><ListShare v-if="!parent" :export-fn="exportRows" /><Button v-if="canCreate" size="sm" @click="openForm()">'],
  ]
  if (text === '' || text.includes('exportRows')) {
    console.log(text === '' ? `pages/${studly}Page.vue is missing: nothing to catch up.` : `${key} on the web is up to date.`)
  } else if (steps.every(([from]) => text.includes(from))) {
    for (const [from, to] of steps) text = text.replace(from, to)
    writeFileSync(page, text)
    refreshExportStrings()
    console.log(`${key} on the web caught up: pages/${studly}Page.vue: the list's Export`)
  } else {
    console.log(`pages/${studly}Page.vue: add the list's Export by hand (ListShare with exportListFile('/${name}/list/export', LS) in the ListCard's #actions).`)
  }
  process.exit(0)
}

if (existsSync(dir)) {
  if (!args.includes('--force')) {
    console.error(`src/modules/${name} exists (use --force to replace it).`)
    process.exit(1)
  }
  rmSync(dir, { recursive: true })
}

const files = {
  'module.ts': `import { defineModule, type ModuleTab } from '@/app/modules'
import { routes } from './routes'
// @generated:imports begin
// @generated:imports end

/** The ${label.toLowerCase()}'s tabs: a link can open any of them, in a record dialog, from any module. */
const tabs = [
  { key: 'overview', label: '${ns}.tabs.overview' },
  // @generated:tabs begin
  // @generated:tabs end
  { key: 'history', label: '${ns}.tabs.history' },
] as const satisfies readonly ModuleTab[]

declare module '@/app/modules' {
  interface RecordTabMap {
    ${key}: (typeof tabs)[number]['key']
  }
}
// @generated:declarations begin
// @generated:declarations end

export default defineModule({
  key: '${key}',
  routes,
  // a link to a ${label.toLowerCase()} anywhere opens its details page in a record dialog.
  path: '${name}',
  label: '${ns}.record',
  tabs,
  page: () => import('@/modules/${name}/pages/${studly}DetailPage.vue'),
  // openForm('${name}.create', { prefill }) and ?form=${name}.create open the form from anywhere.
  forms: { create: { component: () => import('@/modules/${name}/pages/${studly}FormDialog.vue'), title: '${ns}.form.newTitle' } },
  // @generated:actions begin
  // @generated:actions end
  // @generated:extra-tabs begin
  // @generated:extra-tabs end
})
`,
  'routes.ts': `import type { RouteRecordRaw } from 'vue-router'

/** The ${key} module's pages, under /:org. The sidebar link comes from the API module's module.json "menu". */
export const routes: RouteRecordRaw[] = [
  {
    path: '${name}',
    name: '${name}',
    component: () => import('@/modules/${name}/pages/${studly}Route.vue'),
    meta: { label: '${ns}.title', search: { mode: 'list', placeholder: '${ns}.search.placeholder', label: '${ns}.search.label', noun: '${ns}.search.noun', nounOne: '${ns}.search.nounOne' } },
  },
  {
    path: '${name}/:uuid',
    name: '${name}-detail',
    component: () => import('@/modules/${name}/pages/${studly}DetailRoute.vue'),
    meta: { label: '${ns}.title', search: { mode: 'parent', placeholder: '${ns}.search.placeholder', label: '${ns}.search.label', parent: '${name}', parentRoute: '${name}' } },
  },
]
`,
  'api.ts': `import type { ChildParent } from '@/app/modules'
import { api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'
// @generated:imports begin
// @generated:imports end

/** One ${label.toLowerCase()} as the API sends it (/${name}/…). */
export interface ${studly}Row {
  uuid: string
  // @generated:row begin
  ${lc}: string
  description: string | null
  // @generated:row end
  created_at: string | null
  updated_at?: string | null
  creator?: { name: string } | null
  updater?: { name: string } | null${located ? '\n  location_id: number' : ''}
}
// @generated:types begin
// @generated:types end
export interface ${studly}Input {
  // @generated:input begin
  ${lc}: string
  description?: string | null
  // @generated:input end${located ? '\n  location_id: number' : ''}
}

/** under a parent's child tab the same calls go through its routes (/{parent path}/{uuid}/{tab key}/…). */
export const ${ns}Base = (parent?: ChildParent) => (parent ? \`/\${parent.path}/\${parent.uuid}/\${parent.key}\` : '/${name}')

export const ${ns}Api = {
  listPath: '/${name}/list',
  view: async (uuid: string) => payload<${studly}Row>(await api(\`/${name}/\${uuid}/view\`)),
  create: async (body: ${studly}Input, parent?: ChildParent) => payload<${studly}Row>(await api(\`\${${ns}Base(parent)}/create\`, { method: 'POST', body })),
  edit: async (uuid: string, body: Partial<${studly}Input>, parent?: ChildParent) => payload<${studly}Row>(await api(\`\${${ns}Base(parent)}/\${uuid}/edit\`, { method: 'PUT', body })),
  // @generated:api begin
  // @generated:api end
}
`,
  [`pages/${studly}Route.vue`]: `<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import ${studly}Page from '@/modules/${name}/pages/${studly}Page.vue'
</script>

<template>
  <AccessGate segment="${name}"><${studly}Page /></AccessGate>
</template>
`,
  [`pages/${studly}Page.vue`]: `<script setup lang="ts">
import { DeleteDialog } from '@/components/app/delete-dialog'
import { ListCard, ListRows, ListShare, exportListFile, useQuickFilter, type ListColumn, type QuickTab } from '@/components/app/list-card'
import { useDeclaredBatch } from '@/components/app/record-actions'
import { EmptyState } from '@/components/app/states'
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { useListQuery } from '@/app/composables/useListQuery'
import { openModal } from '@/app/composables/useModal'
import { intl } from '@/app/i18n'
import { orgPath } from '@/app/lib/menus'
import type { ChildParent } from '@/app/modules'
import { useAuthStore } from '@/app/stores/auth'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { ${ns}Api, ${ns}Base, type ${studly}Row } from '@/modules/${name}/api'
import ${studly}FormDialog from '@/modules/${name}/pages/${studly}FormDialog.vue'
// @generated:imports begin
// @generated:imports end

/* /:org/${name}: one ListCard. Search, sort, filters and the page are in the link. */
/* given \`parent\`, this is a parent's child tab: its rows only, through the parent's routes, with its own search
   and no heading; a new record is created with the parent locked. */
const props = defineProps<{ parent?: ChildParent }>()
const { t, locale } = useI18n()
const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const LS = useListQuery<${studly}Row>(props.parent ? \`\${${ns}Base(props.parent)}/list\` : ${ns}Api.listPath, {
  local: props.parent ? true : undefined,
  searchParam: props.parent ? 'q' : undefined,
  noun: t('${ns}.search.noun'),
  sorts: [
    { value: 'created_at', label: t('${ns}.sorts.newest') },
    // @generated:sorts begin
    { value: '${lc}', label: t('${ns}.sorts.${lc}') },
    // @generated:sorts end
  ],
  defaultSort: 'created_at',
  defaultOrder: 'desc',
  perPage: 25,
})

/* Quick tabs: one filter's values as tabs, in step with the Filters dialog. None until the module has a
   status: then the filter's key and its tabs, with their counts. */
// @generated:tabs begin
const quickFilter = (): string => ''
const quickTabs = (): QuickTab[] => []
// @generated:tabs end
/* A row in a locked status (approved, paid) has no Edit or Delete; the server refuses both. */
// @generated:row-lock begin
const rowLocked: (row: ${studly}Row) => boolean = () => false
// @generated:row-lock end
const tabs = computed(() => (quickFilter() ? quickTabs() : undefined))
const quick = useQuickFilter(LS, quickFilter() || 'none')
/* A gallery ("list": "grid") shows its records as thumbnails, not rows. */
// @generated:list-as begin
const gallery: boolean = false
// @generated:list-as end

const day = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString(intl(locale.value), { day: 'numeric', month: 'short', year: 'numeric' }) : '')
const columns = computed<ListColumn<${studly}Row>[]>(() => [
  // @generated:columns begin
  { key: '${lc}', label: t('${ns}.columns.${lc}'), identity: true, priority: 1, min: 220, sort: '${lc}', text: (r) => r.${lc} },
  { key: 'description', label: t('${ns}.columns.description'), priority: 3, min: 200, fold: 'meta', muted: true, text: (r) => r.description ?? '' },
  { key: 'created', label: t('${ns}.columns.created'), priority: 2, min: 120, fold: 'meta', sort: 'created_at', text: (r) => day(r.created_at) },
  // @generated:columns end
])

// The tab's own search box: typing is local and debounced into the list.
const searchText = ref(LS.search.value)
let searchTimer: ReturnType<typeof setTimeout> | null = null
watch(LS.search, (v) => {
  if (!searchTimer) searchText.value = v
})
function onSearch(v: string) {
  searchText.value = v
  if (searchTimer) clearTimeout(searchTimer)
  const commit = () => {
    searchTimer = null
    void LS.setSearch(v)
  }
  if (v === '') commit()
  else searchTimer = setTimeout(commit, 250)
}
onBeforeUnmount(() => {
  if (searchTimer) clearTimeout(searchTimer)
})
// On a child tab the column that shows the parent says the same thing on every row.
const shown = computed(() => (props.parent?.column ? columns.value.filter((c) => c.key !== props.parent?.column) : columns.value))

/* the declared actions marked bulk, on the batch bar (not on a parent's tab) */
useDeclaredBatch(LS, { module: '${key}', path: '${name}', noun: '${labels.toLowerCase()}', usable: () => !props.parent })

/* Export: the whole view as CSV, built by the API; not on a parent's tab, whose rows are the parent's. */
const exportRows = () => exportListFile(\`\${${ns}Api.listPath}/export\`, LS)

const canCreate = computed(() => !auth.viewAs && auth.can('${key}.create'))
const canEdit = computed(() => !auth.viewAs && auth.can('${key}.edit'))
const canDelete = computed(() => !auth.viewAs && auth.can('${key}.delete'))

/* Nothing here yet, and nothing narrows the list (contract 13): the empty list offers the first one too. A search, a filter
   or a quick tab that matches nothing doesn't. */
const firstOne = computed(() => (canCreate.value && !LS.search.value && !LS.activeCount.value ? { label: t('${ns}.new'), icon: 'Plus', onClick: () => openForm() } : undefined))

/* A row opens the ${label.toLowerCase()}'s details page. */
const openRow = (row: ${studly}Row) => void router.push(orgPath(String(route.params.org), \`/${name}/\${row.uuid}\`))

function openForm(row?: ${studly}Row) {
  openModal(${studly}FormDialog, {
    row,
    parent: props.parent,
    onSaved: (saved: ${studly}Row) => {
      // The toast names the record in words ("Task created · Inspect the roof")
      toast(t(row ? '${ns}.form.updated' : '${ns}.form.created'), saved.${lc}, 'CircleCheck')
      void LS.load()
    },
  })
}
/* Delete through the gate: the dialog runs GET /${name}/{uuid}/delete/check, lists what still needs the record
   and deletes once YES is typed; the API runs the same check before it deletes. */
function remove(row: ${studly}Row) {
  openModal(DeleteDialog, {
    name: row.${lc},
    module: ${ns}Base(props.parent).slice(1),
    uuid: row.uuid,
    onDeleted: () => {
      toast(t('${ns}.deleted'), row.${lc}, 'Trash2')
      void LS.load()
    },
  })
}
</script>

<template>
  <!-- on a parent's tab as wide as its Overview; on its own page, a list's width -->
  <div :class="['grid grid-cols-[minmax(0,1fr)] gap-4', !parent && 'page-wide']">
    <div v-if="!parent">
      <h2 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ t('${ns}.title') }}</h2>
      <p class="text-sm text-muted-foreground">{{ t('${ns}.subtitle') }}</p>
    </div>
    <ListCard v-model:quick="quick" :list="LS" :tabs="tabs" :search="parent ? searchText : undefined" :refresh="!parent" @update:search="onSearch">
      <template #actions><ListShare v-if="!parent" :export-fn="exportRows"${importOf} /><Button v-if="canCreate" size="sm" @click="openForm()"><Icon name="Plus" :size="15" />{{ t('${ns}.new') }}</Button></template>
      <!-- @generated:gallery begin -->
      <!-- @generated:gallery end -->
      <ListRows v-if="LS.rows.value.length && !gallery" :list="LS" :rows="LS.rows.value" :columns="shown" :row-key="(r) => r.uuid" :actions-width="96" @open="openRow">
        <!-- @generated:cells begin -->
        <!-- @generated:cells end -->
        <template #actions="{ row }">
          <!-- @generated:row-actions begin -->
          <!-- @generated:row-actions end -->
          <Button v-if="canEdit && !rowLocked(row)" variant="ghost" size="icon" :aria-label="t('${ns}.edit')" @click="openForm(row)"><Icon name="Pencil" :size="15" /></Button>
          <Button v-if="canDelete && !rowLocked(row)" variant="ghost" size="icon" :aria-label="t('${ns}.delete')" @click="remove(row)"><Icon name="Trash2" :size="15" /></Button>
        </template>
      </ListRows>
      <EmptyState v-else-if="!LS.rows.value.length" variant="list" icon="Inbox" :title="t('${ns}.empty')" :action="firstOne" />
    </ListCard>
  </div>
</template>
`,
  [`pages/${studly}DetailRoute.vue`]: `<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import ${studly}DetailPage from '@/modules/${name}/pages/${studly}DetailPage.vue'
</script>

<template>
  <AccessGate><${studly}DetailPage /></AccessGate>
</template>
`,
  [`pages/${studly}DetailPage.vue`]: `<script setup lang="ts">
import { FactSections, type FactSection } from '@/components/app/facts'
import { CoreModulePage, useExtraTabs, useTabQuery, type Crumb, type DetailsTab, type StatusPill } from '@/components/app/module-page'
import { useRecordActions } from '@/components/app/record-actions'
import { Skeleton } from '@/components/app/states'
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { openModal } from '@/app/composables/useModal'
import { usePageTitle } from '@/app/composables/usePageTitle'
import { intl } from '@/app/i18n'
import { ApiError } from '@/app/lib/api'
import { orgPath } from '@/app/lib/menus'
import { useAuthStore } from '@/app/stores/auth'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter, type RouteLocationRaw } from 'vue-router'
import { ${ns}Api, type ${studly}Row } from '@/modules/${name}/api'
import ${studly}FormDialog from '@/modules/${name}/pages/${studly}FormDialog.vue'
// @generated:imports begin
// @generated:imports end

/*
 * /:org/${name}/:uuid: one ${label.toLowerCase()}. Overview and History in ?tab=; Edit opens the form, Delete is in More.
 * Also the page a record dialog draws: with \`embedId\` it shows only the open tab and tells the dialog its name
 * and tabs (\`meta\`, \`tabs\`).
 */
const props = defineProps<{ uuid?: string; embedId?: string; embedTab?: string }>()
const emit = defineEmits<{ 'update:embedTab': [tab: string]; tabs: [tabs: DetailsTab[]]; meta: [meta: { title: string }] }>()
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const embedded = computed(() => !!props.embedId)
const uuid = computed(() => props.uuid ?? props.embedId ?? String(route.params.uuid ?? ''))
const listPath = computed(() => orgPath(String(route.params.org), '/${name}'))

const rec = ref<${studly}Row | null>(null)
const loading = ref(false)
const failed = ref<null | 403 | 404 | 0>(null)
const updatedAt = ref(Date.now())
let ctrl: AbortController | null = null

async function load(keep = true) {
  ctrl?.abort()
  const c = (ctrl = new AbortController())
  loading.value = true
  if (!keep) rec.value = null
  try {
    const res = await ${ns}Api.view(uuid.value)
    if (c.signal.aborted) return
    rec.value = res
    failed.value = null
    updatedAt.value = Date.now()
  } catch (e) {
    if (c.signal.aborted) return
    failed.value = e instanceof ApiError && (e.status === 403 || e.status === 404) ? (e.status as 403 | 404) : 0
  } finally {
    if (ctrl === c) loading.value = false
  }
}
watch(uuid, () => void load(false), { immediate: true })
onBeforeUnmount(() => ctrl?.abort())

usePageTitle(() => (embedded.value ? null : rec.value?.${lc}))
watch(
  () => rec.value?.${lc},
  (name) => name && embedded.value && emit('meta', { title: name }),
  { immediate: true },
)

// A record in a locked status (approved, paid) is not edited; the header's slot says which status locks it
const canEdit = computed(() => !auth.viewAs && auth.can('${key}.edit') && !headerLocked.value)
const canDelete = computed(() => !auth.viewAs && auth.can('${key}.delete') && !headerLocked.value)

const tabs = useExtraTabs('${key}', (): DetailsTab[] => [
  { key: 'overview', label: t('${ns}.tabs.overview') },
  // @generated:own-tabs begin
  // @generated:own-tabs end
  { key: 'history', label: t('${ns}.tabs.history') },
])
const urlTab = useTabQuery(() => tabs.value.map((x) => x.key))
const tab = computed({
  get: () => (embedded.value ? (props.embedTab ?? 'overview') : urlTab.value),
  set: (v: string) => (embedded.value ? emit('update:embedTab', v) : (urlTab.value = v)),
})
watch(tabs, (list) => embedded.value && emit('tabs', list), { immediate: true })

const breadcrumb = computed<Crumb[]>(() => (rec.value ? [{ label: t('${ns}.title'), to: listPath.value }, { label: rec.value.${lc} }] : []))
/* the record's declared actions (module.ts "actions"): buttons beside Edit, items in More. */
const { header: actionButtons, more: actionItems, run: runAction, onMore: onActionMore } = useRecordActions<${studly}Row>({
  module: '${key}',
  path: '${name}',
  record: () => rec.value,
  name: (r) => r.${lc},
  // the page's own view of it (relations included), not the action's bare record
  done: () => void load(true),
})
const moreItems = computed(() => [...actionItems.value, { id: 'link', label: t('${ns}.copyLink'), icon: 'Link' }, ...(canDelete.value ? [{ id: 'delete', label: t('${ns}.delete'), icon: 'Trash2', destructive: true }] : [])])
/* Copy link puts the record's address on the clipboard; the rest are its declared actions (Delete opens itself). */
function onMore(item: Parameters<typeof onActionMore>[0]) {
  if (item.id !== 'link') return void onActionMore(item)
  void navigator.clipboard?.writeText(location.origin + router.currentRoute.value.fullPath).then(() => toast(t('${ns}.linkCopied'), rec.value?.${lc} ?? '', 'Link'))
}

// @generated:setup begin
// @generated:setup end
/* The header's icon and status pill. */
// @generated:header begin
const headerIcon = 'Circle'
const headerStatus = computed<StatusPill | null>(() => null)
/* The header's code (its number) and meta line (a document's total). */
const headerCode: string | undefined = undefined
const headerMeta = computed<string | null>(() => null)
/* The locked status's name when the record's status is locked, else null. */
const headerLocked = computed<string | null>(() => null)
// @generated:header end

const day = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString(intl(locale.value), { day: 'numeric', month: 'short', year: 'numeric' }) : '')
/**
 * The Overview: sections of related fields, each a card; an empty optional field is left out, and so is a
 * section with nothing to show. A related record shows as its link. The Timeline is always last.
 */
const sections = computed<FactSection[]>(() => {
  const r = rec.value
  if (!r) return []
  return [
    // @generated:overview begin
    { key: 'notes', title: t('${ns}.sections.notes'), facts: [{ icon: 'AlignLeft', label: t('${ns}.columns.description'), value: r.description, long: true }] },
    // @generated:overview end
    { key: 'timeline', title: t('${ns}.sections.timeline'), facts: [
      { icon: 'CalendarPlus', label: t('${ns}.columns.created'), value: day(r.created_at), required: true },
      { icon: 'UserRound', label: t('${ns}.overview.creator'), value: r.creator?.name },
      // changed after it was made: when, and by whom
      { icon: 'CalendarClock', label: t('${ns}.columns.updated'), value: r.updated_at && r.updated_at !== r.created_at ? day(r.updated_at) : null },
      { icon: 'UserRound', label: t('${ns}.overview.updater'), value: r.updated_at !== r.created_at ? r.updater?.name : null },
    ] },
  ]
})

function edit() {
  const r = rec.value
  if (!r) return
  openModal(${studly}FormDialog, {
    row: r,
    onSaved: () => {
      // the page's own view of it again: the form's answer is the bare record, without who made or changed it
      void load(true)
      updatedAt.value = Date.now()
      toast(t('${ns}.form.updated'), rec.value?.${lc} ?? '', 'CircleCheck')
    },
  })
}
function onDeleted() {
  toast(t('${ns}.deleted'), rec.value?.${lc} ?? '', 'Trash2')
  void router.push(listPath.value)
}
const navigate = (to: RouteLocationRaw) => void router.push(to)
</script>

<template>
  <div v-if="failed !== null && !rec" class="mx-auto grid max-w-md place-items-center gap-2 py-16 text-center">
    <span class="grid h-12 w-12 place-items-center rounded-full bg-muted"><Icon name="SearchX" :size="22" class="text-muted-foreground" /></span>
    <h2 class="text-lg font-semibold">{{ t('${ns}.page.notFound') }}</h2>
    <p class="text-sm text-muted-foreground">{{ failed === 0 ? t('${ns}.page.failed') : t('${ns}.page.notFoundHelp') }}</p>
    <Button class="mt-2" variant="outline" @click="navigate(listPath)"><Icon name="ArrowLeft" :size="14" />{{ t('${ns}.page.all') }}</Button>
  </div>
  <div v-else-if="!rec" class="page-detail grid gap-4" role="status" :aria-label="t('${ns}.page.loading')">
    <Skeleton class="h-6 w-64" /><Skeleton class="h-11 w-96" /><Skeleton class="h-40 w-full" />
  </div>
  <CoreModulePage
    v-else
    :tabs="tabs"
    record-module="${key}"
    :active-tab="tab"
    :bare="embedded"
    :endpoint="\`/${name}/\${rec.uuid}/activity\`"
    :record="rec"
    :breadcrumb="breadcrumb"
    :title="rec.${lc}"
    :icon="headerIcon"
    :status="headerStatus"
    :code="headerCode"
    :updated-at="updatedAt"
    :refreshing="loading"
    :more-items="moreItems"
    module="${name}"
    :uuid="rec.uuid"
    @update:active-tab="tab = $event"
    @refresh="load(true)"
    @navigate="navigate"
    @deleted="onDeleted"
    @more="onMore"
  >
    <template v-if="headerMeta" #meta><span class="tnum font-medium text-foreground" data-testid="header-meta">{{ headerMeta }}</span></template>
    <template #actions>
      <Button v-for="a in actionButtons" :key="a.key" :variant="a.danger ? 'destructive' : a === actionButtons.find((x) => !x.danger) ? 'default' : 'outline'" @click="runAction(a.key)"><Icon :name="a.icon ?? 'Zap'" :size="14" />{{ t(a.label) }}</Button>
      <Button v-if="canEdit" variant="outline" @click="edit"><Icon name="Pencil" :size="14" />{{ t('${ns}.edit') }}</Button>
    </template>
    <template #default="{ tab: current }">
      <p v-if="headerLocked" class="flex items-center gap-2 rounded-lg border bg-muted/40 px-3 py-2 text-sm text-muted-foreground" data-testid="locked-note"><Icon name="Lock" :size="14" class="shrink-0" />{{ t('${ns}.locked', { status: headerLocked }) }}</p>
      <div v-if="current === 'overview'" class="grid gap-4">
        <FactSections :sections="sections" />
        <!-- @generated:overview-extra begin -->
        <!-- @generated:overview-extra end -->
      </div>
      <!-- @generated:tab-bodies begin -->
      <!-- @generated:tab-bodies end -->
    </template>
  </CoreModulePage>
</template>
`,
  [`pages/${studly}FormDialog.vue`]: `<script setup lang="ts">
import { DraftBanner, DraftStatus } from '@/components/app/drafts'
import { provideUploads } from '@/components/app/media'
import { Field } from '@/components/ui/field'
import { Button } from '@/components/ui/button'
import { FormHost, useFormContext } from '@/components/app/forms'
import type { FormContext } from '@/app/forms'
${located ? "import { ApiSelect } from '@/components/app/api-select'\n" : ''}import { useFormDraft } from '@/app/composables/useDraft'
import { ApiError } from '@/app/lib/api'
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ChildParent } from '@/app/modules'
import { ${ns}Api, type ${studly}Row } from '@/modules/${name}/api'
// @generated:imports begin
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
// @generated:imports end

/* New / edit ${label.toLowerCase()}: a form keeps a draft while typed, and a server error lands on its field. */
const props = defineProps<{ open?: boolean; row?: ${studly}Row; parent?: ChildParent; onSaved?: (row: ${studly}Row) => void; page?: boolean; context?: FormContext }>()
// the settings it was opened with (openForm): what was prefilled, and the fixed fields the server checks again on save
const fc = useFormContext(() => props.context)
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()
// @generated:setup begin
// @generated:setup end

const form = reactive({
  // @generated:state begin
  ${lc}: props.row?.${lc} ?? '',
  description: props.row?.description ?? '',
  // @generated:state end
${located ? '  location_id: (props.row?.location_id ?? null) as number | null,\n' : ''}})
// a new one starts from what its link prefilled
if (!props.row) Object.assign(form, fc.context.value.prefill)
const errors = ref<Record<string, string[]>>({})
/* The dialog's width (a priced document's lines want the widest). */
// @generated:size begin
const size = 'md'
// @generated:size end
const saving = ref(false)
// It is not saved while one of its files is still uploading (it would be saved without it)
const uploads = provideUploads()

const draft = useFormDraft({
  module: '${key}',
  moduleGroup: 'Custom',
  uuid: props.row?.uuid,
  title: () => \`\${t(props.row ? '${ns}.form.editTitle' : '${ns}.form.newTitle')}: \${form.${lc} || '…'}\`,
  getPayload: () => ({ ...form }),
  applyPayload: (p) => Object.assign(form, p),
})
onMounted(() => void draft.arm())

/** The form can be saved: its own fields are filled in. */
function fieldsValid(): boolean {
  // @generated:valid begin
  return form.${lc}.trim().length > 0
  // @generated:valid end
}
const valid = computed(() => fieldsValid()${located ? ' && form.location_id !== null' : ''})

/** What the API takes from the form's own fields. */
function payload() {
  return {
    // @generated:body begin
    ${lc}: form.${lc}.trim(),
    description: form.description.trim() || null,
    // @generated:body end
  }
}

async function save() {
  if (!valid.value || saving.value) return
  saving.value = true
  errors.value = {}
  try {
    const body = { ...payload(), ...fc.body()${located ? ', location_id: Number(form.location_id)' : ''} }
    // on a parent's child tab the link to the parent is the route's, never the form's
    if (props.parent) delete (body as Record<string, unknown>)[props.parent.via]
    const saved = props.row ? await ${ns}Api.edit(props.row.uuid, body, props.parent) : await ${ns}Api.create(body, props.parent)
    await draft.discardOnSuccess()
    emit('update:open', false)
    props.onSaved?.(saved)
  } catch (e) {
    // field errors land on their fields; any other refusal (a 409, a reason) shows under the first one
    errors.value = e instanceof ApiError && Object.values(e.errors).some(Array.isArray) ? e.errors : { ${lc}: [e instanceof ApiError && e.message ? e.message : t('${ns}.form.failed')] }
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <FormHost :open="open" :page="page" :context="context" :draft="draft" :title="row ? t('${ns}.form.editTitle') : fc.title(t('${ns}.form.newTitle'))" :size="size" @update:open="emit('update:open', $event)">
    <DraftBanner :draft="draft" />
    <!-- two columns from sm; long fields span both (sm:col-span-2); one column on a phone -->
    <div class="grid grid-cols-[minmax(0,1fr)] gap-4 sm:grid-cols-2" data-testid="form-fields">
      <!-- @generated:fields begin -->
      <Field id="${name}-${lc}" :label="t('${ns}.form.${lc}')" required :error="errors.${lc}">
        <Input v-model="form.${lc}" />
      </Field>${located ? `
      <ApiSelect v-model="form.location_id" module="locations" required :label="t('${ns}.form.location')" :error="errors.location_id?.[0]" />` : ''}
      <Field id="${name}-description" class="sm:col-span-2" :label="t('${ns}.form.description')" :error="errors.description">
        <Textarea v-model="form.description" :rows="3" />
      </Field>
      <!-- @generated:fields end -->
    </div>
    <template #status><DraftStatus :draft="draft" /></template>
    <template #footer>
      <Button :disabled="!valid || saving || uploads.busy > 0" @click="save">{{ t('${ns}.form.save') }}</Button>
    </template>
  </FormHost>
</template>
`,
}

const locale = (sw) => ({
  title: sw ? labels : labels,
  subtitle: scope === 'global'
    ? (sw ? `${labels} zinazoshirikiwa na mashirika yote.` : `${labels} shared by every organization.`)
    : sw ? `${labels} za shirika hili.` : `This organization's ${labels.toLowerCase()}.`,
  new: sw ? `${label} mpya` : `New ${label.toLowerCase()}`,
  edit: sw ? 'Hariri' : 'Edit',
  delete: sw ? 'Futa' : 'Delete',
  deleted: sw ? 'Imefutwa' : 'Deleted',
  empty: sw ? `Bado hakuna ${labels.toLowerCase()}` : `No ${labels.toLowerCase()} yet`,
  record: sw ? `Onyesha ${label.toLowerCase()}` : `Show ${label.toLowerCase()}`,
  tabs: sw ? { overview: 'Muhtasari', history: 'Historia' } : { overview: 'Overview', history: 'History' },
  overview: sw ? { creator: 'Aliyeunda', updater: 'Aliyebadilisha' } : { creator: 'Created by', updater: 'Updated by' },
  copyLink: sw ? 'Nakili kiungo' : 'Copy link',
  linkCopied: sw ? 'Kiungo kimenakiliwa' : 'Link copied',
  locked: sw ? '{status}: haihaririwi wala kufutwa tena.' : `This ${label.toLowerCase()} is {status}: it can no longer be edited or deleted.`,
  sections: sw
    ? { details: 'Taarifa', amounts: 'Kiasi', links: 'Viungo', dates: 'Tarehe', notes: 'Maelezo', timeline: 'Historia ya rekodi', picture: 'Picha' }
    : { details: 'Details', amounts: 'Amounts', links: 'Links', dates: 'Dates', notes: 'Notes', timeline: 'Timeline', picture: 'Picture' },
  page: sw
    ? { notFound: 'Haikupatikana', notFoundHelp: 'Huenda imefutwa, au huna ruhusa ya kuiona.', failed: 'Imeshindikana kupakia. Jaribu tena.', all: `${labels} zote`, loading: 'Inapakia' }
    : { notFound: 'Not found', notFoundHelp: 'It may have been deleted, or you cannot see it.', failed: 'Could not load it. Try again.', all: `All ${labels.toLowerCase()}`, loading: 'Loading' },
  columns: sw ? { [lc]: lcLabelSw, description: 'Maelezo', created: 'Iliundwa', updated: 'Ilibadilishwa' } : { [lc]: lcLabel, description: 'Description', created: 'Created', updated: 'Updated' },
  sorts: sw ? { newest: 'Mpya kwanza', [lc]: lcLabelSw } : { newest: 'Newest first', [lc]: lcLabel },
  search: sw
    ? { placeholder: `Tafuta ${labels.toLowerCase()}`, label: labels, noun: labels.toLowerCase(), nounOne: label.toLowerCase() }
    : { placeholder: `Search ${labels.toLowerCase()}`, label: labels, noun: labels.toLowerCase(), nounOne: label.toLowerCase() },
  form: sw
    ? { newTitle: `${label} mpya`, editTitle: `Hariri ${label.toLowerCase()}`, [lc]: lcLabelSw, description: 'Maelezo', location: 'Mahali', save: 'Hifadhi', created: 'Imeundwa', updated: 'Imehifadhiwa', failed: 'Imeshindikana. Jaribu tena.' }
    : { newTitle: `New ${label.toLowerCase()}`, editTitle: `Edit ${label.toLowerCase()}`, [lc]: lcLabel, description: 'Description', location: 'Location', save: 'Save', created: `${label} created`, updated: `${label} saved`, failed: 'Could not save. Try again.' },
})
files[`locales/en/${ns}.json`] = `${JSON.stringify(locale(false), null, 2)}\n`
// each of the product's languages: Swahili written, another the English to translate (its lines show English until then)
for (const code of LANGUAGES.filter((c) => c !== 'en')) files[`locales/${code}/${ns}.json`] = `${JSON.stringify(locale(code === 'sw'), null, 2)}\n`

/** a slot marker is a line of its own; without --generated the files carry none. */
const SLOT_MARKER = /^[ \t]*(?:\/\/ @generated:[a-z][a-z-]* (?:begin|end)|<!-- @generated:[a-z][a-z-]* (?:begin|end) -->)\n/gm
for (const [file, text] of Object.entries(files)) {
  const path = join(dir, file)
  mkdirSync(dirname(path), { recursive: true })
  writeFileSync(path, generated ? text : text.replace(SLOT_MARKER, ''))
  console.log(`  created src/modules/${name}/${file}`)
}
refreshExportStrings()
console.log(`\n${key} is ready on the web: /<org>/${name}.${LANGUAGES.length > 1 ? ` Translate ${LANGUAGES.filter((c) => c !== 'en').map((c) => `locales/${c}/${ns}.json`).join(', ')}; until then the English shows.` : ''}`)
