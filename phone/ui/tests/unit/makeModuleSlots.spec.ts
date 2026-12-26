import { execFileSync } from 'node:child_process'
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { afterAll, describe, expect, it } from 'vitest'

/* On the phone: with --generated the scaffolder marks the slots a generator fills; without it, no markers. */
const SCRIPT = join(__dirname, '..', '..', '..', 'scripts', 'make-module.mjs')
const roots: string[] = []
afterAll(() => roots.forEach((r) => rmSync(r, { recursive: true, force: true })))

function make(...args: string[]): string {
  const root = mkdtempSync(join(tmpdir(), 'phone-slots-'))
  roots.push(root)
  execFileSync('node', [SCRIPT, 'slot-probes', '--label', 'Slot probe', ...args], { env: { ...process.env, MAKE_MODULE_ROOT: root } })
  return root
}
const slots = (text: string) => [...text.matchAll(/@generated:([a-z-]+) begin/g)].map((m) => m[1])
const ends = (text: string) => [...text.matchAll(/@generated:([a-z-]+) end/g)].map((m) => m[1])

/** A module's files as the scaffolder wrote them before contract 16 (no form opened with settings). */
const before16 = {
  module: (text: string) => text.replace(/  \/\/ its form, opened[^\n]*\n[^\n]*\n  \/\/ @generated:forms begin\n[^\n]*\n  \/\/ @generated:forms end\n/, ''),
  sheet: (text: string) =>
    text
      .replace("import { applyContext, savedContext, type FormContext } from '@/app/forms'\nimport FormField from '@/components/ui/FormField.vue'\n", '')
      .replace(/\/\*\* `context`[^\n]*\n/, '')
      .replace('; context?: FormContext | null }>()', ' }>()')
      .replace('; saved: [record: unknown] }>()', ' }>()')
      .replace(/  \/\/ @generated:context begin\n[^\n]*\n  \/\/ @generated:context end\n\}, \{ immediate: true \}\)/, '})')
      .replace('const saved = await data.save(', 'await data.save(')
      .replace('      props.row ? undefined : savedContext(props.context),\n', '')
      .replace("    emit('saved', saved)\n", '')
      .replace(' : context?.title || t(', ' : t('),
}

describe('make:module --generated (phone)', () => {
  const root = make('--generated', '--label-column', 'title')
  const mod = (f: string) => readFileSync(join(root, 'ui/src/modules/slot-probes', f), 'utf8')

  it('marks the slots a generator fills, each closed', () => {
    const files: Record<string, string[]> = {
      'screens/types.ts': ['row', 'types'],
      'screens/SlotProbesPage.vue': ['imports', 'setup', 'sort', 'list-as', 'tabs', 'gallery', 'cells'],
      'screens/SlotProbesSheet.vue': ['imports', 'setup', 'state', 'reset', 'context', 'draft-get', 'draft-apply', 'valid', 'input', 'fields'],
      'screens/SlotProbesDetailPage.vue': ['imports', 'setup', 'header', 'facts', 'lines'],
      'module.ts': ['menu', 'tabs', 'actions', 'forms', 'tab-on'],
    }
    for (const [file, want] of Object.entries(files)) {
      expect(slots(mod(file)), file).toEqual(want)
      expect(ends(mod(file)), file).toEqual(want)
    }
    const php = readFileSync(join(root, 'app/Local/Modules/SlotProbes.php'), 'utf8')
    expect(slots(php)).toEqual(['rules', 'saving'])
  })

  it('names the record by its label column', () => {
    expect(mod('screens/types.ts')).toContain('  title: string\n')
    expect(mod('screens/SlotProbesPage.vue')).toContain('{{ row.title }}')
  })

  it("keeps the module's name when its label column is one of the module's own words", () => {
    const words = (lang: string) => JSON.parse(readFileSync(join(root, `ui/src/modules/slot-probes/locales/${lang}/slotProbes.json`), 'utf8'))
    expect(words('en').title).toBe('Slot probes')
    expect(words('en').fields.title).toBe('Title')
    expect(mod('screens/SlotProbesSheet.vue')).toContain("t('slotProbes.fields.title')")
    expect(mod('screens/SlotProbesPage.vue')).toContain("t('slotProbes.title')")
  })

  it('writes no markers without --generated', () => {
    const plain = make()
    for (const f of ['screens/types.ts', 'screens/SlotProbesPage.vue', 'screens/SlotProbesSheet.vue', 'module.ts']) {
      expect(readFileSync(join(plain, 'ui/src/modules/slot-probes', f), 'utf8')).not.toContain('@generated')
    }
    expect(readFileSync(join(plain, 'app/Local/Modules/SlotProbes.php'), 'utf8')).not.toContain('@generated')
  })
})

