import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { i18n } from '@/app/i18n'
import ReportRunPage from '@/modules/reports/pages/ReportRunPage.vue'
import type { ReportRun } from '@/modules/reports/pages/report'
import type { RunPageClient } from '@/modules/reports/pages/runs'

/* A run's page shows its number (JOB-0041). Someone else's run, opened from Queue, is read only: no Cancel, no Run again.
   An import's page reads as a batch, in an import's words. */
const RUN: ReportRun = {
  uuid: 'r-1', number: 'JOB-0041', mine: true, type: 'view', status: 'pending', title: 'Files: Images', report: 'files', format: 'csv', params: {},
  progress: null, result: null, error_message: null, created_at: '2026-12-10T09:00:00Z', finished_at: null, expires_at: null, keep_days: 7,
} as ReportRun

async function page(run: ReportRun) {
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:org/reports/runs/:uuid', component: { template: '<div />' } }] })
  await router.push('/kilima-retail/reports/runs/r-1')
  const client = { showRun: async () => run, rerun: async () => run, cancelRun: async () => run, download: async () => {} } as unknown as RunPageClient
  const w = mount(ReportRunPage, { props: { client }, global: { plugins: [i18n, router] } })
  await flushPromises()
  return w
}

describe('a run page', () => {
  it('shows the run number, and Cancel on the requester\'s own waiting run', async () => {
    const w = await page(RUN)
    expect(w.find('[data-testid="run-number"]').text()).toBe('JOB-0041')
    expect(w.find('[data-testid="run-cancel"]').exists()).toBe(true)
  })

  it('someone else\'s run, opened from Queue, can\'t be canceled or run again', async () => {
    const waiting = await page({ ...RUN, mine: false })
    expect(waiting.find('[data-testid="run-cancel"]').exists()).toBe(false)
    const done = await page({ ...RUN, mine: false, status: 'failed', finished_at: '2026-12-10T09:01:00Z' })
    expect(done.find('[data-testid="run-again"]').exists()).toBe(false)
    const own = await page({ ...RUN, status: 'failed', finished_at: '2026-12-10T09:01:00Z' })
    expect(own.find('[data-testid="run-again"]').exists()).toBe(true)
  })
  it('a list exported as it stands opens: the server sends its empty filters and sort as lists', async () => {
    const w = await page({
      ...RUN, type: 'list', status: 'completed', title: 'Arusha Branch - users', finished_at: '2026-12-10T09:01:00Z',
      params: { file: 'Arusha Branch - users.csv', format: 'csv', view: { filters: [], params: [], scope: [] } },
    } as unknown as ReportRun)
    expect(w.find('[data-testid="run-number"]').text()).toBe('JOB-0041')
    expect(w.text()).toContain('Arusha Branch - users.csv')
  })

  it('an import shows the rows imported and the rows that were not, each with why, and can\'t be run again', async () => {
    const w = await page({
      ...RUN, type: 'import', kind: 'import', status: 'completed', title: 'new users.csv', params: { file: 'new users.csv' }, finished_at: '2026-12-10T09:01:00Z',
      result: { file: 'new users.csv', rows: 4, done: 3, skipped: [{ uuid: 'row-4', label: 'Row 4', reason: 'The name is needed.' }], skipped_count: 1 },
    } as unknown as ReportRun)
    expect(w.find('[data-testid="run-bulk"]').text()).toContain('3 imported')
    expect(w.find('[data-testid="run-bulk"]').text()).toContain('1 not imported')
    expect(w.find('[data-testid="batch-skipped"]').text()).toContain('Row 4')
    expect(w.find('[data-testid="batch-skipped"]').text()).toContain('The name is needed.')
    expect(w.text()).toContain('These rows were not imported:')
    expect(w.find('[data-testid="run-again"]').exists()).toBe(false)
  })

  it('an import counts the new, updated and wrong rows, and gives back the rows that did not go in', async () => {
    const result = { file: 'tasks.csv', rows: 5, done: 2, updated: 1, skipped_existing: 0, wrong: 2, skipped: [{ uuid: 'row-3', label: 'Row 3', reason: 'The status "huge" does not exist.' }], skipped_count: 2, rows_file: { name: 'tasks - not imported.csv', size: 120 } }
    const done = await page({ ...RUN, type: 'import', status: 'completed', params: { exists: 'update', wrong: 'skip' }, finished_at: '2026-12-10T09:01:00Z', result } as unknown as ReportRun)
    const counts = done.find('[data-testid="run-bulk"]').text()
    expect(counts).toContain('2 imported')
    expect(counts).toContain('1 updated')
    expect(counts).toContain('2 wrong')
    expect(done.find('[data-testid="run-import-rows"]').text()).toContain('tasks - not imported.csv')
    expect(done.find('[data-testid="run-download-rows"]').text()).toBe('Download these rows')
    expect(done.text()).toContain('Update it')

    // "Import nothing" met a wrong row: the run failed, and still lists its rows and gives them back
    const none = await page({ ...RUN, type: 'import', status: 'failed', params: { wrong: 'nothing' }, error_message: 'Nothing was imported: 2 rows are wrong.', finished_at: '2026-12-10T09:01:00Z', result: { ...result, done: 0, updated: 0, nothing: true } } as unknown as ReportRun)
    expect(none.find('[data-testid="batch-skipped"]').text()).toContain('Row 3')
    expect(none.find('[data-testid="run-download-rows"]').exists()).toBe(true)
    expect(none.text()).toContain('Import nothing')
  })
})
