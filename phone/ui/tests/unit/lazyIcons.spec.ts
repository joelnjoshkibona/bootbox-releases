import { describe, expect, it } from 'vitest'
import { iconsModule, lazyIconsModule } from '../../build/iconNames'

// Lucide's names → files, as plainNames gives them (an old alias points at a newer file)
const plain = new Map([
  ['Bell', 'bell'],
  ['Calendar', 'calendar'],
  ['Home', 'house'],
  ['House', 'house'],
  ['Zap', 'zap'],
])
const DIR = 'lucide-vue-next/dist/esm/icons'

describe('the phone\'s lazy icons in one module', () => {
  const main = iconsModule(['Bell'], plain, DIR, 'virtual:lazy')
  const lazy = lazyIconsModule(['Bell'], plain, DIR)

  it('keeps the icons the code names in app.js, imported from their own files', () => {
    expect(main).toContain(`import I0 from "${DIR}/bell.js"`)
    expect(main).not.toContain(`import("${DIR}/`)
  })

  it('loads every other icon from the one lazy module, by the same index the lazy module exports', () => {
    const loaders = [...main.matchAll(/"([a-z-]+)": \(\) => lazy\(\)\.then\(\(m\) => \(\{ default: m\.(L\d+) \}\)\)/g)].map((m) => [m[1], m[2]])
    const exported = Object.fromEntries([...lazy.matchAll(/export \{ default as (L\d+) \} from "[^"]+\/([a-z-]+)\.js"/g)].map((m) => [m[1], m[2]]))
    expect(loaders.map(([file]) => file)).toEqual(['calendar', 'house', 'zap'])
    for (const [file, local] of loaders) expect(exported[local]).toBe(file)
    expect(main).toContain(`const lazy = () => import("virtual:lazy")`)
  })
})
