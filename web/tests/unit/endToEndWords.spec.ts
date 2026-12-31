import { existsSync, readdirSync, readFileSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'

/*
 * A product renames "location" and "organization" (src/product/words), so an end-to-end test that looks for either word on
 * the screen fails there, unseen in Bootbox. It names the text by its key instead: said('locations.new.submit').
 */
const ROOT = join(__dirname, '../../..')
const LOOKS = /(?:\bname: |getBy(?:Text|Label|Placeholder|Title)\(|to(?:Have|Contain)Text\(|hasText: |sheet\(page, )[^\n]*?(['"`/])(?:(?!\1).)*\b(?:locations?|organizations?)\b(?:(?!\1).)*\1/i

describe('the end-to-end tests', () => {
  it('look for a renamed term by its key, never by the word', () => {
    const found = ['web/tests/e2e', 'phone/ui/tests/e2e'].map((folder) => join(ROOT, folder)).filter(existsSync).flatMap((folder) =>
      readdirSync(folder).filter((file) => file.endsWith('.ts')).flatMap((file) =>
        readFileSync(join(folder, file), 'utf8').split('\n').filter((line) => LOOKS.test(line.replace(/select [^`"]*? from [^`"]*/g, '').replace(/getByTestId\('[^']*'\)|said\('[^']*'\)|saying\('[^']*'\)|\/api\/[^'`]*/g, ''))).map((line) => `${file}: ${line.trim()}`)))
    expect(found).toEqual([])
  })
})
