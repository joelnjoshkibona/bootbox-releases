import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join, relative } from 'node:path'
import { describe, expect, it } from 'vitest'

/*
 * Rules for every module, hand-written or generated: swept over the source, so a new page cannot slip past them.
 * - Every create/edit form keeps a server-side draft, so a user never loses what they typed (useFormDraft).
 * - FRONTEND_RULES "No native pickers, anywhere": select, date, time and file inputs come from the form-field
 *   components (Select, ApiSelect, DatePicker, Time, file picker), never the browser's own.
 * - A list column whose cell slot holds a related record's link sets `foldSlot`, so the link stays a link where
 *   the column folds.
 * An exception is listed here with its reason, never hidden in the file.
 */
const SRC = join(__dirname, '..', '..', 'src')
const walk = (dir: string): string[] =>
  readdirSync(dir).flatMap((f) => {
    const p = join(dir, f)
    return statSync(p).isDirectory() ? walk(p) : p.endsWith('.vue') ? [p] : []
  })
const vue = walk(SRC).map((p) => ({ path: relative(SRC, p), text: readFileSync(p, 'utf8') }))

/** Create/edit forms without a draft, each with its reason. */
const NO_DRAFT: Record<string, string> = {
  // drafts are kept inside an organization; this one makes a new organization, so a draft would sit in the wrong one
  'components/app/org-switcher/NewOrgDialog.vue': 'creates the organization drafts live in',
}

/** The components that wrap the native inputs, and nothing else (the file picker wraps the browser's file input). */
const NATIVE_ALLOWED = (path: string) => path.startsWith('components/ui/') || path === 'components/app/media/FilePicker.vue'

describe('rules for every module', () => {
  it('every create/edit form keeps a draft', () => {
    // the scaffold's {Module}FormDialog, and the kit's own New…/Edit…/Invite… dialogs
    const forms = vue.filter((f) => /(FormDialog|\/(New|Edit|Invite)[A-Za-z]*Dialog)\.vue$/.test(f.path))
    expect(forms.length).toBeGreaterThan(0)
    const missing = forms.filter((f) => !NO_DRAFT[f.path] && !/\buseFormDraft\(/.test(f.text)).map((f) => f.path)
    expect(missing, 'a form without useFormDraft (or a reason in NO_DRAFT)').toEqual([])
  })

  it('no native pickers: no <select>, no date, time or file <input> outside the form-field components', () => {
    const native = /<select[\s>]|<input[^>]*\stype=["'](?:date|time|datetime-local|month|week|file)["']/
    const found = vue.filter((f) => !NATIVE_ALLOWED(f.path) && native.test(f.text)).map((f) => f.path)
    expect(found, 'use Select, ApiSelect, DatePicker, the time field or the file picker').toEqual([])
  })

  it('a list column whose cell is a related record link sets foldSlot', () => {
    const missing: string[] = []
    for (const f of vue) {
      for (const m of f.text.matchAll(/<template #cell-([A-Za-z0-9_]+)[^>]*>([\s\S]*?)<\/template>/g)) {
        if (!/<(RecordLink|RecordLink)\b/.test(m[2])) continue
        const decl = f.text.split('\n').find((l) => l.includes(`key: '${m[1]}'`))
        if (!decl || !/foldSlot: true/.test(decl)) missing.push(`${f.path} #cell-${m[1]}`)
      }
    }
    expect(missing, 'a related-record column without foldSlot: true on its declaration line').toEqual([])
  })
})
