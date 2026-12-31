import { flushPromises, mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { productSettings, readSignInLook, SIGN_IN } from '@/app/product'
import { i18n } from '@/app/i18n'

const SVG = '<svg viewBox="0 0 60 20"><path stroke="currentColor" d="M1 19L30 1"/></svg>'

/** The sign-in of a product with these settings and drawings. */
async function signIn(sign_in: object, drawings: { logo?: string; line?: string } = {}) {
  vi.resetModules()
  const real = await vi.importActual<typeof import('@/app/product')>('@/app/product')
  vi.doMock('@/app/product', () => ({ ...real, signInLook: real.readSignInLook({ sign_in }), productSubtitle: () => 'Claims and policies' }))
  vi.doMock('@/components/app/brand/drawings', () => ({ WIDE_LOGO: drawings.logo ?? null, LINE: { foot: drawings.line ?? null, fill: drawings.line ?? null } }))
  const AuthLayout = (await import('@/modules/auth/pages/AuthLayout.vue')).default
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { template: '<p>The step</p>' } }] })
  await router.push('/')
  const page = mount(AuthLayout, { global: { plugins: [router, i18n] } })
  await flushPromises()
  return page
}

/* A product chooses how its sign-in looks (docs/guide/13-branding.md); without a choice nothing is different. */
describe("a product's sign-in", () => {
  afterEach(() => {
    vi.resetModules()
    vi.doUnmock('@/app/product')
    vi.doUnmock('@/components/app/brand/drawings')
  })

  it('without settings: the brand panel, the form on its right, no drawing', async () => {
    const page = await signIn({})
    expect(page.attributes('data-signin')).toBe('right')
    expect(page.find('aside.brand-panel').classes()).not.toContain('lg:order-2')
    expect(page.find('[data-testid=wide-logo], [data-testid=signin-line], [data-testid=signin-tagline]').exists()).toBe(false)
  })

  it('centered: no brand panel, the wide logo and the short line over the step, on the brand color or the plain page', async () => {
    const page = await signIn({ layout: 'card' }, { logo: SVG, line: SVG })
    expect(page.find('aside').exists()).toBe(false)
    expect(page.find('main').classes()).toContain('si-ink')
    expect(page.find('.si-card').text()).toBe('The step')
    expect(page.findAll('[data-testid=wide-logo]')).toHaveLength(1)
    expect(page.find('[data-testid=signin-tagline]').text()).toBe('Claims and policies')
    expect(page.findAll('[data-testid=signin-line]')).toHaveLength(1)
    expect((await signIn({ layout: 'center', ground: 'plain' })).find('.si-ink, .si-card').exists()).toBe(false)
    expect((await signIn({ layout: 'center', line: 'off' }, { line: SVG })).find('[data-testid=signin-line]').exists()).toBe(false)
  })

  it('a value there is not is the default, and this product names only ones there are', () => {
    expect(readSignInLook({ sign_in: { layout: 'middle' as 'center', ground: 'plain' } })).toEqual({ layout: 'right', ground: 'plain', line: 'foot' })
    for (const [key, value] of Object.entries(productSettings.sign_in ?? {})) expect(SIGN_IN[key as keyof typeof SIGN_IN], key).toContain(value)
  })
})
