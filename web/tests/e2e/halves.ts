import { readdirSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

/*
 * The two halves run-halves.mjs runs at once: every spec file is in exactly one of them, so a new file is never left
 * out. They are shared out by how long each file took when last measured (seconds, from the list reporter), longest
 * first, each to the half with less so far; a file not named here counts as NEW. Correct the numbers when a half gets
 * much longer than the other: only the balance depends on them.
 */
const NEW = 8
const SECONDS: Record<string, number> = {
  'api-keys': 8,
  'approvals-any-action': 9,
  'approvals-saves': 14,
  'brand-color': 9,
  core: 19,
  'create-from-picker': 5,
  'forgot-password': 6,
  'generated-module': 7,
  help: 12,
  import: 5,
  invitation: 7,
  language: 4,
  'lists-never-cut-text': 16,
  'new-password': 9,
  pickers: 6,
  'record-dialog': 28,
  reports: 18,
  'system-screens': 9,
  'two-step-required': 10,
  'user-record': 8,
}

export type Half = 1 | 2

/** The spec files of a half, by name. */
export function specsOf(half: Half): string[] {
  const seconds = (file: string) => SECONDS[file.replace(/\.spec\.ts$/, '')] ?? NEW
  const files = readdirSync(path.dirname(fileURLToPath(import.meta.url))).filter((f) => f.endsWith('.spec.ts')).sort()
  const halves: Record<Half, { files: string[]; total: number }> = { 1: { files: [], total: 0 }, 2: { files: [], total: 0 } }
  for (const file of [...files].sort((a, b) => seconds(b) - seconds(a) || a.localeCompare(b))) {
    const to = halves[1].total <= halves[2].total ? halves[1] : halves[2]
    to.files.push(file)
    to.total += seconds(file)
  }
  return halves[half].files.sort()
}
