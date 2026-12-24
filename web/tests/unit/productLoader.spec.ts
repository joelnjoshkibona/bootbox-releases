import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

const loader = vi.hoisted(() => ({ LOADER: { page: null as string | null, boot: null as string | null } }))
vi.mock('@brand/loader', () => loader)

import { ProductLoader } from '@/components/app/brand'

const PAGE = '<svg viewBox="0 0 64 64"><circle cx="32" cy="32" r="30" fill="currentColor"/></svg>'
const BOOT = '<svg viewBox="0 0 220 140"><rect width="220" height="140" fill="currentColor"/></svg>'

describe('ProductLoader', () => {
  it('renders nothing without a product loader, so the curtain keeps its ring', () => {
    loader.LOADER.page = null
    loader.LOADER.boot = null
    expect(mount(ProductLoader).find('[data-product-loader]').exists()).toBe(false)
  })

  it('page: square at its size; boot falls back to page', () => {
    loader.LOADER.page = PAGE
    loader.LOADER.boot = null
    const page = mount(ProductLoader, { props: { size: 56 } }).get('svg')
    expect([page.attributes('width'), page.attributes('height')]).toEqual(['56', '56'])
    const boot = mount(ProductLoader, { props: { kind: 'boot', size: 150 } }).get('svg')
    expect(boot.attributes('viewBox')).toBe('0 0 64 64')
  })

  it('boot: its own drawing, width only (it keeps its aspect)', () => {
    loader.LOADER.page = PAGE
    loader.LOADER.boot = BOOT
    const w = mount(ProductLoader, { props: { kind: 'boot', size: 150 } })
    expect(w.get('[data-product-loader]').classes()).toContain('p-loader')
    const svg = w.get('svg')
    expect(svg.attributes('viewBox')).toBe('0 0 220 140')
    expect([svg.attributes('width'), svg.attributes('height')]).toEqual(['150', undefined])
  })
})
