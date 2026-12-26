import { closeKeyboard, expect, noSignal, ON_EMULATOR, pressBack, signal, syncNow, test, type Page } from './phone-test'
import { execFileSync } from 'node:child_process'
import { existsSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { API_ORIGIN, API_PORT } from '../../../../web/tests/e2e/env'
import { totp } from '../../../../web/tests/e2e/totp'

/*
 * Create from a picker, in every data mode: a task note's Task picker offers to create the task that isn't there
 * yet; its form opens on top with the typed name, its save picks the new task in the note, and the note keeps what was
 * typed. Back on the form on top closes it alone. Without signal (sync) both are made on the phone and sent in order:
 * the server's note points at the server's task. Copied in by tools/examples/check.sh three times, one per data mode
 * (example-, phone-example- and sync-example-create-from-picker.spec.ts).
 */
const HERE = path.dirname(fileURLToPath(import.meta.url))
test.skip(!existsSync(path.resolve(HERE, '../../src/modules/task-notes/screens/TaskNotesSheet.vue')), 'needs the example Tasks and TaskNotes phone modules (tools/examples/check.sh)')
const MODE = process.env.E2E_DATA_MODE ?? 'connected'
const ORG = MODE === 'phone' ? 'this-phone' : 'kilima-retail'
const API = API_ORIGIN.replace(String(API_PORT), String(API_PORT + 10))
const TASK = 'Label the shelves' // no other spec's task: the run's server is shared by a mode's specs
const NOTE = 'Shelf labels'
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
    await page.waitForTimeout(30_000 - (Date.now() % 30_000) + 1000) // a code is taken once per 30 seconds
    await page.getByRole('textbox', { name: 'Two-step verification 1' }).fill('')
  }
  await page.waitForURL(new RegExp(`/(${ORG}|orgs)`), { timeout: 30_000 })
  if (page.url().includes('/orgs')) await page.getByText('Kilima Retail').first().click()
  await expect(page.getByTestId('home')).toBeVisible({ timeout: 30_000 })
}

/** The phone's screen as it is, kept with the test's results (a WebView's own screenshot misses the sheets' layer). */
async function shot(name: string) {
  const file = test.info().outputPath(`${MODE}-${name}.png`)
  if (ON_EMULATOR) execFileSync('sh', ['-c', `adb -s ${process.env.ANDROID_SERIAL} exec-out screencap -p > '${file}'`])
  await test.info().attach(name, { path: file, contentType: 'image/png' }).catch(() => undefined)
}

/** Back: the phone's own button on the emulator; in a browser, the Escape it sends to the open layer. */
const back = (page: Page) => (ON_EMULATOR ? pressBack() : page.keyboard.press('Escape'))

