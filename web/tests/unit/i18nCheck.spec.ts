import { describe, expect, it } from 'vitest'
import { mkdtempSync, mkdirSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { checkLocales, warnings } from '../../scripts/i18n-check.mjs'

describe('i18n:check', () => {
  it('finds every key with its English and no broken Swahili', () => {
    expect(checkLocales()).toEqual([])
  })

  it('fails on missing English, Swahili without English and broken forms; only lists what is not yet in Swahili', () => {
    warnings.length = 0
    const root = mkdtempSync(join(tmpdir(), 'i18n-'))
    mkdirSync(join(root, 'en'))
    mkdirSync(join(root, 'sw'))
    writeFileSync(join(root, 'en', 'demo.json'), JSON.stringify({ a: 'Add', b: 'one item | {n} items', c: 'Hi {name}', d: 'Save', e: '{v} · {w}', g: '' }))
    writeFileSync(join(root, 'sw', 'demo.json'), JSON.stringify({ b: 'bidhaa {n}', c: 'Habari {jina}', d: 'Save', e: '{v} · {w}', f: 'ziada', g: 'tupu' }))
    expect(checkLocales(root)).toEqual([
      'no English text: demo.g',
      'Swahili without English: demo.f',
      'plural forms differ: demo.b (2 in English, 1 in Swahili)',
      'placeholders differ: demo.c ("{name}" in English, "{jina}" in Swahili)',
    ])
    expect(warnings).toEqual(['not yet in Swahili (English is used): demo.a', 'same as English: demo.d = "Save"'])
  })
})
