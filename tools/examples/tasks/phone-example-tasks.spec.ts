import { closeKeyboard, expect, ON_EMULATOR, shootPhoto, tap, test, type Page } from './phone-test'
import { existsSync, readFileSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { API_ORIGIN, API_PORT } from '../../../../web/tests/e2e/env'
import { totp } from '../../../../web/tests/e2e/totp'

/*
 * The example Tasks module on the phone, on the real API: the list with its status pills and quick tabs, the
 * form with a status, a due date, an assignee and a location picked from sheets, never a native picker, and the task's
 * page with its actions.
 * Skipped unless tools/examples/check.sh installed the example phone module.
 */
const HERE = path.dirname(fileURLToPath(import.meta.url))
const page_ = path.resolve(HERE, '../../src/modules/tasks/screens/TasksSheet.vue')
test.skip(!existsSync(page_) || !readFileSync(page_, 'utf8').includes('RecordPick'), 'the example Tasks phone module is not installed')
const ORG = 'kilima-retail'
const API = API_ORIGIN.replace(String(API_PORT), String(API_PORT + 10))
const asOwner = async (page: Page) => ({ Authorization: `Bearer ${await page.evaluate(() => localStorage.getItem('bootbox.token') ?? sessionStorage.getItem('bootbox.token'))}`, 'X-Organization': ORG, Accept: 'application/json' })

async function signInOwner(page: Page) {
  await page.goto('/login')
  await page.getByLabel('Email, phone or username').fill('amina.j')
  await page.getByLabel('Password', { exact: true }).fill('password')
  await page.getByRole('button', { name: /^Sign in$/ }).click()
  await page.getByRole('heading', { name: 'Two-step verification' }).waitFor({ timeout: 30_000 })
  for (let attempt = 0; attempt < 3; attempt++) {
    const answer = page.waitForResponse((r) => r.url().endsWith('/auth/otp/confirm') && r.request().method() === 'POST')
    await page.getByRole('textbox', { name: 'Two-step verification 1' }).click()
    await page.keyboard.type(totp())
    if ((await answer).ok()) break
    await page.waitForTimeout(30_000 - (Date.now() % 30_000) + 1000)
    await page.getByRole('textbox', { name: 'Two-step verification 1' }).fill('')
  }
  await page.waitForURL(new RegExp(`/(${ORG}|orgs)`), { timeout: 30_000 })
  if (page.url().includes('/orgs')) await page.getByText('Kilima Retail').first().click()
  await expect(page.getByTestId('home')).toBeVisible({ timeout: 30_000 })
}

test('a task made on the phone: status, date and assignee from sheets, pills and quick tabs', async ({ page }) => {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(e.message))
  page.on('response', (r) => r.url().includes('/api/') && r.status() >= 500 && problems.push(`${r.status()} ${r.url()}`))
  await signInOwner(page)

  await page.goto(`/${ORG}/tasks`)
  await page.getByRole('button', { name: 'New task' }).click()
  await page.getByTestId('tasks-name').fill('Count the shelves')
  await closeKeyboard(page)
  // a new task starts in the first status: the create form has no status
  await expect(page.getByTestId('tasks-task_status_id')).toHaveCount(0)
  await page.getByTestId('tasks-due_date').click()
  await page.getByTestId('date-sheet').locator('[data-date]').nth(14).click() // the 15th of the shown month
  await page.getByTestId('tasks-assignee_id').click()
  await page.getByTestId('record-sheet').getByRole('searchbox').fill('Amina')
  await page.getByRole('option', { name: /Amina/ }).first().click()
  await page.getByTestId('tasks-location_id').click()
  await page.getByRole('option', { name: 'Kilima Retail' }).first().click()
  await page.getByRole('button', { name: 'Save' }).click()

  const row = page.getByTestId('tasks-list').getByRole('button').filter({ hasText: 'Count the shelves' })
  await expect(row).toBeVisible()
  await expect(row).toContainText('Open')
  await expect(row).toContainText('Amina')

  // the row opens the task's page: its status and facts; Edit brings the choices back, shown by their labels
  await row.click()
  const record = page.getByTestId('record-page')
  await expect(record.getByRole('heading', { level: 2, name: 'Count the shelves' })).toBeVisible()
  await expect(record.getByTestId('record-status')).toHaveText('Open')
  await expect(record).toContainText('Amina')
  // on edit: the statuses no action leads to (Done is the Close action's)
  await record.getByRole('button', { name: 'Edit' }).click()
  await expect(page.getByTestId('tasks-assignee_id')).toContainText('Amina')
  await expect(page.getByTestId('tasks-location_id')).toContainText('Kilima Retail')
  await page.getByTestId('tasks-task_status_id').click()
  await expect(page.getByRole('option', { name: 'Done' })).toHaveCount(0)
  await page.getByRole('option', { name: 'In progress' }).click()
  await page.getByRole('button', { name: 'Save' }).click()
  await expect(record.getByTestId('record-status')).toHaveText('In progress')

  // its declared actions, on the phone: Reassign, in More, asks for the user in its action sheet and runs on the server
  await expect(record.getByRole('button', { name: 'Close' })).toBeVisible() // a header action
  await record.getByRole('button', { name: 'More' }).click()
  await page.getByRole('button', { name: 'Reassign' }).click()
  await page.getByTestId('action-sheet').getByTestId('action-assignee_id').click()
  await page.getByTestId('record-sheet').getByRole('searchbox').fill('Omari')
  await page.getByRole('option', { name: /Omari/ }).first().click()
  const ran = page.waitForResponse((r) => r.url().endsWith('/reassign') && r.request().method() === 'POST')
  await page.getByRole('button', { name: 'Reassign' }).last().click()
  expect((await ran).ok()).toBe(true)
  await expect(record).toContainText('Omari')

  // Close may wait for approval: it asks the server's approval gate first; for the owner no workflow applies, so
  // after the confirm it runs, and the page shows Done
  const gate = page.waitForResponse((r) => r.url().includes('/approvals/gate?') && r.request().method() === 'GET')
  await record.getByRole('button', { name: 'Close' }).click()
  await page.getByRole('alertdialog').getByRole('button', { name: 'Close' }).click()
  expect((await gate).ok()).toBe(true)
  await expect(record.getByTestId('record-status')).toHaveText('Done')
  // Done is locked: the task is no longer edited
  await expect(record.getByRole('button', { name: 'Edit' })).toHaveCount(0)
  await page.goto(`/${ORG}/tasks`)

  // the quick tabs filter by status
  await page.getByRole('tab', { name: 'In progress' }).click()
  await expect(page.getByTestId('tasks-list').getByText('Count the shelves')).toHaveCount(0) // it is Done now
  await page.getByRole('tab', { name: 'Done' }).click()
  await expect(page.getByTestId('tasks-list').getByText('Count the shelves')).toBeVisible()

  // the task's Notes tab (a child): a note added there is the task's
  await page.getByTestId('tasks-list').getByText('Count the shelves').click()
  const task = page.getByTestId('record-page')
  await task.getByRole('tab', { name: 'Notes' }).click()
  await task.getByRole('button', { name: 'Add' }).click()
  await expect(page.getByTestId('task-notes-task_id')).toHaveCount(0) // the parent is the task: locked
  await page.getByTestId('task-notes-title').fill('Two shelves are empty')
  await closeKeyboard(page)
  await page.getByRole('button', { name: 'Save' }).click()
  await expect(task.getByTestId('child-tab-notes')).toContainText('Two shelves are empty')

  // a quote's lines from the product catalog; the server works out the totals
  const headers = await asOwner(page)
  expect((await page.request.post(`${API}/api/products/create`, { headers, data: { name: 'Masala tea', price: '1000.00' } })).ok()).toBe(true)
  await page.goto(`/${ORG}/quotes`)
  await page.getByRole('button', { name: 'New quote' }).click()
  await page.getByTestId('quotes-customer').fill('Amina Juma')
  await closeKeyboard(page)
  await page.getByTestId('lines-field').getByRole('button', { name: 'Add lines' }).click()
  await page.getByRole('button', { name: /Masala tea/ }).first().click()
  await page.getByRole('textbox', { name: 'Quantity' }).fill('2')
  await tap(page.getByRole('button', { name: /^Add · / })) // a finger: the keyboard is up
  await page.getByRole('button', { name: 'Done' }).click()
  await expect(page.getByTestId('lines-field')).toContainText('1 line · 2 units') // and 2,360 with VAT
  await expect(page.getByTestId('lines-field')).toContainText('2,360')
  await page.getByRole('button', { name: 'Save' }).click()
  await page.getByTestId('quotes-list').getByText('Amina Juma').first().click()
  const quote = page.getByTestId('record-page')
  await expect(quote.getByTestId('lines-card')).toContainText('Masala tea')
  await expect(quote.getByTestId('lines-total')).toHaveText('2,360') // 2 × 1,000 plus 18% VAT, the server's
  expect(problems).toEqual([])
})

