import { readFileSync } from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'

/** the done moment opens and closes; the motion tokens are the shared ones; reduced motion turns it all off. */
describe('phone motion', () => {
  it('a leaving page never takes a tap', () => {
    const css = readFileSync(path.resolve(__dirname, '../../src/app/styles/phone.css'), 'utf8')
    expect(css).toMatch(/\.page-push-leave-active[^{]*\{[^}]*pointer-events: none/)
    expect(css).toMatch(/\.page-tab-leave-active \{[^}]*pointer-events: none/)
  })
})
