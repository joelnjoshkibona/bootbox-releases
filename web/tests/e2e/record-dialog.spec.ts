import { expect, test, type Locator, type Page } from '@playwright/test'
import { one } from './db'
import { OWNER, OWNER_STATE } from './env'
import { curtainOpen } from './curtain'

/*
 * The record dialog and related links on the real app and API: a related link opens the record's own details page in a record dialog; dialogs
 * stack with a trail, Esc closes the top one only, a reload keeps them (?open=), Open full page goes to the page on the
 * same tab. Editing works in the dialog as on the page: Edit sits in the footer and saves, closing with
 * staged permission changes asks first (Stay / Discard and close / Save and close), and a changed form is kept as a
 * draft. A link to a module with no details page keeps the side sheet. Light at 1280px and dark at 390px are kept
 * as screenshots.
 */
const ORG = OWNER.org
const SHOTS = '../test-results/e2e'

function watch(page: Page): string[] {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(`pageerror: ${e.message}`))
  page.on('console', (m) => {
    if (m.type() === 'error' || m.type() === 'warning') problems.push(`${m.type()}: ${m.text()}`)
  })
  page.on('response', (r) => {
    if (r.url().includes('/api/') && r.status() >= 500) problems.push(`${r.status()} ${r.url()}`)
  })
  return problems
}

const dialogs = (page: Page) => page.locator('[data-testid=app-dialog][data-kind=record]')
const top = (page: Page) => dialogs(page).last()
const openParam = (page: Page) => new URL(page.url()).searchParams.get('open') ?? ''
/** The leave question a page with staged edits asks (its own AppDialog, on top of the record dialog). */
const question = (page: Page) => page.getByRole('dialog', { name: 'Close without saving?' })

const location = (name: string) => one<{ uuid: string; opening_hours: string | null }>(`select uuid, opening_hours from locations where name = '${name}' and deleted_at is null`)!
const orgCopies = (name: string) => Number(one<{ n: number }>(`select count(*) n from roles where name = '${name}' and organization_id is not null and deleted_at is null`)!.n)

test.use({ storageState: OWNER_STATE })

test('a related link opens the record in a dialog: stacking, Esc, reload, Open full page', async ({ page }) => {
  const problems = watch(page)
  const arusha = location('Arusha Branch')
  const root = location('Kilima Retail')

  await page.goto(`/${ORG}/users`)
  const link = page.getByRole('link', { name: 'Open Arusha Branch' }).first()
  await expect(link).toBeVisible({ timeout: 20_000 })
  await expect(link).toHaveAttribute('href', new RegExp(`/${ORG}/locations/${arusha.uuid}$`)) // a real link
  await curtainOpen(page)
  await link.click()

  // the record's own page, on Overview, in an xl record dialog, in the link
  await expect(dialogs(page)).toHaveCount(1)
  await expect(top(page).getByRole('heading', { name: 'Arusha Branch' })).toBeVisible()
  await expect(top(page)).toHaveAttribute('data-size', 'xl')
  await expect(top(page).getByRole('tab', { name: /Overview/ })).toHaveAttribute('aria-selected', 'true')
  expect(openParam(page)).toBe(`locations/${arusha.uuid}/overview`)
  await expect(page).toHaveURL(new RegExp(`/${ORG}/users\\?`)) // still on the page underneath

  // Details, then its parent's link: a second dialog on top, with the trail
  await top(page).getByRole('tab', { name: /Details/ }).click()
  await top(page).getByRole('link', { name: 'Open Kilima Retail' }).click()
  await expect(dialogs(page)).toHaveCount(2)
  await expect(top(page).getByRole('heading', { name: 'Kilima Retail', exact: true })).toBeVisible()
  await expect(top(page).getByTestId('dialog-trail')).toContainText('Arusha Branch · Details')
  expect(openParam(page)).toBe(`locations/${arusha.uuid}/details,locations/${root.uuid}/overview`)

  // clicking outside does nothing; Esc closes the top one only
  await page.mouse.click(5, 5)
  await expect(dialogs(page)).toHaveCount(2)
  await page.keyboard.press('Escape')
  await expect(dialogs(page)).toHaveCount(1)
  await expect(top(page).getByRole('heading', { name: 'Arusha Branch' })).toBeVisible()
  await expect.poll(() => openParam(page)).toBe(`locations/${arusha.uuid}/details`)

  // a reload opens the same dialog on the same tab
  await page.reload()
  await expect(dialogs(page)).toHaveCount(1, { timeout: 20_000 })
  await expect(top(page).getByRole('tab', { name: /Details/ })).toHaveAttribute('aria-selected', 'true')
  await expect(top(page).getByRole('heading', { name: 'Arusha Branch' })).toBeVisible()

  // Open full page: the details page on the same tab, the dialogs gone; Back returns to the list with the dialog
  await top(page).getByTestId('dialog-full-page').click()
  await expect(page).toHaveURL(new RegExp(`/${ORG}/locations/${arusha.uuid}\\?tab=details$`))
  await expect(dialogs(page)).toHaveCount(0)
  await page.goBack()
  await expect(page).toHaveURL(new RegExp(`/${ORG}/users\\?open=`))
  await expect(dialogs(page)).toHaveCount(1, { timeout: 20_000 })

  expect(problems).toEqual([])
})

