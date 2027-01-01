import { expect, test, type Page } from '@playwright/test'
import { moduleOn, OWNER, OWNER_STATE } from './env'
import { one } from './db'

/*
 * The report viewer on the real app and API. The owner uploads three files on Media, then opens the Files report the Media
 * module declares: it lists them, narrowing it to PDFs leaves the PDF, and the totals are those of the rows it lists. Then
 * the same report grouped, charted, saved as a view and exported. Other tests, and a product's own, upload files too: the
 * report is searched for the word only these files' names hold.
 */
const ORG = OWNER.org
const OURS = 'stocktake'
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64')
const PDF = Buffer.from('%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n')
const CSV = Buffer.from('item,qty\nWater,2\n')

function watch(page: Page): string[] {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(`pageerror: ${e.message}`))
  page.on('console', (m) => {
    if (m.type() === 'error' || m.type() === 'warning') problems.push(`${m.type()}: ${m.text()}`)
  })
  page.on('response', (r) => {
    if (r.url().includes('/api/') && r.status() >= 500) problems.push(`${r.status()} ${r.url()}`)
  })
  return problems
}

test.skip(!moduleOn('reports'), 'Reports is switched off (MODULE_REPORTS)')
test.use({ storageState: OWNER_STATE })

test('files uploaded on Media are in the Files report: narrowed to PDFs it lists the PDF, with the right totals', async ({ page }) => {
  const problems = watch(page)

  await page.goto(`/${ORG}/media`)
  await page.getByRole('button', { name: 'Upload', exact: true }).click()
  await page.getByRole('dialog').locator('input[type=file]').first().setInputFiles([
    { name: `${OURS} photo.png`, mimeType: 'image/png', buffer: PNG },
    { name: `${OURS} report.pdf`, mimeType: 'application/pdf', buffer: PDF },
    { name: `${OURS} items.csv`, mimeType: 'text/csv', buffer: CSV },
  ])
  await expect(page.getByText(`${OURS} items.csv`).first()).toBeVisible({ timeout: 20_000 })
  await page.waitForResponse((r) => r.url().includes('/api/media') && r.request().method() === 'POST').catch(() => null)
  await page.getByRole('button', { name: 'Done' }).click()

  await page.goto(`/${ORG}/reports`)
  await expect(page.getByTestId('reports-page').getByText('Files', { exact: true })).toBeVisible({ timeout: 20_000 })
  await page.getByText('Files', { exact: true }).first().click()
  const report = page.getByTestId('report-page')
  await expect(report.getByRole('heading', { name: 'Files' })).toBeVisible({ timeout: 20_000 })

  // the files uploaded here, and what they add up to
  await page.goto(`/${ORG}/reports/files?q=${OURS}`)
  await expect(page.locator('tbody tr')).toHaveCount(3)
  // the report opens on its chart and rows; its settings are behind one button
  await expect(page.getByTestId('chart-builder')).toHaveCount(0)
  await page.getByTestId('report-panel-open').click()
  await page.getByTestId('panel-table').click()
  await page.getByRole('switch', { name: 'Totals of every matching row, above it' }).click()
  const totals = page.getByTestId('agg-strip')
  await expect(totals).toContainText('Rows matching3')
  await expect(totals).toContainText(`size (bytes)${PNG.length + PDF.length + CSV.length}`)

  // narrowed to PDFs: that file, and its totals alone
  await report.getByRole('tab', { name: /PDF/ }).click()
  await expect(page.locator('tbody tr')).toHaveCount(1)
  await expect(page.locator('tbody')).toContainText(/stocktake.report\.pdf/)
  await expect(totals).toContainText('Rows matching1')
  await expect(totals).toContainText(`size (bytes)${PDF.length}`)

  expect(problems).toEqual([])
})

