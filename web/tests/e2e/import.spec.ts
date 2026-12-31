import { expect, test } from '@playwright/test'
import { one } from './db'
import { moduleOn, OWNER, OWNER_STATE } from './env'

/*
 * Import on the Users list, on the real app and the real API: the file's columns are matched by their labels, the
 * check finds a row with no way to sign in, the owner skips it, and the run invites the other user at the branch
 * named by its code. Both rows are Admins: a product may leave Editor or Viewer out. The run's page gives the wrong row back.
 */
test.skip(!moduleOn('reports'), 'an import is a run of Reports, which is switched off (MODULE_REPORTS)')
test.use({ storageState: OWNER_STATE })

test('the owner imports users from a file: one invited at the branch, the wrong row given back', async ({ page }) => {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(e.message))
  page.on('response', (r) => r.status() >= 500 && problems.push(`${r.status()} ${r.request().method()} ${new URL(r.url()).pathname}`))
  const stamp = Date.now()
  await page.goto(`/${OWNER.org}/users`)
  await page.getByTestId('list-more').click()
  await page.getByRole('menuitem', { name: 'Import from a file' }).click()
  const dialog = page.getByRole('dialog')
  const csv = `Name,Email,Main role,Location\nZawadi ${stamp},zawadi.${stamp}@kilima.test,Admin,KR-01\nNobody ${stamp},,Admin,KR-01\n`
  await dialog.locator('input[type=file]').first().setInputFiles({ name: `staff ${stamp}.csv`, mimeType: 'text/csv', buffer: Buffer.from(csv) })
  await expect(dialog.getByTestId('import-file')).toContainText('2 rows')
  await dialog.getByTestId('import-next').click()
  await expect(dialog.getByTestId('import-missing')).toHaveCount(0) // every required field found its column by name
  await dialog.getByTestId('import-next').click()
  await expect(dialog.getByTestId('import-all-match')).toBeVisible()
  await dialog.getByTestId('import-next').click()
  await expect(dialog.getByTestId('import-new')).toHaveText('1')
  await expect(dialog.getByTestId('import-wrong')).toContainText('An email or a phone is needed to sign in.')
  await dialog.getByTestId('import-wrong-skip').getByRole('radio').click()
  await dialog.getByTestId('import-start').click()

  await page.getByRole('button', { name: 'Open', exact: true }).click()
  await expect(page.getByTestId('run-bulk')).toContainText('1 imported', { timeout: 30_000 })
  await expect(page.getByTestId('run-download-rows')).toBeVisible()
  const user = one<{ name: string; location: string }>(
    `select u.name, l.name as location from users u join user_locations ul on ul.user_id = u.id join locations l on l.id = ul.location_id where u.email = 'zawadi.${stamp}@kilima.test'`,
  )
  expect(user).toEqual({ name: `Zawadi ${stamp}`, location: 'Arusha Branch' })
  expect(problems).toEqual([])
})