test('editing a location in its dialog saves; closing a changed form keeps a draft', async ({ page }) => {
  const problems = watch(page)
  const arusha = location('Arusha Branch')

  await page.goto(`/${ORG}/users?open=locations/${arusha.uuid}/overview`)
  await expect(top(page).getByRole('heading', { name: 'Arusha Branch' })).toBeVisible({ timeout: 20_000 })

  // the page's actions are in the footer, on the right; Edit opens the Details form in the dialog
  const actions = top(page).getByTestId('dialog-actions')
  await expect(actions.getByRole('button', { name: 'Edit' })).toBeVisible()
  await actions.getByRole('button', { name: 'Edit' }).click()
  await expect(top(page).getByRole('tab', { name: /Details/ })).toHaveAttribute('aria-selected', 'true')
  const hours = top(page).getByLabel('Opening hours')
  await hours.fill('Mon–Sat 08:00–18:00')
  await top(page).getByRole('button', { name: 'Save changes' }).click()
  await expect(page.getByText('Location saved').first()).toBeVisible()
  await expect(top(page).getByText('Mon–Sat 08:00–18:00')).toBeVisible()
  await expect(dialogs(page)).toHaveCount(1) // saving keeps the dialog
  expect(location('Arusha Branch').opening_hours).toBe('Mon–Sat 08:00–18:00')

  // a changed form, then Close: the dialog closes and the work is kept as a draft. On Details, Edit is the card's
  // own, as on the page.
  await top(page).getByTestId('dialog-body').getByRole('button', { name: 'Edit' }).first().click()
  await top(page).getByLabel('Opening hours').fill('Every day 07:00–20:00')
  await page.setViewportSize({ width: 390, height: 844 })
  await page.emulateMedia({ colorScheme: 'dark' })
  await page.waitForTimeout(400)
  await page.screenshot({ path: `${SHOTS}/record-dialog__edit-phone-dark.png` })
  await top(page).getByTestId('dialog-close').click()
  await expect(dialogs(page)).toHaveCount(0)
  await expect(page.getByText('Kept as a draft').first()).toBeVisible()
  expect(location('Arusha Branch').opening_hours).toBe('Mon–Sat 08:00–18:00') // not saved

  expect(problems).toEqual([])
})

