import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { ACCENT_KEYS, ACCENTS, accentChecks, DEFAULT_ACCENT, deriveAccent, isAccent, tokensOf } from '@/components/app/accent-swatches'
import { ACCENT_CURTAIN_KEY, ACCENT_STORAGE_KEY, ACCENT_STYLE_ID, accentCss, accentVars, applyAccent } from '@/app/composables/useAccent'

vi.mock('@/app/lib/api', async (orig) => ({ ...(await orig<typeof import('@/app/lib/api')>()), api: vi.fn() }))
const { api } = await import('@/app/lib/api')
const { useOrgStore } = await import('@/app/stores/org')

/* the organization's accent recolors primary, ring, its foreground and the curtain, nothing else. */
const style = () => document.getElementById(ACCENT_STYLE_ID)?.textContent ?? ''
beforeEach(() => {
  document.getElementById(ACCENT_STYLE_ID)?.remove()
  localStorage.clear()
})

// the kit's accent vectors, as of the kit version in the name (the release check keeps the parts' copies equal)
const vectors = JSON.parse(readFileSync(resolve(__dirname, 'fixtures/accent-vectors.kit-2.1.0.json'), 'utf8'))
const def = tokensOf(DEFAULT_ACCENT)

describe('accents table', () => {
  it("the product default's tokens are what brand/brand.css and the boot curtain paint first (npm run brand writes both)", () => {
    const block = readFileSync(resolve(__dirname, '../../brand/brand.css'), 'utf8')
    expect(block).toContain(`:root{ --primary:${def.l}; --primary-foreground:${def.lfg}; --ring:${def.l}; --curtain:${def.cl}; --curtain-fg:${def.clfg} }`)
    expect(block).toContain(`:root[data-theme="dark"]{ --primary:${def.d}; --primary-foreground:${def.dfg}; --ring:${def.d}; --curtain:${def.cd}; --curtain-fg:${def.cdfg} }`)
    const html = readFileSync(resolve(__dirname, '../../index.html'), 'utf8')
    const boot = (JSON.parse(readFileSync(resolve(__dirname, '../../brand/boot.json'), 'utf8')) as { style: string }).style
    expect(boot).toContain(`#boot-curtain { --curtain: ${def.cl}; --curtain-fg: ${def.clfg} }`)
    expect(boot).toContain(`:root[data-theme='dark'] #boot-curtain { --curtain: ${def.cd}; --curtain-fg: ${def.cdfg} }`)
    // the boot script reads the stored curtain pair, the one applyAccent writes
    expect(html).toContain(`localStorage.getItem('${ACCENT_CURTAIN_KEY}')`)
  })
})

describe('accent derivation', () => {
  it('reproduces the kit vectors exactly (the API is checked against the same file)', () => {
    expect(vectors.cases.length).toBeGreaterThan(50)
    for (const c of vectors.cases) expect(deriveAccent(c.input), c.input).toEqual(c.tokens)
  })

  it('every preset and 5,000 random colors pass all six rules after derivation', () => {
    let seed = 46
    const rand = () => ((seed = (seed * 1103515245 + 12345) % 2147483648) / 2147483648)
    const values = [...ACCENT_KEYS, ...Array.from({ length: 5000 }, () => '#' + Math.floor(rand() * 0xffffff).toString(16).padStart(6, '0'))]
    for (const v of values) {
      const failed = accentChecks(deriveAccent(v)!).filter((c) => !c.pass)
      expect(failed, v).toEqual([])
    }
  })

  it('refuses anything but a preset or #rrggbb, and says when a color was darkened', () => {
    for (const bad of ['', 'green', '#abc', 'ffd400', '#12345g', '#ffd4000', null, undefined]) {
      expect(isAccent(bad), String(bad)).toBe(false)
      expect(deriveAccent(bad as string)).toBeNull()
    }
    expect(deriveAccent('#FFD400')).toMatchObject({ value: '#ffd400', preset: false, l: '50 100% 26.5%', adjusted: { from: '#ffd400', to: '#877100' } })
    expect(deriveAccent('#166445')!.adjusted).toBeNull()
  })
})

describe('applyAccent', () => {
  it('a color derives every token, and the server tokens are painted as they are', () => {
    const t = deriveAccent('#ffd400')!
    expect(applyAccent('#FFD400')).toBe('#ffd400')
    expect(style()).toBe(accentCss(t))
    expect(style().split('\n')[0]).toBe(`html:root{--primary:${t.l};--ring:${t.l};--primary-foreground:${t.lfg};--curtain:${t.cl};--curtain-fg:${t.clfg}}`)
    expect(JSON.parse(localStorage.getItem(ACCENT_CURTAIN_KEY)!)).toEqual([t.cl, t.clfg, t.cd, t.cdfg])

    const server = { ...deriveAccent('#166445')!, l: '156 64% 20%' } // what the API stored wins over a local derivation
    expect(applyAccent(server)).toBe('#166445')
    expect(accentVars(server, 'light')['--primary']).toBe('156 64% 20%')
    expect(style()).toContain('--primary:156 64% 20%')
    // malformed tokens are not painted: the value is derived instead
    const bad = { ...deriveAccent('#166445')!, l: 'red; background:url(x)' }
    expect(accentVars(bad, 'light')['--primary']).toBe(deriveAccent('#166445')!.l)
  })

  it('still applies when storage is blocked', () => {
    const set = vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
      throw new Error('blocked')
    })
    expect(applyAccent('amber')).toBe('amber')
    expect(style()).toContain(ACCENTS.amber.l)
    set.mockRestore()
  })
})

describe('org store applies the accent', () => {
  const mine = [
    { uuid: 'o1', name: 'Kilima Retail', slug: 'kilima-retail', initial: 'O', accent: 'rose', role: 'owner', last_used_at: null },
    { uuid: 'o2', name: 'Pwani Agro', slug: 'pwani-agro', initial: 'P', accent: 'teal', role: 'viewer', last_used_at: null },
  ]
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.mocked(api).mockReset()
  })

  it('on setCurrent, on an accent change and back to the product default on clear', async () => {
    vi.mocked(api).mockResolvedValueOnce({ data: structuredClone(mine) })
    const orgs = useOrgStore()
    await orgs.fetchMine()
    orgs.setCurrent('kilima-retail')
    expect(document.getElementById(ACCENT_STYLE_ID)?.dataset.accent).toBe('rose')
    orgs.setCurrent('pwani-agro')
    expect(document.getElementById(ACCENT_STYLE_ID)?.dataset.accent).toBe('teal')
    orgs.orgs[1].accent = 'slate'
    await nextTick()
    expect(document.getElementById(ACCENT_STYLE_ID)?.dataset.accent).toBe('slate')
    orgs.clear()
    expect(document.getElementById(ACCENT_STYLE_ID)?.dataset.accent).toBe(def.value)
    expect(localStorage.getItem(ACCENT_STORAGE_KEY)).toBe(def.value)
  })
})
