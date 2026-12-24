import { expect, test, type Page } from '@playwright/test'
import { OWNER, OWNER_STATE } from './env'
import { one } from './db'
import { curtainOpen } from './curtain'

/*
 * the report viewer on the real app and API. The owner uploads three files on Media, then opens the Files
 * report the Media module declares: its quick tabs are the report's own kinds with counts, the aggregate strip totals
 * every matching row, Columns pins and hides, and a quick tab filters the rows. Light at 1280px and dark at 390px are
 * kept as screenshots.
 */
const ORG = OWNER.org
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

test.use({ storageState: OWNER_STATE })

test('the Files report: quick tabs, totals and columns from its definition', async ({ page }) => {
  const problems = watch(page)

  await page.goto(`/${ORG}/media`)
  await page.getByRole('button', { name: 'Upload', exact: true }).click()
  await page.getByRole('dialog').locator('input[type=file]').first().setInputFiles([
    { name: 'site photo.png', mimeType: 'image/png', buffer: PNG },
    { name: 'report.pdf', mimeType: 'application/pdf', buffer: PDF },
    { name: 'tasks.csv', mimeType: 'text/csv', buffer: CSV },
  ])
  await expect(page.getByText('tasks.csv').first()).toBeVisible({ timeout: 20_000 })
  await page.waitForResponse((r) => r.url().includes('/api/media') && r.request().method() === 'POST').catch(() => null)
  await page.getByRole('button', { name: 'Done' }).click()

  await page.goto(`/${ORG}/reports`)
  await expect(page.getByTestId('reports-page').getByText('Files', { exact: true })).toBeVisible({ timeout: 20_000 })
  await curtainOpen(page)
  await page.screenshot({ path: '../test-results/e2e/reports__desktop-light.png' })
  await page.getByText('Files', { exact: true }).first().click()
  const report = page.getByTestId('report-page')
  await expect(report.getByRole('heading', { name: 'Files' })).toBeVisible({ timeout: 20_000 })

  const tabs = report.getByRole('tablist').first()
  await expect(tabs.getByRole('tab', { name: /Image/ })).toContainText('1')
  await expect(tabs.getByRole('tab', { name: /Video/ })).toContainText('0')

  await page.getByRole('switch', { name: 'Totals of every row the filters match' }).click()
  await expect(page.getByTestId('agg-strip')).toContainText('Rows matching')

  await page.getByRole('button', { name: /Choose columns/ }).click()
  await page.getByRole('checkbox', { name: 'Show Extension' }).click()
  await page.getByRole('button', { name: 'Pin Kind' }).click()
  await page.getByTestId('columns-dialog').locator('xpath=ancestor::*[@role="dialog"]').getByRole('button', { name: 'Done' }).click()
  await expect(page.getByTestId('columns-dialog')).toHaveCount(0)
  await expect(page.locator('thead th')).not.toContainText(['Extension'])

  await page.screenshot({ path: '../test-results/e2e/report__desktop-light.png', fullPage: true })

  await tabs.getByRole('tab', { name: /PDF/ }).click()
  await expect(page.locator('tbody tr')).toHaveCount(1)
  await expect(page.locator('tbody')).toContainText(/report\.pdf/)
  await expect(page).toHaveURL(/f%5Bkind%5D|f\[kind\]/)

  await page.setViewportSize({ width: 390, height: 844 })
  await page.emulateMedia({ colorScheme: 'dark' })
  await tabs.getByRole('tab', { name: /All/ }).click()
  await expect(page.locator('tbody tr')).toHaveCount(3)
  const scrollsInside = await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1)
  expect(scrollsInside).toBe(true)
  await page.screenshot({ path: '../test-results/e2e/report__phone-dark.png', fullPage: true })

  expect(problems).toEqual([])
})

