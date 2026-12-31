import { expect, test, type Page } from '@playwright/test'
import { one } from './db'
import { OWNER, OWNER_STATE } from './env'
import { curtainOpen } from './curtain'
import { said } from './said'

/*
 * Create from a picker on the real app and API. Amina adds a warehouse under a zone that isn't there yet: she types the
 * warehouse's name, opens its Parent picker, types "Southern Highlands" and creates it on top. The zone's form has the
 * name filled in and no Open full page, the link still holds the warehouse's form, and its own Parent picker offers no
 * create row. Saved, the zone is the warehouse's Parent, the warehouse keeps its name, and the Locations list behind
 * shows the zone without a Refresh.
 */
const ORG = OWNER.org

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

const located = (name: string) => one<{ id: number; parent_id: number | null }>(`select id, parent_id from locations where name = '${name}' and deleted_at is null`)

test.use({ storageState: OWNER_STATE })

test('a parent the picker lacks is created on top and picked, the warehouse keeps its name, and the list shows it', async ({ page }) => {
  const problems = watch(page)
  await page.emulateMedia({ reducedMotion: 'reduce' })
  await page.goto(`/${ORG}/locations`)
  await curtainOpen(page)
  await page.getByRole('button', { name: said('locations.new.title') }).first().click()

  const forms = page.locator('[data-testid=app-dialog][data-kind=form]')
  const warehouse = forms.first()
  await warehouse.getByPlaceholder('Dodoma Branch').fill('Iringa Warehouse')
  await warehouse.getByPlaceholder('DOD-01').fill('IRW-01')
  await expect.poll(() => new URL(page.url()).searchParams.get('form')).toBe('locations.create')
  const link = page.url()

  // the Parent picker: what she typed, and the row at its foot that creates it
  await warehouse.getByRole('combobox', { name: 'Parent' }).click()
  const picker = page.getByTestId('api-select-dialog')
  await picker.locator('input').first().fill('Southern Highlands')
  const row = picker.getByTestId('picker-create')
  await expect(row).toHaveText('Create "Southern Highlands"')
  await row.click()

  // the zone's form on top: the name filled, out of the link, no Open full page
  await expect(forms).toHaveCount(2)
  const zone = forms.last()
  await expect(zone.getByPlaceholder('Dodoma Branch')).toHaveValue('Southern Highlands')
  await expect(zone.getByTestId('dialog-full-page')).toHaveCount(0)
  expect(page.url()).toBe(link)
  await zone.getByPlaceholder('DOD-01').fill('SHZ-01')

  // one level deep: its own Parent picker offers no create row
  await zone.getByRole('combobox', { name: 'Parent' }).click()
  await picker.locator('input').first().fill('Kilima')
  await expect(picker.getByRole('option', { name: /Kilima Retail/ })).toBeVisible()
  await expect(picker.getByTestId('picker-create')).toHaveCount(0)
  await picker.getByRole('option', { name: /Kilima Retail/ }).click()
  await zone.getByRole('button', { name: said('locations.new.submit') }).click()

  // picked in the field that asked; the warehouse as she typed it; the list behind has the zone
  await expect(forms).toHaveCount(1)
  await expect(warehouse.getByRole('combobox', { name: 'Parent' })).toContainText('Southern Highlands')
  await expect(warehouse.getByPlaceholder('Dodoma Branch')).toHaveValue('Iringa Warehouse')
  await expect(warehouse.getByPlaceholder('DOD-01')).toHaveValue('IRW-01')
  await expect(page.locator('main')).toContainText('Southern Highlands')
  const made = located('Southern Highlands')!
  expect(made.parent_id).toBe(located('Kilima Retail')!.id)

  // the warehouse is made under the new zone
  await warehouse.getByRole('button', { name: said('locations.new.submit') }).click()
  await expect(forms).toHaveCount(0)
  await expect.poll(() => located('Iringa Warehouse')?.parent_id).toBe(made.id)
  expect(problems).toEqual([])
})
