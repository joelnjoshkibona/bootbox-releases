import { describe, expect, it } from 'vitest'

/* the first screen a module may own, and the messaging pieces (run inside a product, where src/app is complete). */

import { textParts } from '@/app/lib/textParts'
import { loadModules, type ModuleDefinition } from '@/app/modules'

describe('textParts', () => {
  it('counts GSM texts in 160 and 153, anything else in 70 and 67, extension characters twice', () => {
    expect([textParts('a'.repeat(160)).parts, textParts('a'.repeat(161)).parts, textParts('a'.repeat(307)).parts]).toEqual([1, 2, 3])
    expect(textParts('Habari 😀')).toMatchObject({ parts: 1, unicode: true })
    expect([textParts('€'.repeat(80)).parts, textParts('€'.repeat(81)).parts]).toEqual([1, 2])
  })
})

describe('a module that owns the first screen', () => {
  const found = (...defs: ModuleDefinition[]) => Object.fromEntries(defs.map((d, i) => [`../modules/m${i}/module.ts`, { default: d }]))
  it("a module that owns the first screen puts the platform's Home aside; only one may", () => {
    expect(loadModules(found({ key: 'Dashboard', home: 'fallback' }, { key: 'Inbox', home: true }), 'phone').map((m) => m.key)).toEqual(['Inbox'])
    expect(() => loadModules(found({ key: 'A', home: true }, { key: 'B', home: true }), 'phone')).toThrow(/Only one module/)
  })
})
