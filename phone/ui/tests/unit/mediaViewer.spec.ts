import { describe, expect, it, vi, beforeEach } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

/* A file on the phone opens full screen, before or after it is sent, with Share. */
vi.mock('vue-i18n', () => ({ useI18n: () => ({ t: (k: string) => k }) }))
vi.mock('@/components/ui/Sheet.vue', () => ({ default: { props: ['open', 'title', 'sub'], template: '<div v-if="open" data-testid="sheet"><h2 data-testid="title">{{ title }}</h2><p data-testid="sub">{{ sub }}</p><slot /><slot name="footer" /></div>' } }))
const files = vi.hoisted(() => ({ url: vi.fn() }))
vi.mock('@/app/data', () => ({ mediaFiles: files }))
const share = vi.hoisted(() => ({ shareBlob: vi.fn(async () => 'shared') }))
vi.mock('@/app/device/share', () => share)

import MediaView from '@/components/ui/MediaView.vue'

beforeEach(() => {
  files.url.mockReset()
  vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: vi.fn(() => 'blob:x'), revokeObjectURL: vi.fn() }))
  share.shareBlob.mockClear()
})

describe('the file viewer on the phone', () => {
  it('opens a photo not sent yet full screen and shares it', async () => {
    files.url.mockResolvedValue('http://127.0.0.1/files/01abc')
    vi.stubGlobal('fetch', vi.fn(async () => ({ blob: async () => new Blob(['x'], { type: 'image/jpeg' }) })))
    const w = mount(MediaView, { props: { value: 'local:01abc', title: 'Photo' }, attachTo: document.body })
    await flushPromises()
    await w.find('button[data-testid="media-view"]').trigger('click')
    await flushPromises()
    expect(w.find('[data-testid="media-viewer-image"]').exists()).toBe(true)
    expect(w.find('[data-testid="sub"]').text()).toBe('pickers.notSent')
    await w.find('[data-testid="media-viewer-share"]').trigger('click')
    await flushPromises()
    expect(share.shareBlob).toHaveBeenCalledWith(expect.any(Blob), 'Photo.jpg', 'Photo')
    w.unmount()
  })
})
