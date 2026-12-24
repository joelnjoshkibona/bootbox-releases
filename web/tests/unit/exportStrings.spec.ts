import { existsSync, readFileSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'
import { API_LANG, exportStrings, exportStringsFile, LANGUAGES } from '../../scripts/export-strings.mjs'

/* the API writes export files with the web's own words; its copy (api/lang/<language>/exports.json) must match. */
describe('export strings', () => {
  for (const locale of LANGUAGES) {
    // skipped in a product without the api
    it.skipIf(!existsSync(API_LANG))(`api/lang/${locale}/exports.json is the web's strings (run node scripts/export-strings.mjs)`, () => {
      expect(readFileSync(join(API_LANG, locale, 'exports.json'), 'utf8')).toBe(exportStringsFile(locale))
    })
  }

  it('holds every header and value word the export columns use', () => {
    const en = exportStrings('en')
    expect(en['roles.users.colUser']).toBeTruthy()
    expect(Object.keys(en).some((k) => k.startsWith('locations.users.csv.'))).toBe(true)
    for (const locale of LANGUAGES) expect(Object.keys(exportStrings(locale)), locale).toEqual(Object.keys(en))
  })
})