test('the Files report: group, chart, a saved view and an export made in the background', async ({ page }) => {
  const problems = watch(page)
  await page.goto(`/${ORG}/reports/files?q=${OURS}`)
  const report = page.getByTestId('report-page')
  await expect(report.getByRole('heading', { name: 'Files' })).toBeVisible({ timeout: 20_000 })

  // The chart builder draws with Highcharts over every matching row; a bar chart of the kinds.
  const chart = page.getByTestId('chart')
  await expect(chart.locator('.highcharts-series')).toHaveCount(1, { timeout: 20_000 })
  await page.getByTestId('chart-says').click()
  const builder = page.getByTestId('chart-builder')
  // the panel opens beside the chart, which gives it the room
  await expect.poll(async () => {
    const drawing = await chart.locator('.highcharts-root').boundingBox()
    const panel = await page.getByTestId('report-panel').boundingBox()
    return !!drawing && !!panel && drawing.width > 300 && drawing.x + drawing.width <= panel.x
  }).toBe(true)
  await builder.getByTestId('chart-type-bar').click()
  await expect(chart.locator('.highcharts-root')).toBeVisible()
  await expect(chart.locator('.highcharts-xaxis-labels')).toContainText('Image')
  await builder.getByTestId('chart-type-kpi').click()
  await expect(page.getByTestId('chart-kpi')).toContainText(/\d/)
  await builder.getByTestId('chart-type-column').click()

  // Group by kind: one row per kind with its count and the server's subtotal; a group folds.
  await page.getByTestId('panel-table').click()
  await page.getByTestId('table-settings').getByRole('combobox', { name: 'Group by' }).click()
  await page.getByRole('option', { name: /^Kind · \d+ groups?$/ }).click()
  const groups = page.getByTestId('report-group')
  await expect(groups.first()).toBeVisible({ timeout: 20_000 })
  await expect(groups.filter({ hasText: 'PDF' })).toContainText('· 1')
  // the table may still be switching from the plain list: count once it shows a row per group and per record
  const count = page.getByTestId('report-count')
  await expect(count).toContainText(/\d+ groups? · \d+ rows?/)
  const [, nGroups, nRows] = (await count.textContent())!.match(/(\d+) groups? · (\d+) rows?/)!.map(Number)
  await expect(page.locator('tbody tr')).toHaveCount(nGroups + nRows)
  await groups.filter({ hasText: 'PDF' }).click()
  await expect(page.locator('tbody tr')).toHaveCount(nGroups + nRows - 1)

  // Save the view as my default: it opens again on the next visit with its grouping.
  await page.getByTestId('view-changed').click()
  await page.getByLabel('Name of the view').fill('By kind')
  await page.getByRole('switch', { name: 'Open the report with it' }).click()
  await page.getByTestId('save-view').click()
  await expect(page.getByTestId('view-changed')).toHaveCount(0)
  // a filter is a change to the view too, and Undo takes it back
  await report.getByRole('tab', { name: /PDF/ }).click()
  await page.getByTestId('view-changed').click()
  await page.getByTestId('view-undo').click()
  await expect(report.getByRole('tab', { name: /^All/ })).toHaveAttribute('aria-selected', 'true')
  await expect(page.getByTestId('view-changed')).toHaveCount(0)
  await page.goto(`/${ORG}/reports/files`)
  await expect(page.getByTestId('report-group').first()).toBeVisible({ timeout: 20_000 })
  await expect(page.getByTestId('group-chip')).toContainText('Grouped by kind')
  await expect(page.getByTestId('view-changed')).toHaveCount(0)

  // Export the view as CSV: a background run; its page shows the file when it is ready and downloads it.
  await page.getByTestId('export-menu').click()
  await page.getByRole('menuitem', { name: 'CSV', exact: true }).click()
  await page.getByRole('button', { name: 'Open', exact: true }).click()
  await expect(page.getByTestId('report-run-page')).toBeVisible({ timeout: 20_000 })
  await expect(page.getByTestId('run-status')).toContainText('Ready', { timeout: 30_000 })
  await expect(page.getByTestId('run-file')).toContainText('Files - By kind')
  const download = page.waitForEvent('download')
  await page.getByTestId('run-download').click()
  expect((await download).suggestedFilename()).toMatch(/^Files - By kind - .*\.csv$/)

  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto(`/${ORG}/reports/files`)
  await expect(page.locator('[data-testid=chart] .highcharts-series').first()).toBeVisible({ timeout: 20_000 })
  const fits = await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1)
  expect(fits).toBe(true)

  // On a phone the settings come from the bottom, and the table they change is above them, still in use.
  await page.getByTestId('report-panel-open').click()
  await page.getByTestId('panel-table').click()
  await expect.poll(async () => {
    const panel = await page.getByTestId('report-panel').boundingBox()
    const table = await page.getByTestId('report-scroll').boundingBox()
    return !!panel && !!table && Math.round(panel.y + panel.height) === 844 && table.y >= 0 && table.y < panel.y - 100
  }).toBe(true)
  await page.getByTestId('report-group').first().click()
  await page.keyboard.press('Escape')
  await expect(page.getByTestId('report-panel')).toHaveCount(0)

  expect(problems).toEqual([])
})

test("a list's export: its run page says what was asked in words", async ({ page }) => {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(e.message))
  // the Editor role the organization sees: its own copy once one is made (record-dialog.spec edits it), else the shared one
  const role = one<{ uuid: string }>("select uuid from roles where name = 'Editor' and deleted_at is null order by organization_id is null limit 1")!
  await page.goto(`/${ORG}/roles/${role.uuid}`)
  await page.getByRole('tab', { name: 'Users' }).click()
  await page.getByTestId('list-more').click()
  await page.getByRole('menuitem', { name: /^Export/ }).click()
  await page.getByRole('button', { name: 'Open', exact: true }).click()
  await expect(page.getByTestId('report-run-page')).toBeVisible({ timeout: 20_000 })
  const asked = page.getByTestId('run-asked')
  await expect(asked).toContainText('List')
  await expect(asked).toContainText('Sorted by')
  await expect(asked).not.toContainText('[object Object]')
  expect(problems).toEqual([])
})
