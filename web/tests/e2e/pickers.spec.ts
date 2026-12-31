import { expect, test, type Page } from '@playwright/test'
import { OWNER, OWNER_STATE } from './env'
import { saying } from './said'

/*
 * The pickers in the browser. A phone whose keyboard covers the page without shrinking it (Safari on an iPhone): a picker and its results stay above
 * the keys, however few the search finds. On a desktop nobody would notice it break; on a phone the form can't be filled.
 */
const KEYBOARD = 320

/** The keyboard opens: the visible area gets shorter, the page does not (what Safari reports). */
const openKeyboard = (page: Page) => page.evaluate((kb) => {
  Object.defineProperty(window.visualViewport, 'height', { configurable: true, get: () => window.innerHeight - kb })
  window.visualViewport!.dispatchEvent(new Event('resize'))
}, KEYBOARD)

test.describe('A phone with its keyboard open', () => {
  test.use({ storageState: OWNER_STATE, viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true })

  test('a picker stays above the keyboard while a search leaves one result', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' })
    await page.goto(`/${OWNER.org}/delegations`)
    await page.getByRole('button', { name: 'New delegation' }).first().click()
    await page.getByRole('dialog').getByRole('combobox').nth(1).click()
    const picker = page.getByTestId('api-select-dialog')
    await expect(picker.getByRole('option').first()).toBeVisible()

    await openKeyboard(page)
    await picker.locator('input').first().fill('Rehema')
    await expect(picker.getByRole('option')).toHaveCount(1)
    const top = 844 - KEYBOARD
    await expect.poll(async () => { const b = (await picker.boundingBox())!; return b.y >= 0 && b.y + b.height <= top }).toBe(true)
    const found = (await picker.getByRole('option').boundingBox())!
    expect(found.y + found.height).toBeLessThanOrEqual(top)
  })
})

test.describe('A picker in a form', () => {
  test.use({ storageState: OWNER_STATE })

  test('Escape closes the picker and leaves the form open', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' })
    await page.goto(`/${OWNER.org}/users`)
    await page.getByRole('button', { name: /^Invite/ }).first().click()
    const form = page.getByRole('dialog').first()
    await form.getByRole('textbox').first().fill('Neema Kimaro')
    await form.getByRole('combobox').last().click()
    const picker = page.getByTestId('api-select-dialog')
    await expect(picker.getByPlaceholder(saying('terms.locations'))).toBeVisible() // named after what it lists
    await expect(picker.getByRole('option').first()).toBeVisible()
    await picker.locator('input').first().press('Escape')
    await expect(picker).toBeHidden()
    await page.waitForTimeout(400)
    await expect(form.getByRole('textbox').first()).toHaveValue('Neema Kimaro')
  })

  test('an Owner hands on their approvals: the form names them, and the colleague picked is the one asked', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' })
    await page.goto(`/${OWNER.org}/delegations`)
    await page.getByRole('button', { name: 'New delegation' }).first().click()
    const form = page.getByRole('dialog').first()
    await expect(form.getByRole('combobox').first()).toContainText('Amina') // the Owner, not "Deleted record"
    await form.getByRole('combobox').nth(1).click()
    const picker = page.getByTestId('api-select-dialog')
    await picker.locator('input').first().fill('Rehema')
    await expect(picker.getByRole('option')).toHaveCount(1)
    await picker.getByRole('option').click()
    await expect(form.getByRole('combobox').nth(1)).toContainText('Rehema')
    await form.locator('#dg-r').fill('Annual leave, picked by name')
    const sent = page.waitForResponse((r) => r.url().includes('/approval-delegations/create'))
    await form.locator('button[aria-haspopup="dialog"]:not([role="combobox"])').last().click() // Until
    await page.getByRole('button', { name: 'Today', exact: true }).click()
    await form.getByRole('button', { name: 'Save delegation' }).click()
    expect((await sent).status()).toBeLessThan(300)
    await expect(page.getByText(/Rehema.*Amina/).first()).toBeVisible()
  })
})
