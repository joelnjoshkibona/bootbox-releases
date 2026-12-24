import { expect, type Page } from '@playwright/test'

/** Waits for the page curtain to have opened (back to idle), instead of a fixed sleep: before a picture or a click. */
export async function curtainOpen(page: Page) {
  await expect(page.locator('.curtain')).toHaveAttribute('data-state', 'idle', { timeout: 10_000 })
}
