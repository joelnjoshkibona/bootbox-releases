import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it } from 'vitest'
import { useAuthStore } from '@/app/stores/auth'

/* A product switches Core features off (config/modules.php); the profile says which, and the web hides them. A feature
   the server does not name (an older API, another backend) counts as on. */
beforeEach(() => setActivePinia(createPinia()))

describe('features', () => {
  it('follows the profile, and a feature it does not name is on', () => {
    const auth = useAuthStore()
    expect(auth.feature('view_as')).toBe(true) // nobody signed in yet
    auth.user = { uuid: 'u1', name: 'Amina Juma', username: 'amina', email: null, phone: null, features: { view_as: false, calendar: true } }
    expect(auth.feature('view_as')).toBe(false)
    expect(auth.feature('calendar')).toBe(true)
    expect(auth.feature('api_keys')).toBe(true)
  })
})
