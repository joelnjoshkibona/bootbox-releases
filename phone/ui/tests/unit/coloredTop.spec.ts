import { describe, expect, it } from 'vitest'
import { contrast, deriveAccent, PRESETS, topShade } from '@/components/app/accent-swatches/accentCore'
import { collectHomeActions, collectHomeFigures, type ModuleDefinition } from '@/app/modules'

/* An organization picks any accent; the colored top is made from it, and the white text on it must read, also over the light in its corner. */
describe('the colored top', () => {
  it('white text reads on every accent an organization can pick, light and dark', () => {
    const picked = [...Object.keys(PRESETS), '#ffffff', '#000000', '#ffff00', '#00ff00', '#ff0000', '#00ffff', '#ff00ff', '#c0c0c0', '#e6b800', '#0a5f2c']
    for (const value of picked) {
      const t = deriveAccent(value)!
      for (const [theme, primary] of [['light', t.l], ['dark', t.d]] as const) {
        const shade = topShade(primary, theme)
        expect(contrast('0 0% 100%', shade.top), `${value} ${theme}`).toBeGreaterThanOrEqual(7)
        expect(contrast('0 0% 100%', shade.light), `${value} ${theme}, its corner`).toBeGreaterThanOrEqual(4.5)
      }
    }
  })
})

describe('what modules put on Home', () => {
  const read = async () => ({ value: 1 })
  const mods: ModuleDefinition[] = [
    { key: 'Sales', homeActions: [{ key: 'pay', title: 'x', icon: 'Wallet', path: '/pay' }], homeFigures: [{ key: 'today', label: 'x', icon: 'Receipt', read }] },
    { key: 'Till', homeActions: [{ key: 'sell', title: 'x', icon: 'ShoppingCart', path: '/till', order: 1 }] },
  ]
  it('comes in its order, and a key used twice fails loudly', () => {
    expect(collectHomeActions(mods).map((a) => a.key)).toEqual(['sell', 'pay'])
    expect(() => collectHomeFigures([...mods, { key: 'Other', homeFigures: [{ key: 'today', label: 'x', icon: 'Receipt', read }] }])).toThrow(/declared twice/)
  })
})
