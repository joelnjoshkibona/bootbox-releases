import { closeKeyboard, expect, noSignal, ON_EMULATOR, shootPhoto, signal, syncNow, tap, test, type Page } from './phone-test'
import { existsSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { API_ORIGIN, API_PORT } from '../../../../web/tests/e2e/env'
import { totp } from '../../../../web/tests/e2e/totp'

/*
 * The generated example Tasks in sync mode (generator contract 3): a task made without signal, with its location, waits
 * on the phone and reaches the server once the signal is back; an action made without signal waits and is sent the same
 * way. Bootbox's own sync.spec.ts covers conflicts on a bare
 * Tasks; this one is the generated module's. Copied in by tools/examples/check.sh.
 */
const HERE = path.dirname(fileURLToPath(import.meta.url))
const API = API_ORIGIN.replace(String(API_PORT), String(API_PORT + 10))
const ORG = 'kilima-retail'
test.skip(!existsSync(path.resolve(HERE, '../../src/modules/tasks/module.ts')), 'needs the generated example Tasks phone module (tools/examples/check.sh)')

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
    await page.waitForTimeout(30_000 - (Date.now() % 30_000) + 1000) // a code is taken once per 30 seconds
    await page.getByRole('textbox', { name: 'Two-step verification 1' }).fill('')
  }
  await page.waitForURL(new RegExp(`/(${ORG}|orgs)`), { timeout: 30_000 })
  if (page.url().includes('/orgs')) await page.getByText('Kilima Retail').first().click()
  await expect(page.getByTestId('home')).toBeVisible({ timeout: 30_000 })
}

const asOwner = async (page: Page) => ({ Authorization: `Bearer ${await page.evaluate(() => localStorage.getItem('bootbox.token') ?? sessionStorage.getItem('bootbox.token'))}`, 'X-Organization': ORG, Accept: 'application/json' })

