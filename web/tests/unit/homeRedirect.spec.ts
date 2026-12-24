import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { setBackend } from '@/app/backend'
import { router } from '@/app/router'
import { homeTarget } from '@/modules/auth/home'
import { TOKEN_KEY } from '@/app/stores/auth'

const org = (slug: string, opens_at_start = false) => ({ uuid: slug, name: slug, slug, initial: 'O', accent: 'blue', role: 'viewer', last_used_at: null, opens_at_start })

/** Answers GET /organizations/mine with these organizations, or fails like a phone with no connection. */
function mine(orgs: ReturnType<typeof org>[] | 'offline') {
  vi.stubGlobal('fetch', vi.fn(async () => {
    if (orgs === 'offline') throw new TypeError('Failed to fetch')
    return new Response(JSON.stringify({ data: orgs }), { status: 200, headers: { 'Content-Type': 'application/json' } })
  }))
}

function signIn() {
  localStorage.setItem(TOKEN_KEY, '1|token')
  setActivePinia(createPinia())
}

/** "/" never stops on the bare sign-in layout: sign in, the organization the user opens every time, or the chooser. */
describe('the home route', () => {
  beforeEach(() => {
    setBackend(null) // the kit's own API: a product's backend answers differently
    localStorage.clear()
    sessionStorage.clear()
    setActivePinia(createPinia())
  })
  afterEach(() => vi.unstubAllGlobals())

  it('resolves "/" to the home route, which decides before it renders', () => {
    const match = router.resolve('/')
    expect(match.name).toBe('home')
    expect(match.matched.at(-1)?.beforeEnter).toBe(homeTarget)
  })

  it('sends a guest to sign in', async () => {
    expect(await homeTarget()).toEqual({ name: 'login' })
  })

  it('opens the organization the user chose to open every time', async () => {
    signIn()
    mine([org('kilima'), org('kilima-retail', true)])
    expect(await homeTarget()).toBe('/kilima-retail')
  })

  it('shows the chooser when the user did not choose one', async () => {
    signIn()
    mine([org('kilima'), org('kilima-retail')])
    expect(await homeTarget()).toEqual({ name: 'orgs' })
  })

  it('shows the chooser when the list cannot load (it has its own Retry)', async () => {
    signIn()
    mine('offline')
    expect(await homeTarget()).toEqual({ name: 'orgs' })
  })
})
