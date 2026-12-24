import { expect, test } from '@playwright/test'

/*
 * the shell stands alone. With no server answering (a phone-only product's server is another one, and may be
 * away), the app starts to its first screen without a page error: Sign in when connected, Home when its data is on the
 * phone. Run by playwright.phone.config.ts.
 */
test('the app starts to its first screen with no server of its own', async ({ page }) => {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(e.message))
  await page.goto('/')
  if ((process.env.E2E_DATA_MODE ?? 'connected') === 'phone') {
    await expect(page.getByTestId('home')).toBeVisible({ timeout: 30_000 })
  } else {
    await expect(page.getByRole('button', { name: /^Sign in$/ })).toBeVisible({ timeout: 30_000 })
  }
  expect(problems).toEqual([])
})

test('an address the app does not know opens its first screen', async ({ page }) => {
  test.skip((process.env.E2E_DATA_MODE ?? 'connected') !== 'phone', 'on the phone only: a connected app opens Sign in')
  await page.goto('/another-shop/tasks')
  await expect(page.getByTestId('home')).toBeVisible({ timeout: 30_000 })
  await expect(page).toHaveURL(/\/this-phone$/)
})

test('a sheet takes the focus, keeps Tab inside and gives the focus back', async ({ page }) => {
  test.skip((process.env.E2E_DATA_MODE ?? 'connected') !== 'phone', 'on the phone only: a connected app needs a sign-in to reach a sheet')
  await page.goto('/this-phone/profile')
  const row = page.getByRole('button', { name: /^Language/ })
  await row.focus()
  await page.keyboard.press('Enter')
  const sheet = page.getByRole('dialog', { name: 'Language' })
  await expect(sheet).toBeFocused()
  const close = sheet.getByRole('button', { name: 'Close' })
  await page.keyboard.press('Tab')
  await expect(close).toBeFocused()
  await page.keyboard.press('Shift+Tab')
  await expect(sheet.getByRole('radio', { name: 'Kiswahili' })).toBeFocused()
  await page.keyboard.press('Tab')
  await expect(close).toBeFocused()
  await page.keyboard.press('Escape')
  await expect(row).toBeFocused()
})
