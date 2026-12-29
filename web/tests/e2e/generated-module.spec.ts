import { expect, test } from '@playwright/test'
import { GENERATED_TASKS, OWNER, OWNER_STATE } from './env'

/*
 * The module generators, proven in the browser. CI makes a Tasks module with `php artisan bootbox:module Tasks` and
 * `npm run make:module -- tasks`, then runs this: the module shows in the sidebar, lists, creates through its form
 * (with a draft), opens its details page and deletes. Skipped unless E2E_GENERATED_TASKS=1 says so.
 */
test.describe('a generated module', () => {
  test.skip(!GENERATED_TASKS, 'no generated Tasks module (CI makes one and sets E2E_GENERATED_TASKS=1)')
  test.use({ storageState: OWNER_STATE })

  test('shows in the sidebar, creates, lists and deletes', async ({ page }) => {
    const problems: string[] = []
    page.on('pageerror', (e) => problems.push(e.message))
    await page.goto(`/${OWNER.org}/tasks`)
    await expect(page.getByRole('heading', { name: 'Tasks' }).first()).toBeVisible({ timeout: 20_000 })
    await expect(page.getByRole('complementary', { name: 'Main navigation' }).getByText('Tasks', { exact: true })).toBeVisible()

    // an empty list nothing narrows offers its first record twice: the toolbar's New and the empty state's (contract 13)
    await expect(page.getByRole('button', { name: 'New task' })).toHaveCount(2)
    await page.getByRole('button', { name: 'New task' }).first().click()
    await page.getByRole('dialog').getByLabel('Name', { exact: true }).fill('Paint the shop front')
    await page.getByLabel('Description').fill('Blue, like the logo')
    await page.getByRole('dialog').getByRole('button', { name: 'Save', exact: true }).click()
    // the row's name is its link: the "Saved" toast names the record too
    const row = page.getByRole('main').getByRole('link', { name: 'Paint the shop front', exact: true })
    await expect(row).toBeVisible()

    // A row opens the record's details page: Overview, then History from the activity route
    await row.click()
    await expect(page).toHaveURL(/\/tasks\/[0-9a-f-]{36}/)
    await expect(page.getByText('Blue, like the logo')).toBeVisible()
    await page.getByRole('tab', { name: 'History' }).click()
    await expect(page).toHaveURL(/tab=history/)
    // History names who did it and what (BaseActivityListService's shape), not "System"
    await expect(page.getByText('created this record')).toBeVisible()
    await expect(page.getByText('Amina Juma').first()).toBeVisible()
    await page.goto(`/${OWNER.org}/tasks`)
    await expect(row).toBeVisible()

    // Delete goes through the gate: the dialog runs the delete check and deletes once YES is typed
    await page.getByRole('button', { name: 'Delete' }).first().click()
    const dialog = page.getByRole('dialog')
    await dialog.locator('#del-yes').fill('YES')
    await dialog.getByRole('button', { name: 'Delete' }).click()
    // The list is empty; the "Deleted" toast still names the record, so assert on the list, not the text
    await expect(page.getByText('No tasks yet')).toBeVisible()
    expect(problems).toEqual([])
  })
})