/** A module's screens as they were before contract 17 (the buttons' words while a save or a delete waits, and `top`). */
const before17 = {
  sheet: (s: string) =>
    s
      .replace("import { useWaits } from '@/app/lib/useWaits'\n", '')
      .replace(/\/\*\* The buttons' words[^\n]*\nconst waits = [^\n]*\n/, '')
      .replace(/ {2}\/\/ while deleting waits[^\n]*\n {2}const yes = waits\.remove \|\| \((.*)\)\n/, '  const yes = $1\n')
      .replace('waits.remove ?? ', '')
      .replace('waits.save ?? ', ''),
  page: (s: string) => s.replace('const top = undefined\n', '').replace(' :top="top"', ''),
}

describe('make:module --catch-up (phone)', () => {
  it('gives a module made before contract 5 its record page, route, actions slot and rows that open it, exactly as new', () => {
    const root = make('--generated')
    const dir = join(root, 'ui/src/modules/slot-probes')
    const read = (f: string) => readFileSync(join(dir, f), 'utf8')
    const fresh = Object.fromEntries(['routes.ts', 'module.ts', 'screens/SlotProbesPage.vue', 'screens/SlotProbesDetailPage.vue'].map((f) => [f, read(f)]))
    // as a module made at contract 4
    rmSync(join(dir, 'screens/SlotProbesDetailPage.vue'))
    writeFileSync(join(dir, 'routes.ts'), fresh['routes.ts'].replace(/  \/\/ one [^\n]*'s page\n[^\n]*\n/, ''))
    writeFileSync(join(dir, 'module.ts'), fresh['module.ts'].replace(/  \/\/ its record actions[^\n]*\n  \/\/ @generated:actions begin\n  actions: \{\},\n  \/\/ @generated:actions end\n/, ''))
    writeFileSync(join(dir, 'screens/SlotProbesPage.vue'), fresh['screens/SlotProbesPage.vue'].replace(/\/\*\* a row opens[^\n]*\n[^\n]*\n/, '').replace('@click="openRow(row)"', '@click="show(row)"'))
    expect(read('module.ts')).not.toContain('actions')

    const out = execFileSync('node', [SCRIPT, 'slot-probes', '--label', 'Slot probe', '--generated', '--catch-up'], { env: { ...process.env, MAKE_MODULE_ROOT: root } }).toString()
    expect(out).toContain('caught up')
    for (const [f, text] of Object.entries(fresh)) expect(read(f), f).toBe(text)
    expect(execFileSync('node', [SCRIPT, 'slot-probes', '--label', 'Slot probe', '--generated', '--catch-up'], { env: { ...process.env, MAKE_MODULE_ROOT: root } }).toString()).toContain('up to date')
  })
})

describe('make:module --catch-up (phone)', () => {
  it('gives a module made at contract 5 its lines slot, its module and record for child tabs, the tab-on slot and a form made under a parent', () => {
    const root = make('--generated')
    const dir = join(root, 'ui/src/modules/slot-probes')
    const read = (f: string) => readFileSync(join(dir, f), 'utf8')
    const files = ['module.ts', 'screens/SlotProbesDetailPage.vue', 'screens/SlotProbesSheet.vue']
    const fresh = Object.fromEntries(files.map((f) => [f, read(f)]))
    // as at contract 5
    writeFileSync(join(dir, 'module.ts'), before16.module(fresh['module.ts']).replace(/  \/\/ this module as a tab[^\n]*\n  \/\/ @generated:tab-on begin\n  tabOn: \{\},\n  \/\/ @generated:tab-on end\n/, ''))
    writeFileSync(join(dir, 'screens/SlotProbesDetailPage.vue'), before17.page(fresh['screens/SlotProbesDetailPage.vue']).replace(' module="SlotProbes" :record="rec"', '').replace(/    <template #lines>\n[^]*?    <\/template>\n/, ''))
    writeFileSync(join(dir, 'screens/SlotProbesSheet.vue'), before16.sheet(before17.sheet(fresh['screens/SlotProbesSheet.vue'])).replace("import { data, type ParentScope } from '@/app/data'", "import { data } from '@/app/data'").replace('; parent?: ParentScope }>()', ' }>()').replace('      props.row?.uuid,\n      props.parent,\n', '      props.row?.uuid,\n'))
    expect(read('module.ts')).not.toContain('tabOn')
    execFileSync('node', [SCRIPT, 'slot-probes', '--label', 'Slot probe', '--generated', '--catch-up'], { env: { ...process.env, MAKE_MODULE_ROOT: root } })
    for (const f of files) expect(read(f), f).toBe(fresh[f])
  })
})
describe('make:module --catch-up (phone, contract 10)', () => {
  it('gives a module made at contract 9 Edit hidden in a locked status and the gallery slots, exactly as new', () => {
    const root = make('--generated')
    const dir = join(root, 'ui/src/modules/slot-probes')
    const read = (f: string) => readFileSync(join(dir, f), 'utf8')
    const files = ['screens/SlotProbesDetailPage.vue', 'screens/SlotProbesPage.vue']
    const fresh = Object.fromEntries(files.map((f) => [f, read(f)]))
    // as at contract 9
    writeFileSync(join(dir, 'screens/SlotProbesDetailPage.vue'), before17.page(fresh['screens/SlotProbesDetailPage.vue']).replace(" && !locked\" :locked=\"locked\"", '"').replace('const locked = false\n', ''))
    writeFileSync(join(dir, 'screens/SlotProbesPage.vue'), fresh['screens/SlotProbesPage.vue']
      .replace(/\/\* A gallery[^\n]*\n\/\/ @generated:list-as begin\n[^\n]*\n\/\/ @generated:list-as end\n/, '')
      .replace('          <!-- @generated:gallery begin -->\n          <!-- @generated:gallery end -->\n', '')
      .replace('<RowsCard v-if="!gallery">', '<RowsCard>'))
    for (const f of files) expect(read(f), f).not.toBe(fresh[f])
    execFileSync('node', [SCRIPT, 'slot-probes', '--label', 'Slot probe', '--generated', '--catch-up'], { env: { ...process.env, MAKE_MODULE_ROOT: root } })
    for (const f of files) expect(read(f), f).toBe(fresh[f])
  })
})

describe('make:module --catch-up (phone, contract 16)', () => {
  it('gives a module made at contract 15 its form opened with settings, exactly as new', () => {
    const root = make('--generated', '--label-column', 'title')
    const dir = join(root, 'ui/src/modules/slot-probes')
    const read = (f: string) => readFileSync(join(dir, f), 'utf8')
    const files = ['module.ts', 'screens/SlotProbesSheet.vue']
    const fresh = Object.fromEntries(files.map((f) => [f, read(f)]))
    expect(fresh['screens/SlotProbesSheet.vue']).toContain('applyContext(props.context, { title, description })')
    expect(fresh['module.ts']).toContain("forms: { create: { component: () => import('./screens/SlotProbesSheet.vue'), title: 'slotProbes.new', fixable: {} } },")
    // as at contract 15
    writeFileSync(join(dir, 'module.ts'), before16.module(fresh['module.ts']))
    writeFileSync(join(dir, 'screens/SlotProbesSheet.vue'), before16.sheet(before17.sheet(fresh['screens/SlotProbesSheet.vue'])))
    for (const f of files) expect(read(f), f).not.toBe(fresh[f])
    execFileSync('node', [SCRIPT, 'slot-probes', '--label', 'Slot probe', '--label-column', 'title', '--generated', '--catch-up'], { env: { ...process.env, MAKE_MODULE_ROOT: root } })
    for (const f of files) expect(read(f), f).toBe(fresh[f])
  })
})

describe('make:module --catch-up (phone, contract 17)', () => {
  it('gives a module made at contract 16 the words of a form that waits for approval and its top, exactly as new', () => {
    const files = ['screens/SlotProbesSheet.vue', 'screens/SlotProbesDetailPage.vue']
    for (const flags of [['--generated'], []]) {
      const root = make(...flags)
      const dir = join(root, 'ui/src/modules/slot-probes')
      const read = (f: string) => readFileSync(join(dir, f), 'utf8')
      const fresh = Object.fromEntries(files.map((f) => [f, read(f)]))
      writeFileSync(join(dir, files[0]!), before17.sheet(fresh[files[0]!]!))
      writeFileSync(join(dir, files[1]!), before17.page(fresh[files[1]!]!))
      expect(files.map(read).join('')).not.toMatch(/waits|\btop\b/)
      execFileSync('node', [SCRIPT, 'slot-probes', '--label', 'Slot probe', ...flags, '--catch-up'], { env: { ...process.env, MAKE_MODULE_ROOT: root } })
      for (const f of files) expect(read(f), f).toBe(fresh[f])
    }
  })
})
