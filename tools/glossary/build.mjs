#!/usr/bin/env node
/*
 * The kit's glossary, kept in Bootbox: tools/glossary/kit.json is the kit's CONTEXT.md as data (each term and the words
 * to avoid for it), so the convention test (api/tests/Conventions/OneGlossaryTest.php) runs where the kit is not
 * cloned: in CI and in a product.
 *
 *   node tools/glossary/build.mjs            write kit.json from the kit beside Bootbox (../platform-shell-kit)
 *   node tools/glossary/build.mjs --check    fail when kit.json differs from the kit's CONTEXT.md; without the kit,
 *                                            say so and pass (the guide check runs this)
 *   --kit DIR                                another clone of the kit (also KIT_DIR)
 *
 * Which of the avoided words the test looks for, and where, is Bootbox's own choice: tools/glossary/check.json.
 */
import { execFileSync } from 'node:child_process'
import { existsSync, readFileSync, writeFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const here = dirname(fileURLToPath(import.meta.url))
const root = resolve(here, '..', '..')
const args = process.argv.slice(2)
const at = args.indexOf('--kit')
const kit = resolve(at >= 0 ? args[at + 1] : process.env.KIT_DIR || join(root, '..', 'platform-shell-kit'))
const check = args.includes('--check')
const out = join(here, 'kit.json')
const source = join(kit, 'CONTEXT.md')

if (!existsSync(source)) {
  if (check) {
    console.log(`· The kit is not beside Bootbox (${source}): tools/glossary/kit.json not compared`)
    process.exit(0)
  }
  console.error(`No ${source}: clone the kit beside Bootbox, or give --kit DIR`)
  process.exit(1)
}

/** The terms in the order the kit gives them: `**Term**:` starts one, `_Avoid_: a, b` names its words to avoid. */
function parse(text) {
  const terms = []
  let spelling = ''
  for (const line of text.split('\n')) {
    const term = /^\*\*(.+?)\*\*:\s*$/.exec(line)
    if (term) {
      terms.push({ term: term[1], avoid: [] })
      continue
    }
    const avoid = /^_Avoid_:\s*(.+)$/.exec(line)
    if (avoid && terms.length) terms.at(-1).avoid = avoid[1].split(',').map((w) => w.trim()).filter(Boolean)
    if (/^Spelling is (\w+)/.test(line)) spelling = /^Spelling is (\w+)/.exec(line)[1]
  }
  return { spelling, terms }
}

let commit = ''
try {
  commit = execFileSync('git', ['-C', kit, 'log', '-1', '--format=%h', '--', 'CONTEXT.md'], { encoding: 'utf8' }).trim()
} catch {
  // a copy without its history: the commit is left empty
}
const data = { source: 'the kit\'s CONTEXT.md', kit_commit: commit, ...parse(readFileSync(source, 'utf8')) }
if (!data.terms.length || !data.spelling) {
  console.error(`${source} has no terms or no spelling line: has its layout changed?`)
  process.exit(1)
}
const text = `${JSON.stringify(data, null, 2)}\n`

if (check) {
  const now = existsSync(out) ? JSON.parse(readFileSync(out, 'utf8')) : null
  // the same terms and words is up to date, whichever kit commit last touched the file
  const same = now && JSON.stringify({ ...now, kit_commit: '' }) === JSON.stringify({ ...data, kit_commit: '' })
  if (!same) {
    console.log('✗ tools/glossary/kit.json differs from the kit\'s CONTEXT.md: run node tools/glossary/build.mjs')
    process.exit(1)
  }
  console.log(`✓ The glossary copy matches the kit (${data.terms.length} terms)`)
} else {
  writeFileSync(out, text)
  console.log(`tools/glossary/kit.json: ${data.terms.length} terms, kit ${commit}`)
}