test('a task\'s photo from the camera, kept in the Media library', async ({ page }) => {
  test.skip(!ON_EMULATOR, 'the camera is the phone\'s')
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(e.message))
  await signInOwner(page)
  await page.goto(`/${ORG}/tasks`)
  await page.getByRole('button', { name: 'New task' }).click()
  await page.getByTestId('tasks-name').fill('Photo of the shelf')
  await closeKeyboard(page)
  await page.getByTestId('tasks-location_id').click()
  await page.getByRole('option', { name: 'Kilima Retail' }).first().click()
  const uploaded = page.waitForResponse((r) => r.url().includes('/media/attach') && r.request().method() === 'POST', { timeout: 60_000 })
  await tap(page.getByTestId('tasks-photo').getByTestId('media-camera'))
  await shootPhoto()
  expect((await uploaded).ok()).toBe(true) // connected: straight into the library
  await expect(page.getByTestId('tasks-photo').getByTestId('media-view').locator('img')).toBeVisible({ timeout: 20_000 })
  await tap(page.getByRole('button', { name: 'Save' }))
  await page.getByTestId('tasks-list').getByText('Photo of the shelf').click()
  await expect(page.getByTestId('tasks-photo-file').locator('img')).toBeVisible({ timeout: 20_000 })
  expect(problems).toEqual([])
})

