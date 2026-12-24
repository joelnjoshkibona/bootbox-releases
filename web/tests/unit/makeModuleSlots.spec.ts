import { execFileSync } from 'node:child_process'
import { mkdtempSync, readdirSync, readFileSync, rmSync, statSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join, relative } from 'node:path'
import { afterAll, describe, expect, it } from 'vitest'

/*
 * The web scaffolder: with --generated every body region sits between named slot markers, balanced and each
 * named once per file; without it the files are the same less the marker lines, so a user who scaffolds by hand
 * never sees one.
 */
const SCRIPT = join(__dirname, '../../scripts/make-module.mjs')
const MARKER = /^[ \t]*(?:\/\/ @generated:([a-z][a-z-]*) (begin|end)|<!-- @generated:([a-z][a-z-]*) (begin|end) -->)$/
const dirs: string[] = []

function scaffold(scope: string, generated: boolean, ...more: string[]): Record<string, string> {
  const src = mkdtempSync(join(tmpdir(), 'make-module-'))
  dirs.push(src)
  execFileSync('node', [SCRIPT, 'slot-probes', '--label', 'Slot probe', '--scope', scope, ...(generated ? ['--generated'] : []), ...more], { env: { ...process.env, MAKE_MODULE_SRC: src }, stdio: 'pipe' })
  const files: Record<string, string> = {}
  const walk = (d: string) => readdirSync(d).forEach((f) => (statSync(join(d, f)).isDirectory() ? walk(join(d, f)) : (files[relative(src, join(d, f))] = readFileSync(join(d, f), 'utf8'))))
  walk(src)
  return files
}

afterAll(() => dirs.forEach((d) => rmSync(d, { recursive: true, force: true })))

describe.each(['organization', 'location', 'global'])('make:module --scope %s', (scope) => {
  const plain = scaffold(scope, false)
  const marked = scaffold(scope, true)

  it('writes the same files either way, and no marker without --generated', () => {
    expect(Object.keys(marked).sort()).toEqual(Object.keys(plain).sort())
    for (const text of Object.values(plain)) expect(text).not.toContain('@generated:')
  })

  it('balances every slot, names it once per file, and differs from the plain file only by its markers', () => {
    for (const [file, text] of Object.entries(marked)) {
      const open: string[] = []
      const seen = new Set<string>()
      const rest: string[] = []
      for (const line of text.split('\n')) {
        const m = MARKER.exec(line)
        if (!m) {
          rest.push(line)
          continue
        }
        const [slot, edge] = [m[1] ?? m[3], m[2] ?? m[4]]
        if (edge === 'begin') {
          expect(seen.has(slot), `${file}: ${slot} twice`).toBe(false)
          expect(open, `${file}: ${slot} opens inside another slot`).toEqual([])
          seen.add(slot)
          open.push(slot)
        } else expect(open.pop(), `${file}: ${slot} closes what it did not open`).toBe(slot)
      }
      expect(open, `${file}: unclosed`).toEqual([])
      expect(rest.join('\n'), file).toBe(plain[file])
    }
  })

  it('marks the slots a generator fills', () => {
    const slots = (f: string) => [...marked[`modules/slot-probes/${f}`].matchAll(/@generated:([a-z-]+) begin/g)].map((m) => m[1])
    expect(slots('api.ts')).toEqual(['imports', 'row', 'types', 'input', 'api'])
    expect(slots('module.ts')).toEqual(['imports', 'tabs', 'declarations', 'actions', 'extra-tabs'])
    expect(slots('pages/SlotProbesPage.vue')).toEqual(['imports', 'sorts', 'tabs', 'row-lock', 'list-as', 'columns', 'gallery', 'cells', 'row-actions'])
    expect(slots('pages/SlotProbesFormDialog.vue')).toEqual(['imports', 'setup', 'state', 'size', 'valid', 'body', 'fields'])
    expect(slots('pages/SlotProbesDetailPage.vue')).toEqual(['imports', 'own-tabs', 'setup', 'header', 'overview', 'overview-extra', 'tab-bodies'])
  })
})

