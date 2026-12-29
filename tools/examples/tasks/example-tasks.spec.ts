import { existsSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { expect, test, type Page } from '@playwright/test'
import { OWNER, OWNER_STATE } from './env'
import { signInToOrganization } from './signIn'

/*
 * The example Tasks module, in the browser: a workflow status with its quick tabs and counts, an assignee and a
 * location as related links, the details page with its status pill and History. Skipped unless
 * tools/examples/check.sh installed the example module.
 */
const HERE = path.dirname(fileURLToPath(import.meta.url))
const installed = existsSync(path.join(HERE, '../../src/modules/tasks/pages/TasksDetailPage.vue')) && existsSync(path.join(HERE, '../../src/modules/task-notes/module.ts')) && existsSync(path.join(HERE, '../../../api/app/Modules/Custom/Work/Tasks/Tests/TasksWorkflowTest.php'))
const pick = async (page: Page, combobox: string, option: string | RegExp) => {
  await page.getByRole('dialog').getByRole('combobox', { name: combobox }).click()
  await page.getByRole('option', { name: option }).first().click()
}

test.describe('the example Tasks module', () => {
  test.skip(!installed, 'the example Tasks module is not installed (tools/examples/check.sh installs it)')
  test.use({ storageState: OWNER_STATE })

  test('a status, its quick tabs, related links, the details page and History', async ({ page }) => {
    const problems: string[] = []
    page.on('pageerror', (e) => problems.push(e.message))
    page.on('console', (m) => m.type() === 'error' && !m.text().startsWith('Failed to load resource') && problems.push(m.text()))
    page.on('response', (r) => r.status() >= 400 && problems.push(`${r.status()} ${r.request().method()} ${new URL(r.url()).pathname}`))
    await page.goto(`/${OWNER.org}/tasks`)
    await expect(page.getByRole('heading', { name: 'Tasks' }).first()).toBeVisible({ timeout: 20_000 })

    await page.getByRole('button', { name: 'New task' }).first().click()
    await page.getByRole('dialog').getByLabel('Name', { exact: true }).fill('Inspect the roof')
    // a new task starts in the first status: the create form has no status
    await expect(page.getByRole('dialog').getByRole('combobox', { name: 'Status' })).toHaveCount(0)
    await pick(page, 'Assignee', /Amina/)
    await pick(page, 'Location', 'Kilima Retail')
    await page.getByRole('dialog').getByRole('button', { name: 'Save', exact: true }).click()
    await expect(page.getByRole('dialog')).toHaveCount(0)

    // The row: its status pill from the lookup, its assignee as a related link; the tabs count by status
    const row = page.locator('[data-row]').filter({ hasText: 'Inspect the roof' }).first()
    await expect(page.getByRole('main').getByText('Inspect the roof')).toBeVisible()
    await expect(page.getByText('Open').first()).toBeVisible()
    await expect(page.getByRole('tab', { name: /Open\s*1/ })).toBeVisible()
    await page.getByRole('tab', { name: /^Done/ }).click()
    await expect(page).toHaveURL(/task_status_id/)
    await expect(page.getByRole('main').getByText('Inspect the roof')).toHaveCount(0)
    await page.getByRole('tab', { name: /^All/ }).click()
    void row

    // The details page: status in the header, related links, History
    await page.getByRole('main').getByText('Inspect the roof').click()
    await expect(page).toHaveURL(/\/tasks\/[0-9a-f-]{36}/)
    await expect(page.getByText('Open').first()).toBeVisible()
    await expect(page.getByText('Kilima Retail').first()).toBeVisible()
    // on edit: the statuses no action leads to (Done is the Close action's)
    await page.getByRole('button', { name: 'Edit' }).click()
    await page.getByRole('dialog').getByRole('combobox', { name: 'Status' }).click()
    await expect(page.getByRole('option', { name: 'Done' })).toHaveCount(0)
    await page.getByRole('option', { name: 'In progress' }).click()
    await page.getByRole('dialog').getByRole('button', { name: 'Save', exact: true }).click()
    await expect(page.getByRole('dialog')).toHaveCount(0)
    await expect(page.getByText('In progress').first()).toBeVisible()
    await page.getByRole('tab', { name: 'History' }).click()
    await expect(page.getByText(/changed Status$/).first()).toBeVisible()

    // the Notes tab is the notes module's own list, this task's notes only; a note made there has the task locked
    await page.getByRole('tab', { name: 'Notes' }).click()
    await expect(page).toHaveURL(/tab=notes/)
    await expect(page.getByText('No task notes yet')).toBeVisible()
    await page.getByRole('button', { name: 'New task note' }).first().click()
    const note = page.getByRole('dialog')
    await expect(note.getByText('Inspect the roof')).toBeVisible() // the task, locked
    await expect(note.getByRole('combobox', { name: /^Task/ })).toHaveCount(0)
    await note.getByLabel('Title', { exact: true }).fill('Shelf 3 is short')
    await note.getByRole('button', { name: 'Save', exact: true }).click()
    await expect(page.getByRole('dialog')).toHaveCount(0)
    await expect(page.getByRole('main').getByText('Shelf 3 is short')).toBeVisible()
    await page.getByRole('button', { name: 'Delete' }).first().click()
    await page.getByRole('dialog').locator('#del-yes').fill('YES')
    await page.getByRole('dialog').getByRole('button', { name: 'Delete' }).click()
    await expect(page.getByText('No task notes yet')).toBeVisible()

    // the Timeline says it was changed after it was made, and by whom
    await page.getByRole('tab', { name: 'Overview' }).click()
    await expect(page.getByTestId('overview-timeline')).toContainText('Updated by')

    // Done is the Close action's, never a choice in the form
    await page.getByRole('button', { name: 'Close', exact: true }).click()
    await page.getByTestId('action-confirm').click()
    await expect(page.getByText('Done').first()).toBeVisible()
    // the toast says what happened (the action's done text), not the button's word
    await expect(page.locator('[data-sonner-toast]').filter({ hasText: 'Done' }).first()).toBeVisible()
    // Done is locked: no Edit, and the page says why
    await expect(page.getByRole('button', { name: 'Edit' })).toHaveCount(0)
    await expect(page.getByTestId('locked-note')).toHaveText('This task is Done: it can no longer be edited or deleted.')
    // Copy link, in More
    await page.getByRole('button', { name: 'More' }).click()
    await expect(page.getByRole('menuitem', { name: 'Copy link' })).toBeVisible()
    await page.keyboard.press('Escape')

    await page.goto(`/${OWNER.org}/tasks`)
    await expect(page.getByRole('tab', { name: /^Done\s*1/ })).toBeVisible()
    // a Done task is locked: its row has neither Edit nor Delete (and the server refuses both)
    // (it is the list's only task now)
    await expect(page.getByRole('main').getByRole('link', { name: /Inspect the roof/ })).toBeVisible()
    await expect(page.getByRole('main').getByRole('button', { name: 'Edit' })).toHaveCount(0)
    await expect(page.getByRole('main').getByRole('button', { name: 'Delete' })).toHaveCount(0)
    expect(problems).toEqual([])
  })

  test('declared actions: Close from the header, Reassign from More, Close in bulk', async ({ page }) => {
    const problems: string[] = []
    page.on('pageerror', (e) => problems.push(e.message))
    page.on('response', (r) => r.status() >= 500 && problems.push(`${r.status()} ${r.request().method()} ${new URL(r.url()).pathname}`))
    await page.goto(`/${OWNER.org}/tasks`)
    for (const name of ['Plan the week', 'Fix the gate', 'Paint the door']) {
      await page.getByRole('button', { name: 'New task' }).first().click()
      await page.getByRole('dialog').getByLabel('Name', { exact: true }).fill(name)
      await pick(page, 'Location', 'Kilima Retail')
      await page.getByRole('dialog').getByRole('button', { name: 'Save', exact: true }).click()
      await expect(page.getByRole('dialog')).toHaveCount(0)
    }

    // Close: a header button, asked first; the owner never needs approval
    await page.getByRole('main').getByText('Plan the week').click()
    await page.getByRole('button', { name: 'Close', exact: true }).click()
    await page.getByTestId('action-confirm').click()
    await expect(page.getByRole('dialog')).toHaveCount(0)
    await expect(page.getByText('Done').first()).toBeVisible()

    // Reassign: in More, its own dialog with its field
    await page.getByRole('button', { name: 'More' }).click()
    await page.getByRole('menuitem', { name: 'Reassign' }).click()
    await pick(page, 'Assignee', /Amina/)
    await page.getByRole('dialog').getByRole('button', { name: 'Reassign' }).click()
    await expect(page.getByRole('dialog')).toHaveCount(0)
    await expect(page.getByText(/Amina/).first()).toBeVisible()

    // Close in bulk: the two still open are done; the closed one is skipped with the reason
    await page.goto(`/${OWNER.org}/tasks`)
    await page.getByTestId('list-more').click()
    await page.getByRole('menuitem', { name: 'Select many rows' }).click()
    await page.getByTestId('batch-page').click()
    await page.getByTestId('batch-action-close').click()
    const confirm = page.getByTestId('batch-confirm')
    if (await confirm.isVisible().catch(() => false)) await confirm.click()
    await expect(page.getByTestId('batch-skipped')).toContainText('this one is Done')
    await page.keyboard.press('Escape')
    // every task is Done now (Done tasks stay: a locked record is not deleted): Done counts them all, three at least
    const count = async (tab: RegExp) => Number((await page.getByRole('tab', { name: tab }).textContent())?.match(/\d+/)?.[0] ?? -1)
    await expect(async () => {
      const [done, all] = [await count(/^Done/), await count(/^All/)]
      expect(done).toBeGreaterThanOrEqual(3)
      expect(done).toBe(all)
    }).toPass({ timeout: 10_000 })
    expect(problems).toEqual([])
  })

  test('Reopen undoes the last Close: its status back, said in the confirm and the toast', async ({ page }) => {
    const problems: string[] = []
    page.on('pageerror', (e) => problems.push(e.message))
    page.on('response', (r) => r.status() >= 500 && problems.push(`${r.status()} ${r.request().method()} ${new URL(r.url()).pathname}`))
    await page.goto(`/${OWNER.org}/tasks`)
    await page.getByRole('button', { name: 'New task' }).first().click()
    await page.getByRole('dialog').getByLabel('Name', { exact: true }).fill('Count the cash box')
    await pick(page, 'Location', 'Kilima Retail')
    await page.getByRole('dialog').getByRole('button', { name: 'Save', exact: true }).click()
    await expect(page.getByRole('dialog')).toHaveCount(0)

    await page.getByRole('main').getByText('Count the cash box').click()
    await page.getByRole('button', { name: 'Close', exact: true }).click()
    await page.getByTestId('action-confirm').click()
    await expect(page.getByRole('dialog')).toHaveCount(0)
    await expect(page.getByRole('button', { name: 'Close', exact: true })).toHaveCount(0) // Done: Close is not offered

    // Reopen: in More, asked first with what it does; the task is Open again and Close is back
    await page.getByRole('button', { name: 'More' }).click()
    await page.getByRole('menuitem', { name: 'Reopen' }).click()
    await expect(page.getByRole('alertdialog').or(page.getByRole('dialog'))).toContainText('what closing it did is undone')
    await page.getByTestId('action-confirm').click()
    await expect(page.getByText('Reopened').first()).toBeVisible()
    await expect(page.getByRole('button', { name: 'Close', exact: true })).toBeVisible()
    expect(problems).toEqual([])
  })

  test('a photo from the form, kept in the Media library and shown on the details page', async ({ page }) => {
    const problems: string[] = []
    page.on('pageerror', (e) => problems.push(e.message))
    await page.goto(`/${OWNER.org}/tasks`)
    await page.getByRole('button', { name: 'New task' }).first().click()
    const dialog = page.getByRole('dialog')
    await dialog.getByLabel('Name', { exact: true }).fill('Shelf with a photo')
    await pick(page, 'Location', 'Kilima Retail')
    const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64')
    const uploaded = page.waitForResponse((r) => r.url().includes('/media/attach') && r.request().method() === 'POST')
    await dialog.getByTestId('tasks-photo').locator('input[type=file]').first().setInputFiles({ name: 'shelf.png', mimeType: 'image/png', buffer: png })
    expect((await uploaded).ok()).toBe(true)
    await expect(dialog.getByText('shelf.png')).toBeVisible()
    // the picker hands the file to the form when its upload has settled (no progress left), not when its name shows
    await expect(dialog.getByTestId('tasks-photo').getByText(/^\d+%$/)).toHaveCount(0)
    await dialog.getByRole('button', { name: 'Save', exact: true }).click()
    await expect(page.getByRole('dialog')).toHaveCount(0)
    await page.getByRole('main').getByText('Shelf with a photo').click()
    // the picture, no file name under it; it is named for a screen reader and opens the viewer
    await expect(page.getByTestId('overview-picture').getByRole('button', { name: 'Preview shelf.png' })).toBeVisible()
    // the picture opens in the viewer, full size, with Download
    await page.getByTestId('overview-picture').getByRole('button', { name: /shelf\.png/ }).first().click()
    await expect(page.getByTestId('media-viewer-image')).toBeVisible()
    await expect(page.getByTestId('media-viewer-download')).toBeVisible()
    expect(problems).toEqual([])
  })
  test('Settings › Statuses: a renamed status shows in the list, and Reset to defaults brings it back', async ({ page }) => {
    const problems: string[] = []
    page.on('pageerror', (e) => problems.push(e.message))
    page.on('response', (r) => r.status() >= 400 && problems.push(`${r.status()} ${r.request().method()} ${new URL(r.url()).pathname}`))
    const statuses = async () => {
      await page.goto(`/${OWNER.org}/settings?tab=statuses`)
      await page.getByRole('combobox', { name: 'Workflow' }).click()
      await page.getByRole('option', { name: 'Tasks' }).click()
      await expect(page.locator('code', { hasText: /^open$/ })).toBeVisible() // the code, shown and fixed
    }

    await statuses()
    const label = page.getByLabel('Label for open')
    await label.fill('To do')
    await label.press('Tab')
    await expect(page.getByText('Saved').first()).toBeVisible()
    await page.goto(`/${OWNER.org}/tasks`)
    await expect(page.getByRole('tab', { name: /^To do/ })).toBeVisible({ timeout: 20_000 })

    await statuses()
    await page.getByRole('button', { name: 'Reset to defaults' }).click()
    await expect(page.getByText('Defaults restored').first()).toBeVisible()
    await expect(page.getByLabel('Label for open')).toHaveValue('Open')
    await page.goto(`/${OWNER.org}/tasks`)
    await expect(page.getByRole('tab', { name: /^Open/ })).toBeVisible({ timeout: 20_000 })
    expect(problems).toEqual([])
  })
  test('Export makes the list\'s file in the background: Open goes to its page, numbered, with Download', async ({ page }) => {
    const problems: string[] = []
    page.on('pageerror', (e) => problems.push(e.message))
    page.on('response', (r) => r.status() >= 500 && problems.push(`${r.status()} ${r.request().method()} ${new URL(r.url()).pathname}`))
    await page.goto(`/${OWNER.org}/tasks`)
    await expect(page.getByRole('heading', { name: 'Tasks' }).first()).toBeVisible({ timeout: 20_000 })

    await page.getByTestId('list-more').click()
    await page.getByRole('menuitem', { name: /^Export/ }).click()
    await expect(page.getByText('Export started')).toBeVisible()
    await page.getByRole('button', { name: 'Open', exact: true }).click()
    await expect(page.getByTestId('report-run-page')).toBeVisible({ timeout: 20_000 })
    await expect(page.getByTestId('run-status')).toContainText('Ready', { timeout: 30_000 })
    await expect(page.getByTestId('run-number')).toHaveText(/^JOB-\d{4,}$/)
    const download = page.waitForEvent('download')
    await page.getByTestId('run-download').click()
    expect((await download).suggestedFilename()).toMatch(/tasks.*\.csv$/i)
    expect(problems).toEqual([])
  })

  test('Import maps a file by its labels, asks an unknown value once, checks it, and gives back the rows that did not go in', async ({ page }) => {
    const problems: string[] = []
    page.on('pageerror', (e) => problems.push(e.message))
    page.on('response', (r) => r.status() >= 500 && problems.push(`${r.status()} ${r.request().method()} ${new URL(r.url()).pathname}`))
    const stamp = Date.now()
    await page.goto(`/${OWNER.org}/tasks`)
    await expect(page.getByRole('heading', { name: 'Tasks' }).first()).toBeVisible({ timeout: 20_000 })

    await page.getByTestId('list-more').click()
    await page.getByRole('menuitem', { name: 'Import from a file' }).click()
    const dialog = page.getByRole('dialog')
    const template = page.waitForEvent('download')
    await dialog.getByTestId('import-template').click()
    expect((await template).suggestedFilename()).toMatch(/import template\.xlsx$/)

    const csv = `Name,Status,Location\nImported ${stamp},Done,Kilima Retail\nImported later ${stamp},Finsihed,Kilima Retail\n,Open,Kilima Retail\n`
    await dialog.locator('input[type=file]').first().setInputFiles({ name: `tasks ${stamp}.csv`, mimeType: 'text/csv', buffer: Buffer.from(csv) })
    await expect(dialog.getByTestId('import-file')).toContainText('3 rows')
    await dialog.getByTestId('import-next').click()
    await expect(dialog.getByTestId('import-wizard')).toHaveAttribute('data-step', 'map') // Name, Status, Location matched by their labels
    await dialog.getByTestId('import-next').click()
    await expect(dialog.getByTestId('import-value')).toContainText('"Finsihed": 1 row')
    await pick(page, 'What "Finsihed" means', 'Done')
    await dialog.getByTestId('import-next').click()
    await expect(dialog.getByTestId('import-new')).toHaveText('2')
    await expect(dialog.getByTestId('import-wrong')).toContainText('Row 4')
    await dialog.getByTestId('import-wrong-skip').getByRole('radio').click()
    await dialog.getByTestId('import-start').click()

    await expect(page.getByText('Import started')).toBeVisible()
    await page.getByRole('button', { name: 'Open', exact: true }).click()
    await expect(page.getByTestId('run-bulk')).toContainText('2 imported', { timeout: 30_000 })
    await expect(page.getByTestId('batch-skipped')).toContainText('Row 4')
    const rows = page.waitForEvent('download')
    await page.getByTestId('run-download-rows').click()
    expect((await rows).suggestedFilename()).toBe(`tasks ${stamp} - not imported.csv`)

    await page.goto(`/${OWNER.org}/tasks`)
    // the newest first: both new tasks, the "Finsihed" one as Done
    await expect(page.locator('[data-list-row]', { hasText: `Imported ${stamp}` })).toBeVisible({ timeout: 20_000 })
    await expect(page.locator('[data-list-row]', { hasText: `Imported later ${stamp}` })).toContainText('Done')
    expect(problems).toEqual([])
  })
  test('a batch, and a file, that wait for approval are each one request, done once the Owner approves', async ({ page: owner, browser }) => {
    const problems: string[] = []
    const watch = (p: Page) => p.on('pageerror', (e) => problems.push(e.message)) && p.on('response', (r) => r.status() >= 500 && problems.push(`${r.status()} ${r.request().method()} ${new URL(r.url()).pathname}`))
    const stamp = Date.now()
    watch(owner)
    await owner.goto(`/${OWNER.org}/approval-workflows`)
    for (const code of ['Tasks.close', 'Tasks.create']) {
      const row = owner.locator(`main [data-action="${code}"]`)
      if ((await row.getByRole('switch').getAttribute('aria-checked')) !== 'true') await row.getByRole('switch').click()
      await expect(row).toContainText('The owner')
    }
    const approve = async (what: string, done: RegExp) => {
      await owner.goto(`/${OWNER.org}/approvals`)
      await owner.locator('main').getByText(what).first().click()
      await expect(owner.getByTestId('request-rows')).toBeVisible()
      await owner.getByRole('button', { name: 'Approve' }).first().click()
      await owner.getByRole('dialog').getByRole('button', { name: 'Approve' }).click()
      await expect(owner.locator('main')).toContainText('read-only now')
      await expect(async () => {
        await owner.reload()
        await expect(owner.locator('main')).toContainText(done, { timeout: 2_000 })
      }).toPass({ timeout: 30_000 })
    }

    const omari = await (await browser.newContext({ storageState: undefined, reducedMotion: 'reduce' })).newPage()
    watch(omari)
    await signInToOrganization(omari, { username: 'omari.m', password: 'password' }, { slug: OWNER.org, name: OWNER.orgName })
    const ask = async () => {
      const gate = omari.getByRole('dialog').filter({ hasText: 'This needs approval' })
      const covers = await gate.getByTestId('request-rows').innerText()
      await gate.getByRole('button', { name: 'Send for approval' }).click()
      await expect(gate).toHaveCount(0)
      return covers
    }

    // the file: two rows, nothing goes in before the Owner's yes
    await omari.goto(`/${OWNER.org}/tasks`)
    await omari.getByTestId('list-more').click()
    await omari.getByRole('menuitem', { name: 'Import from a file' }).click()
    const wizard = omari.getByRole('dialog').filter({ has: omari.getByTestId('import-wizard') })
    await wizard.locator('input[type=file]').first().setInputFiles({ name: `asked ${stamp}.csv`, mimeType: 'text/csv', buffer: Buffer.from(`Name,Location\nAsked one ${stamp},Kilima Retail\nAsked two ${stamp},Kilima Retail\n`) })
    await expect(wizard.getByTestId('import-file')).toContainText('2 rows')
    for (const step of ['map', 'values', 'check']) {
      await wizard.getByTestId('import-next').click()
      await expect(wizard.getByTestId('import-wizard')).toHaveAttribute('data-step', step)
    }
    await expect(wizard.getByTestId('import-start')).toContainText('Request to import 2 rows')
    await wizard.getByTestId('import-start').click()
    expect(await ask()).toContain(`Asked one ${stamp}`)
    await expect(wizard).toHaveCount(0)
    await omari.goto(`/${OWNER.org}/tasks?search=${stamp}`)
    await expect(omari.locator('[data-list-row]')).toHaveCount(0)
    await approve(`asked ${stamp}.csv`, /2 done/)

    // the batch: one request for both, with nothing to type
    await omari.goto(`/${OWNER.org}/tasks?search=${stamp}`)
    await expect(omari.locator('[data-list-row]')).toHaveCount(2)
    await omari.getByTestId('list-more').click()
    await omari.getByRole('menuitem', { name: 'Select many rows' }).click()
    await omari.getByTestId('batch-page').click()
    await expect(omari.getByTestId('batch-action-close')).toContainText('Request to close')
    await omari.getByTestId('batch-action-close').click()
    expect(await ask()).toContain('2 records')
    await expect(omari.locator('[data-list-row]').filter({ hasText: 'Done' })).toHaveCount(0)
    await approve('2 records', /2 done/)
    await omari.reload()
    await expect(omari.locator('[data-list-row]').filter({ hasText: 'Done' })).toHaveCount(2)

    // as it was, for the tests after this one
    await owner.goto(`/${OWNER.org}/approval-workflows`)
    await owner.locator('main [data-action="Tasks.create"]').getByRole('switch').click()
    await expect(owner.locator('main [data-action="Tasks.create"]')).toContainText('Runs at once')
    expect(problems).toEqual([])
  })
})
