import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { i18n } from '@/app/i18n'

/* A location's coordinates on its Details form: both or neither, each in its range, and Use my position, which fills
   both from the device when tapped and says in words why it could not. */
const edits: Record<string, unknown>[] = []
vi.mock('@/modules/locations/pages/lib', async (orig) => {
  const real = await orig<typeof import('@/modules/locations/pages/lib')>()
  return {
    ...real,
    locationTypeOptions: async () => [],
    locationsClient: () => ({ edit: async (_uuid: string, body: Record<string, unknown>) => edits.push(body) }),
    locationsApi: { ...real.locationsApi, view: async () => LOC },
  }
})
vi.mock('@/app/backend', () => ({ backend: () => ({ capabilities: { locationExtras: true } }) }))
vi.mock('@/components/app/drafts', () => ({
  useFormDraft: () => ({ arm: () => {}, flush: async () => {}, discardOnSuccess: async () => {}, state: { value: 'idle' } }),
  DraftBanner: { render: () => null },
  DraftStatus: { render: () => null },
}))

const LOC = {
  uuid: 'loc-1', name: 'Arusha Branch', code: 'ARU-01', is_root: false, parent_id: 2, location_type_id: 5, status_id: 1,
  address: null, district: null, region: null, phone: null, email: null, latitude: null, longitude: null,
  opening_hours: null, directions: null, photo: null, parent: { id: 2, label: 'Northern Zone' }, subtree_ids: [1],
  counts: { users_here: 0, users_total: 0, descendants: 0, children: 0 },
}
const LocationDetails = (await import('@/modules/locations/pages/LocationDetails.vue')).default

function open() {
  return mount(LocationDetails, {
    props: { loc: LOC as never, canEdit: true, editing: true },
    global: { plugins: [i18n], stubs: { ApiSelect: true, FilePicker: true, RichText: true, MediaThumb: true, RecordLink: true } },
  })
}
const save = (w: ReturnType<typeof open>) => w.findAll('button').find((b) => b.attributes('type') === 'submit')!
function device(answer: (ok: PositionCallback, fail: PositionErrorCallback) => void) {
  Object.defineProperty(navigator, 'geolocation', { configurable: true, value: { getCurrentPosition: answer } })
}

beforeEach(() => {
  setActivePinia(createPinia())
  edits.length = 0
  i18n.global.locale.value = 'en'
})
afterEach(() => {
  Reflect.deleteProperty(navigator, 'geolocation')
})

describe("a location's coordinates", () => {
  it('are both or neither, each in its range, before Save', async () => {
    const w = open()
    await w.find('#ld-lat').setValue('-3.3693')
    expect(w.text()).toContain('Give the longitude too, or clear both.')
    expect(save(w).attributes('disabled')).toBeDefined()

    await w.find('#ld-lng').setValue('190')
    expect(w.text()).toContain('A longitude is a number from -180 to 180.')
    await w.find('#ld-lng').setValue('36.6881')
    expect(save(w).attributes('disabled')).toBeUndefined()
  })

  it('Use my position fills both, says how accurate it is, and saves them as numbers', async () => {
    device((ok) => ok({ coords: { latitude: -3.3693123, longitude: 36.6881, accuracy: 12.4 } } as GeolocationPosition))
    const w = open()
    await w.find('[data-testid="use-position"] button').trigger('click')
    expect((w.find('#ld-lat').element as HTMLInputElement).value).toBe('-3.369312')
    expect((w.find('#ld-lng').element as HTMLInputElement).value).toBe('36.688100')
    expect(w.text()).toContain('accurate to about 12 m')

    await w.find('form').trigger('submit')
    await flushPromises()
    expect(edits).toHaveLength(1)
    expect(edits[0]).toMatchObject({ latitude: -3.369312, longitude: 36.6881 })
  })

  it('says why the device could not tell its position', async () => {
    device((_ok, fail) => fail!({ code: 1, PERMISSION_DENIED: 1, POSITION_UNAVAILABLE: 2, TIMEOUT: 3, message: '' } as GeolocationPositionError))
    const w = open()
    await w.find('[data-testid="use-position"] button').trigger('click')
    expect(w.text()).toContain('Location is blocked for this site.')
    expect((w.find('#ld-lat').element as HTMLInputElement).value).toBe('')

    device((_ok, fail) => fail!({ code: 3, PERMISSION_DENIED: 1, POSITION_UNAVAILABLE: 2, TIMEOUT: 3, message: '' } as GeolocationPositionError))
    await w.find('[data-testid="use-position"] button').trigger('click')
    expect(w.text()).toContain('Finding your position took too long.')
  })
})
