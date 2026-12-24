import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { MARK_SVG } from '@brand/mark'

/** The phone app's mark is its own brand/mark.svg, drawn by npm run brand (scripts/brand.mjs) in phone/. */
const phone = resolve(__dirname, '../../..')
const inner = (svg: string) => svg.replace(/^<svg[^>]*>/, '').replace(/<\/svg>\s*$/, '').trim()
const source = readFileSync(resolve(phone, 'brand/mark.svg'), 'utf8')

describe('the phone\'s brand mark', () => {
  it('is what brand/mark.svg draws: run `npm run brand` after changing it', () => {
    expect(inner(MARK_SVG)).toBe(inner(source))
  })

  it("the product's brand is in its brand/ folder only: no platform file carries it", () => {
    const read = (p: string) => readFileSync(resolve(phone, p), 'utf8')
    expect(read('ui/src/app/styles/tokens.css')).not.toContain('brand:accent')
    expect(read('ui/src/app/styles/phone.css')).not.toContain('--splash-open-at:')
    expect(read('ui/src/app/styles/base.css')).toContain("@import '../../../../brand/brand.css';")
    expect(read('ui/src/components/app/accent-swatches/accents.ts')).toContain('export const DEFAULT_ACCENT: string = brand.accent')
    expect(read('config/mobile-splashscreen.php')).toContain("base_path('brand/splash.json')")
    const splash = JSON.parse(read('brand/splash.json')) as { light: string; dark: string }
    expect(splash.light).toMatch(/^#[0-9A-F]{6}$/i)
    expect(splash.dark).toMatch(/^#[0-9A-F]{6}$/i)
  })
})
