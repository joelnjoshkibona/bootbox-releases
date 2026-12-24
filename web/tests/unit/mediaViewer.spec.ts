import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { createPinia, setActivePinia } from 'pinia'
import { i18n } from '@/app/i18n'
import { MediaViewer, mediaSourceKey, provideUploads, type MediaItem, type MediaSource } from '@/components/app/media'
import FilePicker from '@/components/app/media/FilePicker.vue'

/** One viewer for a file, before and after upload; a form waits for its uploads. */
const item = (type: MediaItem['type'], name: string): MediaItem => ({ id: `m-${name}`, name, type, size: 2048 }) as MediaItem
const source = (over: Partial<MediaSource> = {}): MediaSource => ({
  info: async (id) => item('image', id),
  list: async () => [],
  upload: () => new Promise(() => undefined), // never settles: an upload in progress
  download: vi.fn(async () => new Blob(['x'], { type: 'application/pdf' })),
  ...over,
})
const body = () => document.body

beforeEach(() => {
  setActivePinia(createPinia())
  let n = 0
  vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: vi.fn(() => `blob:test-${++n}`), revokeObjectURL: vi.fn() }))
})
afterEach(() => {
  document.body.innerHTML = ''
})

describe('MediaViewer', () => {
  it('shows a PDF from the library as the document, and downloads it', async () => {
    const src = source()
    const w = mount(MediaViewer, { props: { open: true, item: item('pdf', 'report.pdf') }, attachTo: body(), global: { plugins: [i18n], provide: { [mediaSourceKey as symbol]: src } } })
    await flushPromises()
    expect(body().querySelector('[data-testid="media-viewer-pdf"]')?.getAttribute('src')).toMatch(/^blob:test-/)
    ;(body().querySelector('[data-testid="media-viewer-download"]') as HTMLButtonElement).click()
    await flushPromises()
    expect(src.download).toHaveBeenCalled()
    w.unmount()
  })
})

describe('a form waits for its uploads', () => {
  it('counts a file while it uploads', async () => {
    let uploads: { busy: number } = { busy: -1 }
    const Form = defineComponent({
      setup() {
        uploads = provideUploads()
        return () => h(FilePicker, { modelValue: '', accept: 'image' })
      },
    })
    const w = mount(Form, { attachTo: body(), global: { plugins: [i18n], provide: { [mediaSourceKey as symbol]: source() } } })
    expect(uploads.busy).toBe(0)
    const input = w.find('input[type=file]').element as HTMLInputElement
    Object.defineProperty(input, 'files', { value: [new File(['png'], 'shelf.png', { type: 'image/png' })] })
    await w.find('input[type=file]').trigger('change')
    await flushPromises()
    expect(uploads.busy).toBe(1) // the form's Save waits
    w.unmount()
  })
})

