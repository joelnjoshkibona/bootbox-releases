import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { existsSync } from 'node:fs'
import { MARK_SVG } from '@brand/mark'
import { LOADER } from '@brand/loader'

// the web app's own brand/; the phone app, when it sits beside it, keeps its own copy of the mark, which must be the same
const web = resolve(__dirname, '../..')
const read = (p: string) => readFileSync(resolve(web, p), 'utf8')
const readWeb = read
const phoneSource = resolve(web, '../phone/brand/mark.svg')
const inner = (svg: string) => svg.replace(/^<svg[^>]*>/, '').replace(/<\/svg>\s*$/, '').trim()

describe('the brand mark (docs/guide/13-branding.md)', () => {
  it('is what brand/mark.svg draws: run `npm run brand` after changing it', () => {
    expect(inner(MARK_SVG)).toBe(inner(read('brand/mark.svg')))
  })

  it.skipIf(!existsSync(phoneSource))('is the same mark as the phone app\'s beside it (each draws its own with npm run brand)', () => {
    expect(readFileSync(phoneSource, 'utf8')).toBe(read('brand/mark.svg'))
  })

  it('is in the boot curtain (or the product\'s boot loader is), and the curtain says the product\'s name', () => {
    const html = readWeb('index.html')
    const block = (JSON.parse(read('brand/boot.json')) as { loader: string }).loader
    if (LOADER.boot || LOADER.page) expect(inner(/<div class="p-loader">([\s\S]*?)<\/div>/.exec(block)![1])).toBe(inner((LOADER.boot ?? LOADER.page)!))
    else expect(inner(/<!--brand:mark-->([\s\S]*?)<!--\/brand:mark-->/.exec(block)![1])).toBe(inner(read('brand/mark.svg')))
    const brand = JSON.parse(readWeb('src/app/i18n/locales/en/shell.json')).brand as string
    expect(html).toContain(`<p>Loading ${brand}…</p>`)
  })

  it("the product's brand is in its brand/ folder only: no platform file carries it", () => {
    const html = readWeb('index.html')
    expect(html).toMatch(/\/\* brand:style[^*]*\*\//) // filled from brand/boot.json by the build
    expect(html).toMatch(/<!--brand:loader[^>]*-->/)
    expect(html).not.toContain('<svg')
    expect(readWeb('src/app/styles/tokens.css')).not.toContain('brand:accent')
    expect(readWeb('src/app/styles/base.css')).toContain("@import '../../../brand/brand.css';")
    const accent = (JSON.parse(read('brand/brand.json')) as { accent: string }).accent
    expect(readWeb('src/components/app/accent-swatches/accents.ts')).toContain("export const DEFAULT_ACCENT: string = brand.accent")
    expect(read('brand/brand.css')).toContain('--primary:')
    expect(accent).toMatch(/^([a-z]+|#[0-9a-f]{6})$/)
  })

  it('the curtain loader is what brand/loader-*.svg draw (none: the ring and the mark)', () => {
    const file = (f: string) => (existsSync(resolve(web, 'brand', f)) ? read(`brand/${f}`).trim().replace(/\s*\n\s*/g, ' ') : null)
    expect(LOADER).toEqual({ page: file('loader-page.svg'), boot: file('loader-boot.svg') })
  })

  it('uses the ink of its tile, not a color of its own', () => {
    expect(read('brand/mark.svg')).toContain('currentColor')
    expect(read('brand/mark.svg')).not.toMatch(/#[0-9a-f]{3,6}\b|rgb\(|hsl\(/i)
  })
})
