import { closeKeyboard, expect, test } from './phone-test'
import { existsSync, readFileSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

/*
 * The example Tasks with no server (on-the-phone mode): a task's page offers Close, which declares the status it
 * moves to, so it is done on the phone; Reassign asks for a user the phone does not have. Copied in by
 * tools/examples/check.sh and run in phone mode.
 */
const HERE = path.dirname(fileURLToPath(import.meta.url))
const MODULE = path.resolve(HERE, '../../src/modules/tasks/module.ts')
test.skip(!existsSync(MODULE) || !readFileSync(MODULE, 'utf8').includes('reassign'), 'needs the example Tasks phone module (tools/examples/check.sh)')

test('on the phone, an action that declares its status is done here', async ({ page }) => {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(e.message))
  await page.goto('/this-phone/tasks')
  await page.getByRole('button', { name: 'New task' }).click()
  await page.getByTestId('tasks-name').fill('Sweep the yard')
  await closeKeyboard(page)
  await page.getByRole('button', { name: 'Save' }).click()
  await page.getByTestId('tasks-list').getByText('Sweep the yard').click()

  const record = page.getByTestId('record-page')
  await record.getByRole('button', { name: 'Close' }).click()
  await page.getByRole('alertdialog').getByRole('button', { name: 'Close' }).click() // it asks first (confirm)
  await expect(record.getByTestId('record-status')).toHaveText('Done')
  await page.goto('/this-phone/tasks')
  await expect(page.getByTestId('tasks-list').getByRole('button').filter({ hasText: 'Sweep the yard' })).toContainText('Done')

  // the phone's data is shared with the other phone-mode specs: leave none behind (phone.spec.ts expects an empty list)
  // Done is locked: neither edited nor deleted
  await page.getByTestId('tasks-list').getByText('Sweep the yard').click()
  await expect(page.getByTestId('record-page').getByRole('button', { name: 'Edit' })).toHaveCount(0)
  await expect(page.getByTestId('record-page').locator('[data-action="delete"]')).toHaveCount(0)
  // the phone's data is shared with the other phone-mode specs: the test removes its record through the phone's store
  const uuid = new URL(page.url()).pathname.split('/').pop()
  expect(await page.evaluate(async (id) => (await fetch(`/api/local/Tasks/${id}/delete`, { method: 'DELETE', headers: { Accept: 'application/json' } })).ok, uuid)).toBe(true)
  await page.goto('/this-phone/tasks')
  await expect(page.getByTestId('tasks-list').getByText('Sweep the yard')).toHaveCount(0)
  expect(problems).toEqual([])
})
