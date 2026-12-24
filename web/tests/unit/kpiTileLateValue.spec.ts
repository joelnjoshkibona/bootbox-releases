import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { i18n } from '@/app/i18n'
import { KpiTile } from '@/components/app/kpi-tile'

/* A tile drawn before its figure arrives ('–' first, then a number) counts up to the number, never "NaN" (SIMs page). */
afterEach(() => vi.unstubAllGlobals())

describe('KpiTile with a late figure', () => {
  it('shows the number that arrives after a placeholder', async () => {
    vi.stubGlobal('matchMedia', (q: string) => ({ matches: q.includes('reduce'), media: q, addEventListener() {}, removeEventListener() {} }))
    const w = mount(KpiTile, { props: { label: 'Used of today\'s limit', value: '–', suffix: '%' }, global: { plugins: [i18n] } })
    await nextTick()
    expect(w.text()).not.toContain('NaN')

    await w.setProps({ value: 7 })
    await nextTick()
    expect(w.text()).not.toContain('NaN')
    expect(w.find('[aria-hidden="true"]').text()).toBe('7%')
    w.unmount()
  })
})
