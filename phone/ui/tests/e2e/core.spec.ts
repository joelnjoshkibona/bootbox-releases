import { expect, ON_EMULATOR, test, type Page } from './phone-test'

/*
 * The phone's core on the real API: sign in with the emailed code (123456 locally), pick the organization, land on Home,
 * open Notifications and Profile — no error on the way.
 */
async function signIn(page: Page, username: string) {
  await page.goto('/login')
  await page.getByLabel('Email, phone or username').fill(username)
  await page.getByLabel('Password', { exact: true }).fill('password')
  await page.getByRole('button', { name: /^Sign in$/ }).click()
  await page.getByRole('heading', { name: 'Two-step verification' }).waitFor({ timeout: 20_000 })
  await page.getByRole('textbox', { name: 'Two-step verification 1' }).click()
  await page.keyboard.type('123456')
}

test('a user signs in on the phone and finds home, notifications and profile', async ({ page }) => {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(e.message))
  page.on('response', (r) => {
    if (r.url().includes('/api/') && r.status() >= 500) problems.push(`${r.status()} ${r.url()}`)
  })

  await signIn(page, 'rehema.m')
  await page.waitForURL(/\/(kilima-retail|orgs)/, { timeout: 30_000 })
  if (page.url().includes('/orgs')) await page.getByText('Kilima Retail').first().click()
  await expect(page.getByTestId('home')).toBeVisible({ timeout: 20_000 })
  await expect(page.getByText(/Good (morning|afternoon|evening), Rehema/)).toBeVisible()

  await page.goto('/kilima-retail/notifications')
  await expect(page.getByRole('heading').first()).toBeVisible()
  await page.getByRole('button', { name: 'All', exact: true }).or(page.getByRole('tab', { name: 'All', exact: true })).first().click()
  await page.waitForLoadState('networkidle')
  await expect(page.getByText('Could not load.')).toHaveCount(0) // the list itself, not only its heading
  await page.goto('/kilima-retail/profile')
  await expect(page.getByText('Rehema Mrema').first()).toBeVisible()

  // B4: the app log, kept on the phone: its start line, filters with counts, and Clear
  await page.getByTestId('app-log-row').click()
  const log = page.getByTestId('app-log')
  await expect(log.getByTestId('log-counts')).toContainText('errors', { timeout: 20_000 })
  await expect(log.getByTestId('log-line').filter({ hasText: 'interface' }).first()).toBeVisible() // once per start of the interface
  await log.getByTestId('log-area-app').click()
  await expect(log.getByTestId('log-line').first()).toContainText('app')
  await log.getByTestId('log-level-E').click()
  await expect(log.getByTestId('log-empty')).toContainText('Nothing matches')
  await log.getByTestId('log-level-E').click()
  await page.getByTestId('log-clear').click()
  await page.getByText('The log on this phone is deleted').locator('xpath=ancestor::div[contains(@class,"z-[80]")]').getByRole('button', { name: 'Clear', exact: true }).click()
  await expect(log.getByTestId('log-counts')).toContainText('1 entry, 0 errors') // only the line saying it was cleared
  await expect(log.getByTestId('log-line')).toContainText('log cleared by the user')
  // B5: Background health: in the app, the phone's own answers; in a browser it says it is for the app
  await page.goto('/kilima-retail/background-health')
  if (ON_EMULATOR) await expect(page.getByTestId('health-check')).toBeVisible({ timeout: 20_000 }) // the phone answered (Bootbox runs nothing in the background)
  else await expect(page.getByTestId('health-browser')).toContainText('phone app', { timeout: 20_000 })
  // the software in the app, each with its own license text
  await page.goto('/kilima-retail/licenses')
  await page.getByTestId('licenses').getByRole('button', { name: /^pinia / }).click()
  await expect(page.getByTestId('license-text')).toContainText('Eduardo San Martin Morote')
  expect(problems).toEqual([])
})
