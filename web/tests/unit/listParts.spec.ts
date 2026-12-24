import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { computed, nextTick, ref } from 'vue'
import { ListFooter, type ListFooterController } from '@/components/app/list-footer'
import { i18n } from '@/app/i18n'

const global = { plugins: [i18n] }

function controller(total: number, page = 1, perPage = 10) {
  const p = ref(page)
  const pp = ref(perPage)
  const goToPage = vi.fn((n: number) => (p.value = n))
  const setPerPage = vi.fn((n: number) => (pp.value = n))
  const list: ListFooterController = { meta: computed(() => ({ total, current_page: p.value, per_page: pp.value, last_page: Math.max(1, Math.ceil(total / pp.value)) })), page: p, perPage: pp, goToPage, setPerPage }
  return { list, goToPage, setPerPage }
}

describe('ListFooter', () => {
  it('shows the range and pages with Previous / Next', async () => {
    const { list, goToPage } = controller(84)
    const w = mount(ListFooter, { props: { list }, global })
    expect(w.text()).toContain('1–10 of 84')
    expect(w.text()).toContain('Page 1 of 9')
    const prev = w.get('button[aria-label="Previous"]')
    const next = w.get('button[aria-label="Next"]')
    expect(prev.attributes('disabled')).toBeDefined()
    await next.trigger('click')
    expect(goToPage).toHaveBeenCalledWith(2)
    await nextTick()
    expect(w.text()).toContain('11–20 of 84')
    expect(w.get('button[aria-label="Previous"]').attributes('disabled')).toBeUndefined()
  })
})
