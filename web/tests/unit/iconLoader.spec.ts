// icons the code names are in app.js; an icon only data names loads on first use, and none may ever be missing.
import * as lucide from 'lucide-vue-next'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { h, type Component } from 'vue'
import { iconsModule, parseLucideExports, plainNames } from '../../build/iconNames'
import { icons } from '@/components/ui/icon/icons'
import { createIconLoader } from '@/components/ui/icon/loader'
import { aliases, loaders, staticIcons } from 'virtual:bootbox-icons'

// Stand-in icons for the loader's own tests (functional components, like Lucide's).
const A: Component = () => h('svg', { 'data-a': '' })
const B: Component = () => h('svg', { 'data-b': '' })

describe('build/iconNames', () => {
  const barrel = `import * as index from './icons/index.js';
export { default as AArrowDown, default as AArrowDownIcon, default as LucideAArrowDown } from './icons/a-arrow-down.js';
export { default as AlertTriangle, default as AlertTriangleIcon, default as LucideAlertTriangle, default as LucideTriangleAlert, default as TriangleAlert, default as TriangleAlertIcon } from './icons/triangle-alert.js';
export { default as Heading2, default as Heading2Icon, default as LucideHeading2 } from './icons/heading-2.js';
export { default as Icon } from './Icon.js';`

  it('writes static icons as file imports and the rest as one dynamic import per file', () => {
    const code = iconsModule(['TriangleAlert'], plainNames(parseLucideExports(barrel)), 'lucide-vue-next/dist/esm/icons')
    expect(code).toContain(`import I0 from "lucide-vue-next/dist/esm/icons/triangle-alert.js"`)
    expect(code).not.toContain(`from 'lucide-vue-next'`)
    expect(code).toContain(`"AlertTriangle": I0`)
    expect(code).toContain(`"TriangleAlert": I0`)
    expect(code).toContain(`"a-arrow-down": () => import("lucide-vue-next/dist/esm/icons/a-arrow-down.js")`)
    expect(code).not.toContain(`import("lucide-vue-next/dist/esm/icons/triangle-alert.js")`)
  })
})

describe('createIconLoader', () => {
  afterEach(() => vi.useRealTimers())

  it('gives static icons at once, unknown names null, others after one fetch', async () => {
    const load = vi.fn(async () => ({ default: B }))
    const L = createIconLoader({ staticIcons: { Check: A }, loaders: { 'arrow-up': load, 'triangle-alert': load }, aliases: { AlertTriangle: 'triangle-alert' } })
    expect(L.now('Check')).toBe(A)
    expect(L.now('CheckIcon')).toBe(A)
    expect(L.now('NoSuchIcon')).toBeNull()
    expect(L.now('')).toBeNull()
    expect(L.now('ArrowUp')).toBeUndefined()
    const [x, y] = await Promise.all([L.load('ArrowUp'), L.load('LucideArrowUp')])
    expect(x).toBe(B)
    expect(y).toBe(B)
    expect(load).toHaveBeenCalledTimes(1)
    expect(L.now('ArrowUp')).toBe(B)
    expect(await L.load('AlertTriangle')).toBe(B)
    expect(await L.load('Nope')).toBeNull()
  })

  it('retries a failed fetch until it arrives, at once when the browser is back online', async () => {
    vi.useFakeTimers()
    let calls = 0
    const L = createIconLoader(
      { staticIcons: {}, loaders: { star: async () => (++calls < 3 ? Promise.reject(new Error('offline')) : { default: A }) }, aliases: {} },
      { retryMs: () => 60_000 },
    )
    const p = L.load('Star')
    await vi.advanceTimersByTimeAsync(0)
    expect(calls).toBe(1)
    await vi.advanceTimersByTimeAsync(60_000)
    expect(calls).toBe(2)
    window.dispatchEvent(new Event('online'))
    await vi.advanceTimersByTimeAsync(0)
    expect(calls).toBe(3)
    expect(await p).toBe(A)
  })
})

// Vitest loads the lucide-vue-next barrel as its own copy, so an icon is compared by what it draws: Lucide's icons are
// functional components that render the base Icon with their name and SVG nodes.
type Drawn = { props: { name: string; iconNode: unknown } }
const draws = (c: Component) => {
  const v = (c as unknown as (p: object, ctx: object) => Drawn)({}, { slots: {}, attrs: {}, emit: () => {} })
  return { name: v.props.name, iconNode: v.props.iconNode }
}

// Last: it loads every icon, so nothing after it would still be pending.
describe('the generated icon map', () => {
  const exported = Object.entries(lucide).filter(([n]) => /^[A-Z]/.test(n) && !['Icon', 'createLucideIcon'].includes(n) && n !== 'icons') as [string, Component][]

  it('keeps the icons the code names in app.js', () => {
    for (const n of ['Check', 'Plus', 'LoaderCircle', 'ShoppingCart', 'Bold', 'X']) {
      const c = icons.now(n)
      expect(c, n).toBeTruthy()
      expect(draws(c as Component), n).toEqual(draws((lucide as unknown as Record<string, Component>)[n]))
    }
    expect(Object.keys(staticIcons).length).toBeLessThan(600)
    expect(Object.keys(loaders).length).toBeGreaterThan(1000)
  })

  it('resolves every name lucide-vue-next exports to the same icon, none missing', async () => {
    expect(exported.length).toBeGreaterThan(4000)
    for (const [name, component] of exported) {
      const c = icons.now(name) ?? (await icons.load(name))
      expect(c, name).toBeTruthy()
      expect(draws(c as Component), name).toEqual(draws(component))
    }
    expect(Object.keys(aliases).length).toBeLessThan(400)
  }, 60_000)
})
