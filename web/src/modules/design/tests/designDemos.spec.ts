import { existsSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { DEMO_FILES } from '@/modules/design/pages/designData'

const pages = resolve(__dirname, '../pages')

describe('Design page demos', () => {
  it('every library entry names a demo file that exists', () => {
    const missing = Object.entries(DEMO_FILES).filter(([, file]) => !existsSync(resolve(pages, `demos/${file}Demo.vue`)))
    expect(missing).toEqual([])
  })
})
