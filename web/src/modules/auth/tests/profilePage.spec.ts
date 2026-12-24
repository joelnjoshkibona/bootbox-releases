import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { i18n } from '@/app/i18n'

/* The Profile page: the name is saved through PUT /profile/update, the password through PUT /profile/password with the
   length the server asks for in its hint, and the sign-in addresses are shown until their own Change opens. */
const calls: [string, { method?: string; body?: unknown } | undefined][] = []
vi.mock('@/app/lib/api', async (orig) => {
  const real = await orig<typeof import('@/app/lib/api')>()
  return {
    ...real,
    api: vi.fn(async (path: string, opts?: { method?: string; body?: unknown }) => {
      calls.push([path, opts])
      if (path === '/profile/password' && (opts?.body as { password?: string })?.password === 'short') {
        throw new real.ApiError(422, 'The given data was invalid.', { password: ['The password field must be at least 12 characters.'] })
      }
      return { data: {} }
    }),
  }
})

const { useAuthStore } = await import('@/app/stores/auth')
const ProfilePage = (await import('@/modules/auth/pages/ProfilePage.vue')).default

function mountPage() {
  const auth = useAuthStore()
  auth.user = { uuid: 'u1', name: 'Amina Juma', username: 'amina', email: 'amina.juma@kilimaretail.example', phone: null, password_min_length: 12 }
  vi.spyOn(auth, 'loadProfile').mockResolvedValue()
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: ProfilePage }] })
  return mount(ProfilePage, { global: { plugins: [i18n, router] } })
}

beforeEach(() => {
  setActivePinia(createPinia())
  calls.length = 0
  i18n.global.locale.value = 'en'
})

describe('Profile', () => {
  it('saves a changed name', async () => {
    const w = mountPage()
    await w.get('#profile-name').setValue('Amina J. Mushi')
    await w.get('form').trigger('submit')
    await flushPromises()
    expect(calls).toContainEqual(['/profile/update', { method: 'PUT', body: { name: 'Amina J. Mushi' } }])
  })

  it("asks for the server's length and shows its answer on the field", async () => {
    const w = mountPage()
    expect(w.text()).toContain('At least 12 characters')
    await w.get('#profile-current_password').setValue('Old!Passw0rd')
    await w.get('#profile-password').setValue('short')
    await w.get('#profile-password_confirmation').setValue('short')
    await w.findAll('form')[1].trigger('submit')
    await flushPromises()
    expect(w.text()).toContain('The password field must be at least 12 characters.')
  })
})
