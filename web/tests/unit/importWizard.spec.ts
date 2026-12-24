import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import type { Component } from 'vue'
import { i18n } from '@/app/i18n'

/* The import wizard: Upload reads the file on the API and maps its columns as suggested; a required field
   left unmapped stops Next; each unknown value is asked once and its answer goes with the plan; Check shows the dry
   run's counts and wrong rows, and Import starts a run with the user's two choices. The API is a fake that records. */
const calls: [string, unknown][] = []
const READ = {
  token: 'tok-1', file: 'tasks.csv', headers: ['Name', 'State', 'Notes'], rows: 3,
  fields: [{ key: 'name', label: 'Name', required: true, refers: null, choices: false }, { key: 'task_status_id', label: 'Status', required: false, refers: null, choices: true }],
  match: ['name'], mapping: { Name: 'name', State: null, Notes: null },
}
vi.mock('@/app/lib/api', async (orig) => {
  const real = await orig<typeof import('@/app/lib/api')>()
  return {
    ...real,
    api: vi.fn(async (path: string, opts?: { body?: unknown }) => {
      calls.push([path, opts?.body instanceof FormData ? 'file' : JSON.parse(JSON.stringify(opts?.body ?? null))])
      if (path.endsWith('/read')) return { data: READ }
      if (path.endsWith('/values')) return { data: { values: [{ field: 'task_status_id', label: 'Status', refers: null, value: 'Finished', rows: 2, state: 'unknown', candidates: [], options: [{ id: 4, label: 'Done' }, { id: 1, label: 'Open' }] }] } }
      if (path.endsWith('/check')) return { data: { rows: 3, new: 1, existing: 1, wrong: 1, wrong_rows: [{ row: 4, why: 'The name is needed.' }] } }
      if (path.endsWith('/start')) return { data: { uuid: 'run-9', title: 'Import' } }
      throw new Error(path)
    }),
  }
})
const toastSpy = vi.fn()
vi.mock('@/components/app/toast', () => ({ toast: (...a: unknown[]) => toastSpy(...a) }))

const { ImportWizard } = await import('@/components/app/import')
const { FilePicker } = await import('@/components/app/media')
const { Select } = await import('@/components/ui/select')

const button = (id: string) => document.body.querySelector(`[data-testid="${id}"]`) as HTMLButtonElement
const step = () => document.body.querySelector('[data-testid="import-wizard"]')?.getAttribute('data-step')

async function wizard() {
  setActivePinia(createPinia())
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }] })
  const w = mount(ImportWizard, { props: { open: true, module: 'Tasks', noun: 'Tasks' }, attachTo: document.body, global: { plugins: [i18n, router] } })
  await flushPromises()
  w.findComponent(FilePicker as Component).vm.$emit('update:modelValue', new File(['Name,State,Notes\n'], 'tasks.csv'))
  await flushPromises()
  return w
}
const click = async (id: string) => {
  button(id).click()
  await flushPromises()
}
const selectFor = (w: Awaited<ReturnType<typeof wizard>>, label: string) => w.findAllComponents(Select).find((s) => s.find('[aria-label]').attributes('aria-label') === label)!

beforeEach(() => {
  calls.length = 0
  toastSpy.mockReset()
})
afterEach(() => {
  document.body.innerHTML = ''
})

describe('the import wizard', () => {
  it('reads the file and maps it as the API suggests; an unmapped required field stops Next', async () => {
    const w = await wizard()
    expect(calls[0]).toEqual(['/imports/Tasks/read', 'file'])
    expect(document.body.querySelector('[data-testid="import-file"]')?.textContent).toContain('3 rows')
    await click('import-next')
    expect(step()).toBe('map')

    selectFor(w, 'Field for the column Name').vm.$emit('update:modelValue', '-')
    await flushPromises()
    await click('import-next')
    expect(step()).toBe('map')
    expect(document.body.querySelector('[data-testid="import-missing"]')?.textContent).toContain('Choose a column for: Name.')
    expect(calls.some(([p]) => p.endsWith('/values'))).toBe(false)
  })

  it('asks each unknown value once, checks with the answers, and imports with the user\'s choices', async () => {
    const w = await wizard()
    await click('import-next')
    // a field goes into one column: mapping Status to State
    selectFor(w, 'Field for the column State').vm.$emit('update:modelValue', 'task_status_id')
    await flushPromises()
    await click('import-next')
    expect(calls.at(-1)).toEqual(['/imports/Tasks/values', { token: 'tok-1', mapping: { Name: 'name', State: 'task_status_id', Notes: null }, values: {} }])
    expect(step()).toBe('values')
    expect(document.body.querySelector('[data-testid="import-value"]')?.textContent).toContain('"Finished": 2 rows')

    selectFor(w, 'What "Finished" means').vm.$emit('update:modelValue', 4)
    await flushPromises()
    await click('import-next')
    expect((calls.at(-1)![1] as { values: unknown }).values).toEqual({ task_status_id: { Finished: 4 } })
    expect(step()).toBe('check')
    expect(document.body.querySelector('[data-testid="import-counts"]')?.textContent).toContain('1')
    expect(document.body.querySelector('[data-testid="import-wrong"]')?.textContent).toContain('The name is needed.')
    // "Import nothing" with a wrong row writes nothing; "Skip it" imports the new row
    expect(button('import-start').textContent).toContain('Import')
    expect(button('import-start').textContent).not.toContain('row')
    ;(document.body.querySelector('[data-testid="import-wrong-skip"] button, [data-testid="import-wrong-skip"] [role="radio"]') as HTMLElement).click()
    ;(document.body.querySelector('[data-testid="import-exists-update"] button, [data-testid="import-exists-update"] [role="radio"]') as HTMLElement).click()
    await flushPromises()
    expect(button('import-start').textContent).toContain('Import 2 rows')

    await click('import-start')
    expect(calls.at(-1)).toEqual(['/imports/Tasks/start', { token: 'tok-1', mapping: { Name: 'name', State: 'task_status_id', Notes: null }, values: { task_status_id: { Finished: 4 } }, exists: 'update', wrong: 'skip' }])
    expect(toastSpy).toHaveBeenCalledWith('Import started', expect.objectContaining({ description: 'We will let you know when it is done.' }))
    expect(w.emitted('update:open')?.at(-1)).toEqual([false])
  })

  it('shows the API\'s refusal of a file, in its words', async () => {
    const { api, ApiError } = await import('@/app/lib/api')
    vi.mocked(api).mockImplementationOnce(async () => {
      throw new ApiError(422, 'The file has 12,000 rows; an import takes at most 10000. Split it into smaller files.')
    })
    await wizard()
    expect(document.body.querySelector('[data-testid="import-error"]')?.textContent).toContain('12,000 rows')
    await click('import-next')
    expect(step()).toBe('upload')
  })
})