test('the Files report: group, chart, a saved view and an export made in the background', async ({ page }) => {
  const problems = watch(page)
  await page.goto(`/${ORG}/reports/files`)
  const report = page.getByTestId('report-page')
  await expect(report.getByRole('heading', { name: 'Files' })).toBeVisible({ timeout: 20_000 })

  // The chart builder draws with Highcharts over every matching row; a bar chart of the kinds.
  const builder = page.getByTestId('chart-builder')
  await expect(builder.locator('[data-testid=chart] .highcharts-series')).toHaveCount(1, { timeout: 20_000 })
  await builder.getByTestId('chart-type-bar').click()
  await expect(builder.locator('[data-testid=chart] .highcharts-root')).toBeVisible()
  await expect(builder.locator('[data-testid=chart] .highcharts-xaxis-labels')).toContainText('Image')
  await builder.getByTestId('chart-type-kpi').click()
  await expect(page.getByTestId('chart-kpi')).toContainText(/\d/)
  await builder.getByTestId('chart-type-column').click()

  // Group by kind: one row per kind with its count and the server's subtotal; a group folds.
  await page.getByTestId('open-group').click()
  await expect(page.getByTestId('group-by-kind')).toContainText(/\d+ groups?/)
  await page.getByTestId('group-by-kind').click()
  await page.getByTestId('group-apply').click()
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
  await page.getByTestId('open-save-view').click()
  await page.getByLabel('Name').fill('By kind')
  await page.getByRole('switch', { name: 'Make this my default view' }).click()
  await page.getByTestId('save-view').click()
  await expect(page.getByTestId('save-view-dialog')).toHaveCount(0)
  await page.screenshot({ path: '../test-results/e2e/report-builder__desktop-light.png', fullPage: true })
  await page.goto(`/${ORG}/reports/files`)
  await expect(page.getByTestId('report-group').first()).toBeVisible({ timeout: 20_000 })
  await expect(page.getByTestId('open-group')).toContainText('Kind')

  // Export the view as CSV: a background run; its page shows the file when it is ready and downloads it.
  await page.getByTestId('export-menu').click()
  await page.getByRole('menuitem', { name: 'CSV' }).click()
  await page.getByRole('button', { name: 'Open', exact: true }).click()
  await expect(page.getByTestId('report-run-page')).toBeVisible({ timeout: 20_000 })
  await expect(page.getByTestId('run-status')).toContainText('Ready', { timeout: 30_000 })
  await expect(page.getByTestId('run-file')).toContainText('Files - By kind')
  const download = page.waitForEvent('download')
  await page.getByTestId('run-download').click()
  expect((await download).suggestedFilename()).toMatch(/^Files - By kind - .*\.csv$/)

  await page.setViewportSize({ width: 390, height: 844 })
  await page.emulateMedia({ colorScheme: 'dark' })
  await page.goto(`/${ORG}/reports/files`)
  await expect(page.locator('[data-testid=chart] .highcharts-series').first()).toBeVisible({ timeout: 20_000 })
  const fits = await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1)
  expect(fits).toBe(true)
  await page.screenshot({ path: '../test-results/e2e/report-builder__phone-dark.png', fullPage: true })

  expect(problems).toEqual([])
})

test("a list's export: its run page says what was asked in words", async ({ page }) => {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(e.message))
  // the Editor role the organization sees: its own copy once one is made (record-dialog.spec edits it), else the shared one
  const role = one<{ uuid: string }>("select uuid from roles where name = 'Editor' and deleted_at is null order by organization_id is null limit 1")!
  await page.goto(`/${ORG}/roles/${role.uuid}`)
  await page.getByRole('tab', { name: 'Users' }).click()
  await page.getByRole('button', { name: 'Export CSV' }).click()
  await page.getByRole('button', { name: 'Open', exact: true }).click()
  await expect(page.getByTestId('report-run-page')).toBeVisible({ timeout: 20_000 })
  const asked = page.getByTestId('run-asked')
  await expect(asked).toContainText('List')
  await expect(asked).toContainText('Sorted by')
  await expect(asked).not.toContainText('[object Object]')
  expect(problems).toEqual([])
})