test('a task made from the task note\'s picker is picked in the note, which keeps what was typed', async ({ page }) => {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(e.message))
  page.on('response', (r) => r.url().includes('/api/') && r.status() >= 500 && problems.push(`${r.status()} ${r.url()}`))
  if (MODE !== 'phone') await signInOwner(page)
  if (MODE === 'sync') {
    await expect(page.getByTestId('first-sync')).toBeHidden({ timeout: 30_000 })
    await expect(page.getByTestId('sync-line')).toContainText('Last synced', { timeout: 30_000 })
    await noSignal(page) // both are made without signal
  }

  await page.goto(`/${ORG}/task-notes`)
  await page.getByRole('button', { name: 'New task note' }).click()
  const noteSheet = page.getByRole('dialog', { name: 'New task note' })
  await page.getByTestId('task-notes-title').fill(NOTE)
  await page.getByTestId('task-notes-body').fill('Print new labels for aisle 3')
  await closeKeyboard(page)

  // the picker: a name no task has; the create row stays at the sheet's foot, under the (empty) results
  const field = page.getByTestId('task-notes-task_id')
  await field.click()
  const picker = page.getByRole('dialog', { name: 'Task', exact: true })
  await picker.getByRole('searchbox').fill(TASK)
  await expect(picker.getByText('Nothing found')).toBeVisible()
  const create = picker.getByTestId('picker-create')
  await expect(create).toHaveText(`Create "${TASK}"`)
  await closeKeyboard(page)
  const row = (await create.boundingBox())!
  const sheet = (await picker.boundingBox())!
  expect(row.y + row.height).toBeGreaterThan(sheet.y + sheet.height - 120) // the foot, not under the list
  await shot('create-row')

  // Back on the form on top closes it alone: the note keeps its text, the field stays empty
  await create.click()
  const taskSheet = page.getByRole('dialog', { name: 'New task', exact: true })
  await expect(taskSheet).toBeVisible()
  await expect(page.getByTestId('tasks-name')).toHaveValue(TASK)
  await closeKeyboard(page)
  await back(page)
  await expect(taskSheet).toHaveCount(0)
  await expect(noteSheet).toBeVisible()
  await expect(page.getByTestId('task-notes-title')).toHaveValue(NOTE)
  await expect(field).toHaveText('Choose')

  // again, and this time saved: the form on top has the name, the rest is filled here
  await field.click()
  await picker.getByRole('searchbox').fill(TASK)
  await closeKeyboard(page)
  await picker.getByTestId('picker-create').click()
  await expect(taskSheet).toBeVisible()
  await expect(page.getByTestId('tasks-name')).toHaveValue(TASK)
  await expect(picker).toHaveCount(0) // the picker's sheet closed: the form is over the note
  if (MODE !== 'phone') {
    // a location is required with a server (on the phone there are none)
    await page.getByTestId('tasks-location_id').click()
    await page.getByRole('option', { name: 'Kilima Retail' }).first().click()
  }
  await shot('form-on-top')
  await taskSheet.getByRole('button', { name: 'Save' }).click()
  await expect(taskSheet).toHaveCount(0)

  // the note: the new task picked, what was typed still there
  await expect(noteSheet).toBeVisible()
  await expect(field).toHaveText(TASK)
  await expect(page.getByTestId('task-notes-title')).toHaveValue(NOTE)
  await expect(page.getByTestId('task-notes-body')).toHaveValue('Print new labels for aisle 3')
  await shot('after-pick')
  await noteSheet.getByRole('button', { name: 'Save' }).click()
  await expect(noteSheet).toHaveCount(0)
  await expect(page.getByTestId('task-notes-list')).toContainText(NOTE)

  // the Tasks list has it, reached in the app (no reload); the note shows under the task
  await page.getByRole('navigation', { name: 'Main' }).getByRole('button', { name: 'Tasks' }).click()
  await page.getByTestId('tasks-list').getByText(TASK).click()
  const record = page.getByTestId('record-page')
  await expect(record.getByRole('heading', { level: 2, name: TASK })).toBeVisible()
  await record.getByRole('tab', { name: 'Notes' }).click()
  await expect(record.getByTestId('child-tab-notes')).toContainText(NOTE)

  if (MODE === 'phone') {
    // the phone's data is shared with the other phone-mode specs (phone.spec.ts expects no tasks): the note, then its task
    const uuid = new URL(page.url()).pathname.split('/').pop()
    const left = await page.evaluate(async (taskUuid) => {
      const call = (p: string, method = 'GET') => fetch(`/api/local/${p}`, { method, headers: { Accept: 'application/json' } })
      const listed = (await (await call('TaskNotes/list')).json()).data
      const notes = (listed.data ?? listed) as { uuid: string }[]
      for (const n of notes) await call(`TaskNotes/${n.uuid}/delete`, 'DELETE')
      return (await call(`Tasks/${taskUuid}/delete`, 'DELETE')).ok
    }, uuid)
    expect(left).toBe(true)
  } else {
    if (MODE === 'sync') {
      // the signal is back: the task goes first, then the note that points at it, in one push
      await page.goto(`/${ORG}/sync`)
      for (const m of ['Tasks', 'TaskNotes']) await expect(page.getByTestId(`waiting-${m}`).getByTestId('waiting-count')).toHaveText('1')
      await signal(page)
      await page.reload()
      await syncNow(page)
      await expect(page.getByText('Nothing is waiting. Everything you did is on the server.')).toBeVisible({ timeout: 30_000 })
    }
    const headers = await asOwner(page)
    const task = (await (await page.request.get(`${API}/api/tasks/list`, { headers })).json()).data.data.find((t: { name: string }) => t.name === TASK)
    const note = (await (await page.request.get(`${API}/api/task-notes/list`, { headers })).json()).data.data.find((n: { title: string }) => n.title === NOTE)
    expect(task?.location_id).toBeTruthy()
    expect(note?.task_id).toBe(task.id) // in sync, the uuid the phone linked became the task's id
  }
  expect(problems).toEqual([])
})