test('a generated sync module works offline: pickers from the phone, waiting per module, sent, then a fresh copy', async ({ page }) => {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(e.message))
  await signInOwner(page)
  await expect(page.getByTestId('first-sync')).toBeHidden({ timeout: 30_000 })
  // the first sync is over (its overlay shows only once it has started: hidden alone can be too soon on a phone)
  await expect(page.getByTestId('sync-line')).toContainText('Last synced', { timeout: 30_000 })

  // without signal: the location and the user come from the phone's own read-only copy of its reference data
  await noSignal(page)
  await page.goto(`/${ORG}/tasks`)
  await page.getByRole('button', { name: 'New task' }).click()
  await page.getByTestId('tasks-name').fill('Stack the crates')
  await closeKeyboard(page)
  await page.getByTestId('tasks-assignee_id').click()
  await page.getByTestId('record-sheet').getByRole('searchbox').fill('Amina')
  await page.getByRole('option', { name: /Amina/ }).first().click()
  await page.getByTestId('tasks-location_id').click()
  await page.getByRole('option', { name: 'Kilima Retail' }).first().click()
  await page.getByRole('button', { name: 'Save' }).click()
  await expect(page.getByTestId('tasks-list').getByText('Stack the crates')).toBeVisible()

  // what waits, per module, with its count
  await page.goto(`/${ORG}/sync`)
  await expect(page.getByTestId('waiting-Tasks').getByTestId('waiting-count')).toHaveText('1')
  await expect(page.getByTestId('waiting-Tasks')).toContainText('Stack the crates')
  await expect(page.getByRole('button', { name: 'Download a fresh copy' })).toBeDisabled() // it needs signal

  // the signal is back: Sync now sends it
  await signal(page)
  await page.reload()
  await syncNow(page)
  await expect(page.getByText('Nothing is waiting. Everything you did is on the server.')).toBeVisible({ timeout: 30_000 })
  const headers = await asOwner(page)
  const listed = await (await page.request.get(`${API}/api/tasks/list`, { headers })).json()
  const task = listed.data.data.find((t: { name: string }) => t.name === 'Stack the crates')
  expect(task?.version).toBe(1)
  expect(task?.location_id).toBeTruthy()
  expect(task?.assignee_id).toBeTruthy()

  // a fresh copy: the phone forgets and downloads again, and the task is back from the server
  await page.getByRole('button', { name: 'Download a fresh copy' }).click()
  await expect(page.getByText('Fresh copy downloaded')).toBeVisible({ timeout: 60_000 })
  await page.goto(`/${ORG}/tasks`)
  await expect(page.getByTestId('tasks-list').getByText('Stack the crates')).toBeVisible()

  // an action without signal waits like an edit: Reassign shows at once, counts under Tasks, and Sync now runs it
  await noSignal(page)
  await page.getByTestId('tasks-list').getByText('Stack the crates').click()
  const record = page.getByTestId('record-page')
  await record.getByRole('button', { name: 'More' }).click()
  await page.getByRole('button', { name: 'Reassign' }).click()
  await page.getByTestId('action-sheet').getByTestId('action-assignee_id').click()
  await page.getByTestId('record-sheet').getByRole('searchbox').fill('Omari')
  await page.getByRole('option', { name: /Omari/ }).first().click()
  await page.getByRole('button', { name: 'Reassign' }).last().click()
  await expect(page.getByText('Done here: it waits to send.')).toBeVisible()
  await expect(record.getByRole('button', { name: 'Close' })).toBeDisabled() // it may wait for approval: never queued offline
  await page.goto(`/${ORG}/sync`)
  await expect(page.getByTestId('waiting-Tasks').getByTestId('waiting-count')).toHaveText('1')
  await signal(page)
  await page.reload()
  await syncNow(page)
  await expect(page.getByText('Nothing is waiting. Everything you did is on the server.')).toBeVisible({ timeout: 30_000 })
  const after = (await (await page.request.get(`${API}/api/tasks/list`, { headers })).json()).data.data.find((t: { name: string }) => t.name === 'Stack the crates')
  expect(after.assignee_id).not.toBe(task.assignee_id)
  expect(after.version).toBe(task.version + 1)

  // without signal: a task, a note under it (made on its Notes tab) and a quote with lines, all made offline; Sync
  // now sends them in order and the server has the note pointing at that task, and the quote with its server totals
  expect((await page.request.post(`${API}/api/products/create`, { headers, data: { name: 'Masala tea', price: '1000.00' } })).ok()).toBe(true)
  await syncNow(page) // the product arrives as reference data (with its price)
  await expect(page.getByText('Nothing is waiting. Everything you did is on the server.')).toBeVisible({ timeout: 30_000 })
  await noSignal(page)
  await page.goto(`/${ORG}/tasks`)
  await page.getByRole('button', { name: 'New task' }).click()
  await page.getByTestId('tasks-name').fill('Paint the door')
  await closeKeyboard(page)
  await page.getByTestId('tasks-location_id').click()
  await page.getByRole('option', { name: 'Kilima Retail' }).first().click()
  await page.getByRole('button', { name: 'Save' }).click()
  await page.getByTestId('tasks-list').getByText('Paint the door').click()
  const offlineTask = page.getByTestId('record-page')
  await offlineTask.getByRole('tab', { name: 'Notes' }).click()
  await offlineTask.getByRole('button', { name: 'Add' }).click()
  await page.getByTestId('task-notes-title').fill('Buy blue paint')
  await closeKeyboard(page)
  await page.getByRole('button', { name: 'Save' }).click()
  await expect(offlineTask.getByTestId('child-tab-notes')).toContainText('Buy blue paint')

  await page.goto(`/${ORG}/quotes`)
  await page.getByRole('button', { name: 'New quote' }).click()
  await page.getByTestId('quotes-customer').fill('Offline customer')
  await closeKeyboard(page)
  await page.getByTestId('lines-field').getByRole('button', { name: 'Add lines' }).click()
  await page.getByRole('button', { name: /Masala tea/ }).first().click()
  await page.getByRole('textbox', { name: 'Quantity' }).fill('3')
  await tap(page.getByRole('button', { name: /^Add · / })) // a finger: the keyboard is up
  await page.getByRole('button', { name: 'Done' }).click()
  await page.getByRole('button', { name: 'Save' }).click()
  await page.getByTestId('quotes-list').getByText('Offline customer').first().click()
  await expect(page.getByTestId('lines-total')).toHaveText('3,540') // worked out on the phone

  await page.goto(`/${ORG}/sync`)
  for (const m of ['Tasks', 'TaskNotes', 'Quotes']) await expect(page.getByTestId(`waiting-${m}`).getByTestId('waiting-count')).toHaveText('1')
  await signal(page)
  await page.reload()
  await syncNow(page)
  await expect(page.getByText('Nothing is waiting. Everything you did is on the server.')).toBeVisible({ timeout: 30_000 })
  const serverTask = (await (await page.request.get(`${API}/api/tasks/list`, { headers })).json()).data.data.find((t: { name: string }) => t.name === 'Paint the door')
  const note = (await (await page.request.get(`${API}/api/task-notes/list`, { headers })).json()).data.data.find((n: { title: string }) => n.title === 'Buy blue paint')
  expect(note.task_id).toBe(serverTask.id) // the uuid link the phone made became the task's id
  const quote = (await (await page.request.get(`${API}/api/quotes/list`, { headers })).json()).data.data.find((q: { customer: string }) => q.customer === 'Offline customer')
  expect(quote.total).toBe('3540.00') // the server's own figures
  expect(problems).toEqual([])
})

