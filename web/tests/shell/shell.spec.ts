import { expect, test } from '@playwright/test'

/*
 * the shell stands alone. With no server answering (a web app for another server, which may be away), the app
 * starts to its Sign in screen without a page error. Run by tests/shell/playwright.config.ts (npm run test:shell).
 */
test('the app starts to its Sign in screen with no server of its own', async ({ page }) => {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(e.message))
  await page.goto('/')
  await expect(page.getByRole('button', { name: /^Sign in$/ })).toBeVisible({ timeout: 30_000 })
  expect(problems).toEqual([])
})
