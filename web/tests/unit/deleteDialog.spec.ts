import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { DeleteDialog, isConfirmed } from '@/components/app/delete-dialog'
import { i18n } from '@/app/i18n'

const deleteButton = () => [...document.body.querySelectorAll('button')].find((b) => b.textContent?.trim() === 'Delete') as HTMLButtonElement | undefined
const typeYes = async (value: string) => {
  const input = document.body.querySelector('#del-yes') as HTMLInputElement
  input.value = value
  input.dispatchEvent(new Event('input'))
  await flushPromises()
}

afterEach(() => {
  document.body.innerHTML = ''
  vi.unstubAllGlobals()
})

describe('DeleteDialog: type YES', () => {
  it('accepts only the exact word', () => {
    expect(isConfirmed('YES')).toBe(true)
    for (const v of ['', 'yes', 'Yes', ' YES', 'YES ', 'YESS']) expect(isConfirmed(v)).toBe(false)
  })

  it('keeps Delete disabled until YES is typed, then emits confirm', async () => {
    const w = mount(DeleteDialog, { props: { open: true, name: 'Kibaha Shop' }, attachTo: document.body, global: { plugins: [i18n] } })
    await flushPromises()
    expect(document.body.textContent).toContain('Delete Kibaha Shop?')
    expect(deleteButton()?.disabled).toBe(true)
    await typeYes('yes')
    expect(deleteButton()?.disabled).toBe(true)
    await typeYes('YES')
    expect(deleteButton()?.disabled).toBe(false)
    deleteButton()!.click()
    expect(w.emitted('confirm')).toHaveLength(1)
    w.unmount()
  })

  it('hides Delete when something blocks it', async () => {
    const w = mount(DeleteDialog, { props: { open: true, name: 'Arusha', blocking: true, deps: [{ label: '2 child locations', icon: 'MapPin' }] }, attachTo: document.body, global: { plugins: [i18n] } })
    await flushPromises()
    expect(document.body.textContent).toContain('Move or remove these first:')
    expect(deleteButton()).toBeUndefined()
    w.unmount()
  })

  it('runs the delete check and then DELETE for module + uuid', async () => {
    const fetch = vi.fn(async (url: string, init?: RequestInit) => {
      if (url.endsWith('/delete/check')) return new Response(JSON.stringify({ status: true, data: { can_delete: true, relationships: [] } }), { status: 200 })
      expect(init?.method).toBe('DELETE')
      return new Response(JSON.stringify({ status: true, data: null }), { status: 200 })
    })
    vi.stubGlobal('fetch', fetch)
    const w = mount(DeleteDialog, { props: { open: true, name: 'Kibaha Shop', module: 'locations', uuid: 'u-1' }, attachTo: document.body, global: { plugins: [i18n] } })
    await flushPromises()
    expect(fetch.mock.calls[0][0]).toContain('/locations/u-1/delete/check')
    await typeYes('YES')
    deleteButton()!.click()
    await flushPromises()
    expect(fetch.mock.calls[1][0]).toContain('/locations/u-1/delete')
    expect(w.emitted('deleted')).toHaveLength(1)
    expect(w.emitted('update:open')?.at(-1)).toEqual([false])
    w.unmount()
  })

  it('asks for approval instead of deleting while the delete waits for one', async () => {
    const calls: string[] = []
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
      calls.push(`${init?.method ?? 'GET'} ${url.replace(/^.*\/api/, '').split('?')[0]}`)
      if (url.endsWith('/delete/check')) return new Response(JSON.stringify({ status: true, data: { can_delete: true, relationships: [], approval: true, module: 'Locations' } }), { status: 200 })
      return new Response(JSON.stringify({ status: true, data: { needed: true, open: null, preview: { typeName: 'Delete a location', steps: [] } } }), { status: 200 })
    }))
    const w = mount(DeleteDialog, { props: { open: true, name: 'Kibaha Shop', module: 'locations', uuid: 'u-3' }, attachTo: document.body, global: { plugins: [i18n] } })
    // a busy machine can take more than one round of promises: wait for what the user would see
    await vi.waitFor(() => expect(document.body.textContent).toContain('Nothing changes until it is approved.'))
    expect(document.querySelector('#del-yes')).toBeNull()
    ;[...document.querySelectorAll('button')].find((b) => b.textContent?.trim() === 'Request to delete')!.click()
    await vi.waitFor(() => expect(calls).toEqual(['GET /locations/u-3/delete/check', 'GET /approvals/gate']))
    expect(w.emitted('deleted')).toBeUndefined()
    w.unmount()
  })

  it('shows an inline error when the check cannot reach the API', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => Promise.reject(new TypeError('Failed to fetch'))))
    const w = mount(DeleteDialog, { props: { open: true, name: 'X', module: 'locations', uuid: 'u-2' }, attachTo: document.body, global: { plugins: [i18n] } })
    await flushPromises()
    expect(document.body.textContent).toContain("Couldn't check what depends on it.")
    await typeYes('YES')
    expect(deleteButton()?.disabled).toBe(true)
    w.unmount()
  })
})
