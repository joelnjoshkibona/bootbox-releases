import { existsSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { expect, test, type Page } from '@playwright/test'
import { OWNER, OWNER_STATE } from './env'

/*
 * The example Quotes module, in the browser: a quote and its lines in one form and one save, the line's price
 * from its product, the server's number and totals, the lines read-only on the Overview and the Lines tab, and locked
 * once the quote is sent. Skipped unless tools/examples/check.sh installed the example modules.
 */
const HERE = path.dirname(fileURLToPath(import.meta.url))
const installed = existsSync(path.join(HERE, '../../src/modules/quotes/pages/QuotesDetailPage.vue')) && existsSync(path.join(HERE, '../../src/modules/products/module.ts'))
const pick = async (page: Page, combobox: string, option: string | RegExp) => {
  await page.getByRole('dialog').last().getByRole('combobox', { name: combobox }).click()
  await page.getByRole('option', { name: option }).first().click()
}

test.describe('the example Quotes module', () => {
  test.skip(!installed, 'the example Quotes module is not installed (tools/examples/check.sh installs it)')
  test.use({ storageState: OWNER_STATE })

  test('a quote and its lines: one form, one save, locked once sent', async ({ page }) => {
    const problems: string[] = []
    page.on('pageerror', (e) => problems.push(e.message))
    page.on('response', (r) => r.status() >= 500 && problems.push(`${r.status()} ${r.request().method()} ${new URL(r.url()).pathname}`))

    await page.goto(`/${OWNER.org}/products`)
    for (const [name, price] of [['Green tea', '1000'], ['Rice 5kg', '2500']]) {
      await page.getByRole('button', { name: 'New product' }).first().click()
      await page.getByRole('dialog').getByLabel('Name', { exact: true }).fill(name)
      await page.getByRole('dialog').getByLabel('Price', { exact: true }).fill(price)
      await page.getByRole('dialog').getByRole('button', { name: 'Save', exact: true }).click()
      await expect(page.getByRole('dialog')).toHaveCount(0)
    }

    await page.goto(`/${OWNER.org}/quotes`)
    await page.getByRole('button', { name: 'New quote' }).first().click()
    const form = page.getByRole('dialog')
    await form.getByLabel('Customer', { exact: true }).fill('Amina Juma')
    for (const [item, qty] of [['Green tea', '2'], ['Rice 5kg', '1']]) {
      await form.getByRole('button', { name: 'Add a line' }).first().click()
      await pick(page, 'Item', item)
      await expect(page.locator('#dl-price')).toHaveValue(item === 'Green tea' ? '1,000' : '2,500') // its price, from the product
      await page.locator('#dl-qty').fill(qty)
      await page.getByRole('button', { name: 'Add line' }).click()
    }
    await expect(form.locator('[data-line]')).toHaveCount(2)
    await form.getByRole('button', { name: 'Save', exact: true }).click()
    await expect(page.getByRole('dialog')).toHaveCount(0)

    // the server's number and totals: 2 × 1000 + 1 × 2500 = 4500, VAT 18% = 810, total 5310
    await page.getByRole('main').getByText('Amina Juma').click()
    await expect(page).toHaveURL(/\/quotes\/[0-9a-f-]{36}/)
    await expect(page.getByText(/^QT-\d{4}-\d{4}$/).first()).toBeVisible()
    await expect(page.getByText('5,310').first()).toBeVisible()
    await page.getByRole('tab', { name: 'Lines' }).click()
    await expect(page).toHaveURL(/tab=lines/)
    await expect(page.getByText('Rice 5kg').first()).toBeVisible()
    await expect(page.getByRole('button', { name: 'Add a line' })).toHaveCount(0)

    // sent: its lines are shown, not changed
    await page.getByRole('button', { name: 'Edit' }).click()
    await expect(page.getByRole('dialog').locator('[data-line]')).toHaveCount(2)
    await pick(page, 'Status', 'Sent')
    await page.getByRole('dialog').getByRole('button', { name: 'Save', exact: true }).click()
    await expect(page.getByRole('dialog')).toHaveCount(0)
    await page.getByRole('button', { name: 'Edit' }).click()
    await expect(page.getByText('Past Draft: its lines are shown, not changed.')).toBeVisible()
    await expect(page.getByRole('dialog').getByRole('button', { name: 'Add a line' })).toHaveCount(0)
    expect(problems).toEqual([])
  })
})