describe('make:module: the header and --import', () => {
  it("writes the form's Field in its header (every form draws one), not in the generator's imports", () => {
    const form = scaffold('organization', true)['modules/slot-probes/pages/SlotProbesFormDialog.vue']
    const [header, slot] = form.split('// @generated:imports begin\n')
    expect(header).toContain("import { Field } from '@/components/ui/field'\n")
    expect(slot.split('// @generated:imports end')[0]).not.toContain('Field')
  })

  it("--import puts the list's Import beside Export; without it the list has Export only", () => {
    const page = (more: string[]) => scaffold('organization', false, ...more)['modules/slot-probes/pages/SlotProbesPage.vue']
    expect(page(['--import'])).toContain(`<ListShare v-if="!parent" :export-fn="exportRows" :import-of="{ module: 'SlotProbes', noun: t('slotProbes.title') }" />`)
    expect(page([])).toContain('<ListShare v-if="!parent" :export-fn="exportRows" />')
  })
})

describe('make:module --catch-up', () => {
  it("gives a list page made before contract 4 its Export, exactly as a new one has it, and nothing else", () => {
    const src = mkdtempSync(join(tmpdir(), 'make-module-'))
    dirs.push(src)
    const run = (...extra: string[]) => execFileSync('node', [SCRIPT, 'slot-probes', '--label', 'Slot probe', '--generated', ...extra], { env: { ...process.env, MAKE_MODULE_SRC: src }, stdio: 'pipe' }).toString()
    run()
    const page = join(src, 'modules/slot-probes/pages/SlotProbesPage.vue')
    const fresh = readFileSync(page, 'utf8')
    const old = fresh
      .replace('ListShare, exportListFile, ', '')
      .replace(/\/\* Export:[^\n]*\n[^\n]*\n\n/, '')
      .replace('<ListShare v-if="!parent" :export-fn="exportRows" />', '')
    expect(old).not.toContain('exportRows')
    writeFileSync(page, old)
    expect(run('--catch-up')).toContain('caught up')
    expect(readFileSync(page, 'utf8')).toBe(fresh)
    expect(run('--catch-up')).toContain('up to date')
  })

  it('gives a module made at contract 9 its locked status, Copy link, the Updated rows and the gallery slots, as new', () => {
    const src = mkdtempSync(join(tmpdir(), 'make-module-'))
    dirs.push(src)
    const run = (...extra: string[]) => execFileSync('node', [SCRIPT, 'slot-probes', '--label', 'Slot probe', '--generated', ...extra], { env: { ...process.env, MAKE_MODULE_SRC: src }, stdio: 'pipe' }).toString()
    run()
    const at = (f: string) => join(src, 'modules/slot-probes', f)
    const files = ['pages/SlotProbesDetailPage.vue', 'pages/SlotProbesPage.vue', 'api.ts']
    const fresh = Object.fromEntries(files.map((f) => [f, readFileSync(at(f), 'utf8')]))
    const freshLocale = JSON.parse(readFileSync(at('locales/en/slotProbes.json'), 'utf8'))
    // as at contract 9
    writeFileSync(at('pages/SlotProbesDetailPage.vue'), fresh['pages/SlotProbesDetailPage.vue']
      .replace("// A record in a locked status (approved, paid) is not edited; the header's slot says which status locks it\n", '')
      .replace(" && !headerLocked.value)", ')')
      .replace(" && !headerLocked.value)", ')')
      .replace("{ id: 'link', label: t('slotProbes.copyLink'), icon: 'Link' }, ", '')
      .replace(/\/\* Copy link puts[^\n]*\nfunction onMore[^]*?\n}\n/, '')
      .replace(/\/\* The locked status's name[^\n]*\nconst headerLocked = [^\n]*\n/, '')
      .replace(/      \/\/ changed after it was made[^\n]*\n[^\n]*\n[^\n]*updater[^\n]*\n/, '')
      .replace("    onSaved: () => {\n      // the page's own view of it again: the form's answer is the bare record, without who made or changed it\n      void load(true)\n", '    onSaved: (saved: SlotProbesRow) => {\n      rec.value = saved\n')
      .replace('    @more="onMore"\n', '    @more="onActionMore"\n')
      .replace("a === actionButtons.find((x) => !x.danger) ? 'default' : 'outline'", "'outline'")
      .replace("toast(t('slotProbes.form.updated'), rec.value?.name ?? '', 'CircleCheck')", "toast(t('slotProbes.form.updated'), '', 'CircleCheck')")
      .replace(/      <p v-if="headerLocked"[^\n]*\n/, ''))
    writeFileSync(at('pages/SlotProbesPage.vue'), fresh['pages/SlotProbesPage.vue']
      .replace(/\/\* A gallery[^\n]*\n\/\/ @generated:list-as begin\n[^\n]*\n\/\/ @generated:list-as end\n/, '')
      .replace('      <!-- @generated:gallery begin -->\n      <!-- @generated:gallery end -->\n', '')
      .replace('LS.rows.value.length && !gallery"', 'LS.rows.value.length"')
      .replace('<EmptyState v-else-if="!LS.rows.value.length"', '<EmptyState v-else')
      .replace(/\/\* A row in a locked status[^\n]*\n\/\/ @generated:row-lock begin\n[^\n]*\n\/\/ @generated:row-lock end\n/, '')
      .replace('v-if="canEdit && !rowLocked(row)"', 'v-if="canEdit"')
      .replace('v-if="canDelete && !rowLocked(row)"', 'v-if="canDelete"')
      .replace(/    onSaved: \(saved: SlotProbesRow\) => \{\n      \/\/ The toast names the record[^\n]*\n      toast\(t\(row \? 'slotProbes.form.updated' : 'slotProbes.form.created'\), saved.name, 'CircleCheck'\)/, "    onSaved: () => {\n      toast(t(row ? 'slotProbes.form.updated' : 'slotProbes.form.created'), '', 'CircleCheck')"))
    writeFileSync(at('api.ts'), fresh['api.ts'].replace('  updated_at?: string | null\n', '').replace('  updater?: { name: string } | null\n', ''))
    const locale = { ...freshLocale, copyLink: undefined, linkCopied: undefined, locked: undefined, overview: { creator: freshLocale.overview.creator }, columns: { ...freshLocale.columns, updated: undefined } }
    writeFileSync(at('locales/en/slotProbes.json'), JSON.stringify(locale))
    for (const f of files) expect(readFileSync(at(f), 'utf8'), f).not.toBe(fresh[f])

    expect(run('--catch-up')).toContain('caught up')
    for (const f of files) expect(readFileSync(at(f), 'utf8'), f).toBe(fresh[f])
    expect(JSON.parse(readFileSync(at('locales/en/slotProbes.json'), 'utf8'))).toEqual(freshLocale)
  })

  it('gives a module made at contract 12 the shared page widths and the empty list\'s first-record button, as new', () => {
    const src = mkdtempSync(join(tmpdir(), 'make-module-'))
    dirs.push(src)
    const run = (...extra: string[]) => execFileSync('node', [SCRIPT, 'slot-probes', '--label', 'Slot probe', '--generated', ...extra], { env: { ...process.env, MAKE_MODULE_SRC: src }, stdio: 'pipe' }).toString()
    run()
    const at = (f: string) => join(src, 'modules/slot-probes', f)
    const files = ['pages/SlotProbesPage.vue', 'pages/SlotProbesDetailPage.vue']
    const fresh = Object.fromEntries(files.map((f) => [f, readFileSync(at(f), 'utf8')]))
    // as at contract 12
    writeFileSync(at(files[0]), fresh[files[0]]
      .replace("!parent && 'page-wide'", "!parent && 'mx-auto max-w-[1000px]'")
      .replace(/\/\* Nothing here yet[^\n]*\n[^\n]*\nconst firstOne = [^\n]*\n\n/, '')
      .replace(' :action="firstOne"', ''))
    writeFileSync(at(files[1]), fresh[files[1]].replace('class="page-detail grid gap-4" role="status"', 'class="mx-auto grid max-w-[1200px] gap-4" role="status"'))
    for (const f of files) expect(readFileSync(at(f), 'utf8'), f).not.toBe(fresh[f])

    expect(run('--catch-up')).toContain('(contract 13)')
    for (const f of files) expect(readFileSync(at(f), 'utf8'), f).toBe(fresh[f])
    expect(run('--catch-up')).not.toContain('contract 13')
  })
})
