import { describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'

/* The phone's Design page (debug builds): the shell's pieces no Bootbox screen uses yet, each working with demo data. */
const toasts: string[] = []
vi.mock('@/components/app/toast', () => ({ toast: (title: string) => toasts.push(title) }))

const { i18n } = await import('@/app/i18n')
const DesignPage = (await import('@/modules/design/screens/DesignPage.vue')).default

async function mountPage() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/design', name: 'design', component: DesignPage },
      { path: '/', name: 'home', component: { template: '<i />' } },
    ],
  })
  await router.push('/design')
  const w = mount(DesignPage, { attachTo: document.body, global: { plugins: [router, i18n], stubs: { Header: true, Teleport: true } } })
  return { w, router }
}

describe('Design page', () => {
  it('the hidden space opens only with its passphrase typed into search, and leaving the page locks it', async () => {
    const { w, router } = await mountPage()
    const fields = w.findAll('[data-testid="design-hidden"] input[type="password"]')
    await fields[0].setValue('mlango wa siri')
    await fields[1].setValue('mlango wa siri')
    await w.find('[data-testid="design-hidden"] form').trigger('submit')
    await flushPromises()
    await w.findAll('[data-testid="design-hidden"] button').at(-1)!.trigger('click') // "I wrote it down"
    await flushPromises()

    await w.find('[data-testid="design-search"]').setValue('tasks')
    await w.find('[data-testid="design-hidden"] form').trigger('submit')
    await flushPromises()
    expect(toasts.at(-1)).toContain('No results')
    expect(w.find('[data-testid="design-hidden-open"]').exists()).toBe(false)

    await w.find('[data-testid="design-search"]').setValue('mlango wa siri')
    await w.find('[data-testid="design-hidden"] form').trigger('submit')
    await flushPromises()
    expect(w.find('[data-testid="design-hidden-open"]').exists()).toBe(true)

    await router.push('/')
    await flushPromises()
    w.unmount()
    const again = await mountPage()
    expect(again.w.find('[data-testid="design-hidden-open"]').exists(), 'locked after leaving').toBe(false)
    expect(again.w.find('[data-testid="design-search"]').exists(), 'the passphrase is kept').toBe(true)
    again.w.unmount()
  })
})
