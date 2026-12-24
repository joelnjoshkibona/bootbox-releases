import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'
import { createPinia, setActivePinia } from 'pinia'
import { i18n } from '@/app/i18n'
import { mediaSourceKey, type MediaItem, type MediaSource } from '@/components/app/media'
import FilePicker from '@/components/app/media/FilePicker.vue'
import { Field } from '@/components/ui/field'
import { Input } from '@/components/ui/input'

const global = { plugins: [i18n] }

describe('Field', () => {
  it('labels its control, and with an error marks it aria-invalid and describes it; both go with the error', async () => {
    const w = mount(Field, { props: { label: 'Name', required: true, help: 'As on documents.', error: 'Give it a name.' }, slots: { default: () => h(Input, { modelValue: '' }) }, global })
    const input = w.find('input')
    const id = input.attributes('id')!
    expect(w.find('label').attributes('for')).toBe(id)
    expect(input.attributes('aria-invalid')).toBe('true')
    expect(input.attributes('aria-describedby')).toBe(`${id}-help ${id}-err`)
    expect(w.find(`#${id}-err`).text()).toBe('Give it a name.')
    expect(w.find(`#${id}-err`).attributes('role')).toBeUndefined() // no alert: the focused field reads its own error
    await w.setProps({ error: '' })
    expect(input.attributes('aria-invalid')).toBeUndefined()
    expect(input.attributes('aria-describedby')).toBe(`${id}-help`)
    expect(w.find(`#${id}-err`).exists()).toBe(false)
  })
})

const source = (): MediaSource => ({
  info: async (id) => ({ id, name: id, type: 'image', size: 1 }) as MediaItem,
  list: async () => [],
  upload: vi.fn(() => new Promise<MediaItem>(() => undefined)),
  download: vi.fn(async () => new Blob(['x'])),
})

describe('FilePicker local mode and endings', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: vi.fn(() => 'blob:test'), revokeObjectURL: vi.fn() }))
  })
  afterEach(() => {
    document.body.innerHTML = ''
  })

  async function choose(w: { find: (s: string) => ReturnType<ReturnType<typeof mount>['find']> }, file: File) {
    const input = w.find('input[type=file]')
    Object.defineProperty(input.element, 'files', { value: [file], configurable: true })
    await input.trigger('change')
    await flushPromises()
  }

  it('local: the File is the value, nothing is uploaded, no Media library; Remove clears it', async () => {
    const src = source()
    const value = { current: null as File | null }
    const w = mount(FilePicker, {
      props: { local: true, extensions: ['csv'], library: true, modelValue: null, 'onUpdate:modelValue': (v: unknown) => ((value.current = v as File | null), w.setProps({ modelValue: v as File | null })) },
      global: { plugins: [i18n], provide: { [mediaSourceKey as symbol]: src } },
    })
    expect(w.text()).not.toContain('Media library')
    expect(w.find('input[type=file]').attributes('accept')).toBe('.csv')
    expect(w.text()).toContain('.csv') // the limits line names the ending
    const file = new File(['phone\n255700000001'], 'recipients.csv', { type: 'text/csv' })
    await choose(w, file)
    expect(value.current).toBe(file)
    expect(src.upload).not.toHaveBeenCalled()
    expect(w.find('[data-testid=media-local-file]').text()).toContain('recipients.csv')
    await w.find('[data-testid=media-local-file] button[aria-label="Remove recipients.csv"]').trigger('click')
    expect(value.current).toBeNull()
  })

  it('extensions: another ending is refused with the allowed list, and there is no camera', async () => {
    const value = { current: null as File | null }
    const w = mount(FilePicker, {
      props: { local: true, extensions: ['.CSV'], modelValue: null, 'onUpdate:modelValue': (v: unknown) => (value.current = v as File | null) },
      global: { plugins: [i18n], provide: { [mediaSourceKey as symbol]: source() } },
    })
    expect(w.find('input[capture]').exists()).toBe(true) // the hidden camera input stays, its button does not
    expect(w.findAll('button').some((b) => b.text() === 'Camera')).toBe(false)
    await choose(w, new File(['x'], 'photo.png', { type: 'image/png' }))
    expect(value.current).toBeNull()
    expect(w.text()).toContain('Not an allowed file. Allowed: .csv.')
  })
})