test('closing a dialog with staged permission changes asks first', async ({ page }) => {
  const problems = watch(page)
  const editor = one<{ uuid: string; permissions: string }>(`select uuid, permissions from roles where name = 'Editor' and organization_id is null`)!
  expect(orgCopies('Editor')).toBe(0)

  await page.goto(`/${ORG}/roles?open=roles/${editor.uuid}/perms`)
  await expect(top(page).getByRole('heading', { name: 'Editor' })).toBeVisible({ timeout: 20_000 })
  await expect(top(page).getByRole('tab', { name: /Permissions/ })).toHaveAttribute('aria-selected', 'true')
  const toggle = (d: Locator) => d.getByRole('checkbox', { name: /^Toggle all .+ permissions$/ }).first().click()
  const bar = () => top(page).getByRole('region', { name: 'Unsaved changes' })

  // a staged change: the save bar, as on the page
  await toggle(top(page))
  await expect(bar()).toBeVisible()

  // Close asks; Stay keeps the dialog and the change
  await top(page).getByTestId('dialog-close').click()
  await expect(question(page)).toBeVisible()
  await page.screenshot({ path: `${SHOTS}/record-dialog__close-asks-desktop-light.png` })
  await question(page).getByRole('button', { name: 'Stay' }).click()
  await expect(question(page)).toHaveCount(0)
  await expect(dialogs(page)).toHaveCount(1)
  await expect(bar()).toBeVisible()

  // Esc asks the same; Discard and close closes it and saves nothing
  await top(page).getByRole('heading', { name: 'Editor' }).click() // focus back in the dialog
  await page.keyboard.press('Escape')
  await expect(question(page)).toBeVisible()
  await question(page).getByRole('button', { name: 'Discard and close' }).click()
  await expect(dialogs(page)).toHaveCount(0)
  await expect.poll(() => openParam(page)).toBe('')
  expect(orgCopies('Editor')).toBe(0)

  // Back to the dialog: the save bar saves in place; the role's own copy moves the dialog's link, not the page
  await page.goto(`/${ORG}/roles?open=roles/${editor.uuid}/perms`)
  await expect(top(page).getByRole('heading', { name: 'Editor' })).toBeVisible({ timeout: 20_000 })
  await toggle(top(page))
  await bar().getByRole('button', { name: 'Save changes' }).click()
  await expect(bar()).toHaveCount(0, { timeout: 10_000 })
  await expect.poll(() => orgCopies('Editor')).toBe(1)
  const copy = one<{ uuid: string; permissions: string }>(`select uuid, permissions from roles where name = 'Editor' and organization_id is not null`)!
  await expect.poll(() => openParam(page)).toBe(`roles/${copy.uuid}/perms`)
  await expect(dialogs(page)).toHaveCount(1)
  await expect(page).toHaveURL(new RegExp(`/${ORG}/roles\\?`))

  // a staged change, then Open full page: it asks; Save and close saves and goes to the page on the same tab
  await toggle(top(page))
  await expect(bar()).toBeVisible()
  await top(page).getByTestId('dialog-full-page').click()
  await expect(question(page)).toBeVisible()
  await question(page).getByRole('button', { name: 'Save and close' }).click()
  await expect(page).toHaveURL(new RegExp(`/${ORG}/roles/${copy.uuid}\\?tab=perms$`), { timeout: 10_000 })
  await expect(dialogs(page)).toHaveCount(0)
  await expect.poll(() => one<{ permissions: string }>(`select permissions from roles where uuid = '${copy.uuid}'`)!.permissions).not.toBe(copy.permissions)

  expect(problems).toEqual([])
})

test('a link to a module with no details page keeps the side sheet', async ({ page }) => {
  const problems = watch(page)
  await page.goto('/design')
  await page.getByRole('tab', { name: /Components/ }).click()
  const link = page.getByRole('link', { name: 'Preview Amina Juma' })
  await link.scrollIntoViewIfNeeded({ timeout: 20_000 })
  await expect(link).toHaveAttribute('data-opens', 'sheet')
  await link.click()
  await expect(page.getByRole('dialog', { name: 'Amina Juma' })).toBeVisible()
  await expect(dialogs(page)).toHaveCount(0)
  // the record dialog's own link, beside it, opens a dialog instead
  await page.keyboard.press('Escape')
  await page.getByRole('link', { name: 'Open Arusha Branch' }).click()
  await expect(dialogs(page)).toHaveCount(1)
  expect(problems).toEqual([])
})

test('a module adds a tab to another module\'s page: before History, also in a record dialog', async ({ page }) => {
  const problems = watch(page)
  await page.goto('/design')
  await page.getByRole('tab', { name: /Components/ }).click()
  await page.getByPlaceholder('Search components').fill('Extra tabs')
  const card = page.locator('article', { has: page.getByRole('heading', { name: /Extra tabs/ }) })
  await card.scrollIntoViewIfNeeded({ timeout: 20_000 })
  await expect(card.getByRole('tab')).toHaveText(['Overview', 'Users', 'Stock', 'History'])
  await expect(card.getByTestId('extra-tab-stock')).toContainText('for aru')
  await card.getByRole('tab', { name: 'Users' }).click()
  await expect(card.getByTestId('extra-tab-stock')).toHaveCount(0)
  await card.getByRole('button', { name: /in a dialog/ }).click()
  await expect(dialogs(page)).toHaveCount(1)
  await expect(top(page).getByTestId('extra-tab-stock')).toBeVisible()
  await expect(top(page).getByRole('tab', { name: 'Stock' })).toHaveAttribute('aria-selected', 'true')
  expect(problems).toEqual([])
})

test('a link to a form as a full page draws it once, also after a reload', async ({ page }) => {
  await page.goto(`/${OWNER.org}/form?form=locations.create`)
  const name = page.getByLabel('Name', { exact: false })
  await expect(page.getByTestId('form-savebar')).toBeVisible()
  await expect(page.getByRole('dialog')).toHaveCount(0)
  await page.reload()
  await expect(page.getByTestId('form-savebar')).toBeVisible()
  await page.waitForTimeout(800)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  await expect(name.first()).toBeVisible()
})
