import { closeKeyboard, expect, nativeText, ON_EMULATOR, pressBack, test } from './phone-test'
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

/*
 * On-the-phone mode, end to end: no server and no sign-in. The app opens on "this phone"; a task is kept on the
 * phone; a backup goes to a file and brings the task back after it was deleted. Needs the generated Tasks phone module.
 */
const HERE = path.dirname(fileURLToPath(import.meta.url))
test.skip(!existsSync(path.resolve(HERE, '../../src/modules/tasks/module.ts')), 'needs the generated Tasks phone module (npm run make:module -- tasks)')

test('the phone keeps its own data, backs it up to a file and restores it', async ({ page }) => {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(e.message))

  await page.goto('/')
  await expect(page.getByTestId('home')).toBeVisible({ timeout: 30_000 })
  await expect(page).toHaveURL(/\/this-phone$/)
  await expect(page.getByTestId('sync-line')).toContainText('All data is on this phone')
  await expect(page.getByTestId('sync-line')).toContainText('No backup yet')

  // the round + in the bottom bar: with one thing to add it goes straight to the form; with more (the example modules add
  // theirs) it asks which first
  await page.getByTestId('add-button').click()
  const which = page.getByRole('dialog', { name: 'Add' }).getByRole('button', { name: 'New task', exact: true }) // the chooser, not the list's own button
  if (await which.waitFor({ timeout: 3_000 }).then(() => true, () => false)) await which.click()
  await expect(page).toHaveURL(/\/this-phone\/tasks$/)
  await page.getByTestId('tasks-name').fill('Water the seedlings')
  await closeKeyboard(page)
  await page.getByRole('button', { name: 'Save' }).click()
  await expect(page.getByTestId('tasks-list').getByText('Water the seedlings')).toBeVisible()

  await page.goto('/this-phone/sync')
  await expect(page.getByRole('heading', { name: 'Data and backups' })).toBeVisible()
  const file = path.join(test.info().outputDir, 'backup.json')
  if (ON_EMULATOR) {
    // in the app the backup goes to Android's share sheet: it opens with the file; Back closes it. The test keeps a copy
    // of the file the app made, to restore from
    const made = page.waitForResponse((r) => r.url().includes('/api/local/backup') && r.request().method() === 'POST')
    await page.getByRole('button', { name: 'Back up now' }).click()
    const answer = await (await made).json()
    const url = String(answer.data?.url ?? answer.url)
    await nativeText('bootbox-backup-')
    await pressBack()
    mkdirSync(path.dirname(file), { recursive: true })
    writeFileSync(file, await page.evaluate(async (u) => (await fetch(u)).text(), url))
  } else {
    const download = page.waitForEvent('download')
    await page.getByRole('button', { name: 'Back up now' }).click()
    await (await download).saveAs(file)
  }
  await expect(page.getByTestId('last-backup')).toHaveText('just now')
  await expect(page.getByTestId('sync-kept')).toContainText('Tasks')

  await page.goto('/this-phone/tasks')
  await page.getByTestId('tasks-list').getByText('Water the seedlings').click()
  await page.getByTestId('record-page').getByRole('button', { name: 'Edit' }).click() // the row opens its page
  await page.getByRole('button', { name: 'Delete' }).click()
  await page.getByRole('alertdialog').getByRole('button', { name: 'Delete' }).click()
  await expect(page.getByText('No tasks yet')).toBeVisible()

  await page.goto('/this-phone/sync')
  // the file's contents, not a path on this computer (the phone cannot open one)
  await page.getByTestId('restore-file').setInputFiles({ name: 'backup.json', mimeType: 'application/json', buffer: readFileSync(file) })
  await page.getByRole('alertdialog').getByRole('button', { name: 'Restore' }).click()
  await expect(page.getByText('Restored 1 record')).toBeVisible()
  await page.goto('/this-phone/tasks')
  await expect(page.getByTestId('tasks-list').getByText('Water the seedlings')).toBeVisible()

  expect(problems).toEqual([])
})
