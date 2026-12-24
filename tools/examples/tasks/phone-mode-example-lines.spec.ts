import { closeKeyboard, expect, tap, test } from './phone-test'
import { existsSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

/*
 * The example modules with no server (on-the-phone mode): a task and a note under it on its Notes tab; a product, and
 * a quote whose lines come from it, its totals worked out on the phone. Copied in by tools/examples/check.sh, run in phone
 * mode; it leaves nothing behind (the phone's data is shared with the other phone-mode specs).
 */
const HERE = path.dirname(fileURLToPath(import.meta.url))
test.skip(!existsSync(path.resolve(HERE, '../../src/modules/quotes/module.ts')), 'needs the example phone modules (tools/examples/check.sh)')

test('on the phone: links between its own records, a child tab and a document with lines', async ({ page }) => {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(e.message))

  await page.goto('/this-phone/tasks')
  await page.getByRole('button', { name: 'New task' }).click()
  await page.getByTestId('tasks-name').fill('Fix the gate')
  await tap(page.getByRole('button', { name: 'Save' })) // a finger: the keyboard may be up
  await page.getByTestId('tasks-list').getByText('Fix the gate').click()
  const task = page.getByTestId('record-page')
  await task.getByRole('tab', { name: 'Notes' }).click()
  await task.getByRole('button', { name: 'Add' }).click()
  await page.getByTestId('task-notes-title').fill('Hinges are rusty')
  await tap(page.getByRole('button', { name: 'Save' })) // a finger: the keyboard may be up
  await expect(task.getByTestId('child-tab-notes')).toContainText('Hinges are rusty') // linked by the task's uuid

  await page.goto('/this-phone/products')
  await page.getByRole('button', { name: 'New product' }).click()
  await page.getByTestId('products-name').fill('Masala tea')
  await page.getByTestId('products-price').fill('1000')
  await tap(page.getByRole('button', { name: 'Save' })) // a finger: the keyboard may be up
  await page.goto('/this-phone/quotes')
  await page.getByRole('button', { name: 'New quote' }).click()
  await page.getByTestId('quotes-customer').fill('Walk-in')
  await closeKeyboard(page)
  await page.getByTestId('lines-field').getByRole('button', { name: 'Add lines' }).click()
  await page.getByRole('button', { name: /Masala tea/ }).first().click()
  await page.getByRole('textbox', { name: 'Quantity' }).fill('2')
  await tap(page.getByRole('button', { name: /^Add · / })) // a finger: the keyboard is up
  await page.getByRole('button', { name: 'Done' }).click()
  await tap(page.getByRole('button', { name: 'Save' })) // a finger: the keyboard may be up
  await page.getByTestId('quotes-list').getByText('Walk-in').first().click()
  await expect(page.getByTestId('lines-card')).toContainText('Masala tea')
  await expect(page.getByTestId('lines-total')).toHaveText('2,360')

  // leave nothing behind
  for (const [list, name] of [['quotes', 'Walk-in'], ['products', 'Masala tea'], ['tasks', 'Fix the gate']] as const) {
    await page.goto(`/this-phone/${list}`)
    await page.getByTestId(`${list}-list`).getByText(name).first().click()
    await page.getByTestId('record-page').getByRole('button', { name: 'Edit' }).click()
    await page.getByRole('button', { name: 'Delete' }).click()
    await page.getByRole('alertdialog').getByRole('button', { name: 'Delete' }).click()
    await expect(page.getByTestId(`${list}-list`).getByText(name)).toHaveCount(0)
  }
  expect(problems).toEqual([])
})
