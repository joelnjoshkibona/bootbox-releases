import { closeKeyboard, cutText, expect, noSignal, type Page, signal, syncNow, test } from './phone-test'
import { existsSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { API_ORIGIN, API_PORT } from '../../../../web/tests/e2e/env'
import { totp } from '../../../../web/tests/e2e/totp'

/*
 * Sync mode, end to end: the phone app with its own store against the real API. A task made without signal waits on
 * the phone and arrives when the signal is back; a task changed on the server and on the phone shows mine and theirs, and
 * Keep mine wins. The waiting list cuts no long name. Needs a Tasks module on both sides (CI makes them: bootbox:module Tasks --sync, npm run make:module tasks).
 */
const HERE = path.dirname(fileURLToPath(import.meta.url))
const API = API_ORIGIN.replace(String(API_PORT), String(API_PORT + 10))
const ORG = 'kilima-retail'
const LONG = 'Count the Wauzajiwavifaavyaujenziwamsokonimkuu shelves and the boxes behind the counter before the shop opens'
test.skip(!existsSync(path.resolve(HERE, '../../src/modules/tasks/module.ts')), 'needs the generated Tasks phone module (npm run make:module -- tasks)')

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

async function syncNowOnItsPage(page: Page) {
  await page.goto(`/${ORG}/sync`)
  await syncNow(page)
}

test('changes made without signal wait on the phone, arrive with Sync now, and a conflict asks mine or theirs', async ({ page }) => {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(e.message))

  await signInOwner(page)
  await expect(page.getByTestId('sync-line')).toBeVisible()
  await expect(page.getByTestId('first-sync')).toBeHidden({ timeout: 30_000 })
  // the first sync is over (its overlay shows only once it has started: hidden alone can be too soon on a phone)
  await expect(page.getByTestId('sync-line')).toContainText('Last synced', { timeout: 30_000 })

  // B5: a half-typed form survives a cold start (the app killed and opened again): the banner offers it, Continue puts it back,
  // and saving forgets it
  await page.goto(`/${ORG}/tasks`)
  await page.getByRole('button', { name: 'New task' }).click()
  const kept = page.waitForResponse((r) => r.url().includes('/api/local/drafts/tasks.new') && r.request().method() === 'PUT')
  await page.getByTestId('tasks-name').fill('Half typed task')
  await kept
  await page.goto(`/${ORG}/tasks`)
  await page.getByRole('button', { name: 'New task' }).click()
  await expect(page.getByTestId('draft-banner')).toBeVisible({ timeout: 20_000 })
  await page.getByTestId('draft-continue').click()
  await expect(page.getByTestId('tasks-name')).toHaveValue('Half typed task')
  await page.getByRole('button', { name: 'Close' }).first().click()
  await page.getByRole('button', { name: 'New task' }).click()
  await expect(page.getByTestId('draft-banner')).toBeVisible() // closed without saving: still kept
  await page.getByTestId('draft-discard').click()
  await expect(page.getByTestId('draft-banner')).toBeHidden()
  await page.getByRole('button', { name: 'Close' }).first().click()

  // made without signal: kept on the phone and waiting
  await noSignal(page)
  await page.goto(`/${ORG}/tasks`)
  await page.getByRole('button', { name: 'New task' }).click()
  await page.getByTestId('tasks-name').fill('Count the shelves')
  await closeKeyboard(page)
  await page.getByRole('button', { name: 'Save' }).click()
  await expect(page.getByTestId('tasks-list').getByText('Count the shelves')).toBeVisible()
  // and one with a long name: the waiting list shows it whole, on a 390px phone, and cuts nothing
  await page.getByRole('button', { name: 'New task' }).click()
  await page.getByTestId('tasks-name').fill(LONG)
  await closeKeyboard(page)
  await page.getByRole('button', { name: 'Save' }).click()
  await expect(page.getByTestId('tasks-list').getByText(LONG)).toBeVisible()
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto(`/${ORG}/sync`)
  await expect(page.getByTestId('sync-waiting')).toContainText('New in Tasks: Count the shelves')
  await expect(page.getByTestId('sync-waiting')).toContainText(`New in Tasks: ${LONG}`)
  expect(await cutText(page)).toEqual({ cut: [], over: [], wide: [], sideways: [] })

  // the signal is back: it arrives on the server
  await signal(page)
  await syncNowOnItsPage(page)
  await expect(page.getByText('Nothing is waiting. Everything you did is on the server.')).toBeVisible()
  const headers = await asOwner(page)
  const listed = await (await page.request.get(`${API}/api/tasks/list`, { headers })).json()
  const task = listed.data.data.find((t: { name: string }) => t.name === 'Count the shelves')
  expect(task?.version).toBe(1)

  // changed on the server, and here without signal: a conflict
  expect((await page.request.put(`${API}/api/tasks/${task.uuid}/edit`, { headers, data: { name: 'Count the shelves (server)' } })).ok()).toBe(true)
  await noSignal(page)
  await page.goto(`/${ORG}/tasks`)
  await page.getByTestId('tasks-list').getByText('Count the shelves').click()
  await page.getByTestId('record-page').getByRole('button', { name: 'Edit' }).click() // the row opens its page
  await page.getByTestId('tasks-name').fill('Count the shelves (phone)')
  await closeKeyboard(page)
  await page.getByRole('button', { name: 'Save' }).click()
  await expect(page.getByTestId('record-page').getByText('Count the shelves (phone)').first()).toBeVisible() // kept on the phone: leaving sooner would cut the save short
  await signal(page)
  await syncNowOnItsPage(page)
  await expect(page.getByTestId('sync-conflicts')).toContainText('Count the shelves (phone)')
  await page.getByTestId('sync-conflicts').getByRole('button').first().click()
  const differs = page.getByTestId('conflict').locator('[data-differs]')
  await expect(differs).toHaveCount(1)
  await expect(differs).toContainText('Count the shelves (phone)')
  await expect(differs).toContainText('Count the shelves (server)')
  await page.getByRole('button', { name: 'Keep mine' }).click()
  await expect.poll(async () => (await (await page.request.get(`${API}/api/tasks/${task.uuid}/view`, { headers })).json()).data?.name ?? null, { timeout: 30_000 }).toBe('Count the shelves (phone)')

  expect(problems).toEqual([])
})