test('a photo taken without signal goes after its task', async ({ page }) => {
  test.skip(!ON_EMULATOR, 'the camera is the phone\'s')
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(e.message))
  await signInOwner(page)
  await expect(page.getByTestId('first-sync')).toBeHidden({ timeout: 30_000 })
  await expect(page.getByTestId('sync-line')).toContainText('Last synced', { timeout: 30_000 })
  const headers = await asOwner(page)

  await noSignal(page)
  await page.goto(`/${ORG}/tasks`)
  await page.getByRole('button', { name: 'New task' }).click()
  await page.getByTestId('tasks-name').fill('Photo made offline')
  await closeKeyboard(page)
  await page.getByTestId('tasks-location_id').click()
  await page.getByRole('option', { name: 'Kilima Retail' }).first().click()
  await tap(page.getByTestId('tasks-photo').getByTestId('media-camera'))
  await shootPhoto()
  await expect(page.getByTestId('tasks-photo').getByTestId('media-view').locator('img')).toBeVisible({ timeout: 20_000 }) // the phone's own copy
  await tap(page.getByRole('button', { name: 'Save' }))
  await page.getByTestId('tasks-list').getByText('Photo made offline').click()
  await expect(page.getByTestId('tasks-photo-file').locator('img')).toBeVisible({ timeout: 20_000 })

  await page.goto(`/${ORG}/sync`)
  await expect(page.getByTestId('waiting-Tasks').getByTestId('waiting-count')).toHaveText('2') // the task, then its photo
  await signal(page)
  await page.reload()
  await syncNow(page)
  await expect(page.getByText('Nothing is waiting. Everything you did is on the server.')).toBeVisible({ timeout: 30_000 })
  const task = (await (await page.request.get(`${API}/api/tasks/list`, { headers })).json()).data.data.find((t: { name: string }) => t.name === 'Photo made offline')
  expect(task.photo).toMatch(/^[0-9a-f-]{36}$/) // the server's media uuid
  await page.goto(`/${ORG}/tasks`)
  await page.getByTestId('tasks-list').getByText('Photo made offline').click()
  await expect(page.getByTestId('tasks-photo-file').locator('img')).toBeVisible({ timeout: 20_000 }) // now the server's file
  expect(problems).toEqual([])
})

