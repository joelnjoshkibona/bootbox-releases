import { expect, test } from '@playwright/test'
import { curtainOpen } from './curtain'
import { one } from './db'
import { API_ORIGIN, OWNER, OWNER_STATE } from './env'
import { said, saying } from './said'

/*
 * A user's record page on the real app and API: a row of the Users list opens it; the Overview shows the profile and
 * access, the Locations tab the user's locations with the role at each, and History the user's changes.
 */
test.use({ storageState: OWNER_STATE })

test('a Users row opens the user’s record page: Overview, Locations, History', async ({ page }) => {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(e.message))
  page.on('response', (r) => r.url().includes('/api/') && r.status() >= 500 && problems.push(`${r.status()} ${r.url()}`))
  const rehema = one<{ uuid: string }>(`select uuid from users where username = 'rehema.m'`)!

  await page.setViewportSize({ width: 1280, height: 900 })
  await page.goto(`/${OWNER.org}/users`)
  await curtainOpen(page)
  // the name opens the row: the row's middle may be its location's link, which opens the location instead
  await page.getByRole('main').getByRole('link', { name: 'Rehema Mrema', exact: true }).click()

  await expect(page).toHaveURL(new RegExp(`/${OWNER.org}/users/${rehema.uuid}`))
  await expect(page.getByRole('heading', { name: 'Rehema Mrema' }).first()).toBeVisible()
  const overview = page.getByTestId('user-overview')
  await expect(overview.locator('[data-section=profile]')).toContainText('rehema.mrema@kilimaretail.example')
  await expect(overview.locator('[data-section=access]')).toContainText('Viewer')

  await page.getByRole('tab', { name: saying('terms.locations') }).click()
  await expect(page.getByTestId('user-locations')).toContainText('Arusha Branch')
  await expect(page.getByTestId('user-locations')).toContainText('Primary')

  await page.getByRole('tab', { name: /History/ }).click()
  await expect(page.getByRole('tab', { name: /History/ })).toHaveAttribute('aria-selected', 'true')
  expect(problems).toEqual([])
})

test.describe('Removing a user', () => {
  test.use({ storageState: OWNER_STATE })

  test('from their page: they lose their access here, and their account stays', async ({ page }) => {
    await page.goto(`/${OWNER.org}/users`)
    const token = await page.evaluate(() => localStorage.getItem('bootbox.token'))
    const branch = one<{ uuid: string }>("select uuid from locations where name = 'Arusha Branch'")!
    const email = 'leaving@kilimaretail.example'
    const invited = await page.request.post(`${API_ORIGIN}/api/users/invite`, { headers: { Authorization: `Bearer ${token}`, 'X-Organization': OWNER.org, Accept: 'application/json' }, data: { contact: email, main_role: 'viewer', locations: [branch.uuid] } })
    expect(invited.ok(), await invited.text()).toBe(true)
    const user = one<{ id: number; uuid: string }>(`select id, uuid from users where email = '${email}'`)!

    await page.goto(`/${OWNER.org}/users/${user.uuid}`)
    await page.getByRole('button', { name: 'More actions' }).click()
    await page.getByRole('menuitem', { name: said('users.remove.menu') }).click()
    const dialog = page.getByRole('dialog')
    await expect(dialog.getByRole('button', { name: 'Remove', exact: true })).toBeDisabled()
    await dialog.getByRole('textbox').fill('YES')
    await dialog.getByRole('button', { name: 'Remove', exact: true }).click()
    await page.waitForURL(`**/${OWNER.org}/users`)
    expect(one<{ n: number }>(`select count(*) n from user_locations where user_id = ${user.id} and deleted_at is null`)!.n).toBe(0)
    expect(one<{ n: number }>(`select count(*) n from users where id = ${user.id} and deleted_at is null`)!.n).toBe(1)
  })
})
