import { existsSync, readdirSync, readFileSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { expect, test, type Page } from '@playwright/test'
import { OWNER, OWNER_STATE } from './env'

/*
 * The capability fixture, in the browser: for each generated module, in the order they were generated, the list
 * loads, the form opens, one record is created through it (required fields filled by kind, from the module's own
 * generator.json) and its details page opens; then the records are deleted, last first. Any failed request or page
 * error fails the run. Skipped unless tools/examples/check.sh --fixture generated them.
 */
type Column = { name: string; type: string; nullable?: boolean; label?: string; form_label?: string; values?: string[]; length?: number; relatedModule?: string }
type Spec = { module_name: string; label: string; label_column?: string; scope?: string; columns: Column[]; lines?: { item_module: string }; tab_on?: Record<string, { key: string; via: string; tab: string }>; calendar?: { start: string; end?: string } }

const HERE = path.dirname(fileURLToPath(import.meta.url))
const DIR = path.join(HERE, '../../../tools/examples/fixture')
const specs: Spec[] = existsSync(DIR) ? readdirSync(DIR).filter((f) => f.endsWith('.generator.json')).sort().map((f) => JSON.parse(readFileSync(path.join(DIR, f), 'utf8'))) : []
const installed = specs.length > 0 && existsSync(path.join(HERE, '../../src/modules/suite-tickets/module.ts'))

const headline = (s: string) => s.replace(/_id$/, '').split('_').map((w) => w.charAt(0).toUpperCase() + w.slice(1)).join(' ')
// the generator's default label (ColumnTypes::label): the name in sentence case, without _id
const sentence = (s: string) => { const h = headline(s).toLowerCase(); return h.charAt(0).toUpperCase() + h.slice(1) }
const formLabel = (c: Column) => c.form_label ?? c.label ?? sentence(c.name)
const route = (key: string) => key.replace(/([a-z0-9])([A-Z])/g, '$1-$2').toLowerCase()
const plural = (s: Spec) => (s.label.endsWith('y') && !/[aeiou]y$/.test(s.label) ? s.label.slice(0, -1) + 'ies' : s.label + 's')

async function pick(page: Page, name: string, option?: string) {
  await page.getByRole('dialog').getByRole('combobox', { name: new RegExp('^' + name) }).click()
  const opt = option ? page.getByRole('option', { name: option }) : page.getByRole('option')
  await opt.first().click()
}

async function fill(page: Page, spec: Spec, n: number): Promise<string> {
  const d = page.getByRole('dialog')
  const lc = spec.label_column ?? 'name'
  let label = ''
  for (const c of spec.columns) {
    // an optional column a parent's tab hangs on (tab_on.via) is filled too, so the record shows under that parent
    const via = Object.values(spec.tab_on ?? {}).some((t) => t.via === c.name)
    const required = (!c.nullable || via) && !['workflow', 'boolean'].includes(c.type)
    if (!required) continue
    const name = formLabel(c)
    if (c.type === 'string' && c.values?.length) await pick(page, name, headline(c.values[0].toLowerCase())) // a fixed list is a choice
    else if (c.type === 'string') {
      const max = c.length ?? 255
      const value = (c.name === lc ? `Fixture ${n} ${spec.label}` : `F${n}${c.name}`).slice(0, max).padEnd(Math.min(3, max), 'X')
      if (c.name === lc) label = value
      await d.getByLabel(name, { exact: true }).fill(value)
    } else if (c.type === 'text') await d.getByLabel(name, { exact: true }).fill('Fixture text')
    else if (c.type === 'integer') await d.getByLabel(name, { exact: true }).fill('3')
    else if (c.type === 'decimal') await d.getByLabel(name, { exact: true }).fill('12.5')
    else if (c.type === 'enum') await pick(page, name, headline((c.values ?? [''])[0].toLowerCase()))
    else if (c.type === 'date') {
      await d.getByRole('button', { name: new RegExp('^' + name + ':') }).click()
      await page.getByRole('grid').getByRole('button').nth(15).click()
    } else if (c.type === 'foreignId') await pick(page, name)
  }
  if (spec.scope === 'location') await pick(page, 'Location', 'Kilima Retail')
  return label
}

test.describe('the capability fixture', () => {
  test.skip(!installed, 'the fixture is not generated (tools/examples/check.sh --fixture generates it)')
  test.use({ storageState: OWNER_STATE })

  test('every generated module lists, creates, opens and deletes', async ({ page }) => {
    test.setTimeout(240_000)
    await page.emulateMedia({ reducedMotion: 'reduce' })
    const problems: string[] = []
    page.on('pageerror', (e) => problems.push(e.message))
    page.on('response', (r) => r.status() >= 400 && problems.push(`${r.status()} ${r.request().method()} ${new URL(r.url()).pathname}`))
    const made: { spec: Spec; label: string }[] = []

    for (const [i, spec] of specs.entries()) {
      await page.goto(`/${OWNER.org}/${route(spec.module_name)}`)
      await expect(page.getByRole('heading', { name: plural(spec) }).first(), spec.module_name).toBeVisible({ timeout: 20_000 })
      await page.getByRole('button', { name: `New ${spec.label.toLowerCase()}` }).first().click() // the toolbar's: an empty list offers a second one (contract 13)
      const label = await fill(page, spec, i + 1)
      if (spec.lines) {
        // a document is saved with its lines: one, of the item module's record made above
        const item = made.find((m) => m.spec.module_name === spec.lines?.item_module)
        await page.getByRole('dialog').getByRole('button', { name: 'Add a line' }).first().click()
        await page.getByRole('dialog').last().getByRole('combobox', { name: 'Item' }).click()
        await page.getByRole('option', { name: item?.label ?? /./ }).first().click()
        await page.locator('#dl-qty').fill('2')
        if (await page.locator('#dl-price').isVisible()) await page.locator('#dl-price').fill('118')
        await page.getByRole('button', { name: 'Add line' }).click()
      }
      await page.getByRole('dialog').getByRole('button', { name: 'Save', exact: true }).click()
      await expect(page.getByRole('dialog'), `${spec.module_name} saved`).toHaveCount(0)
      await page.getByRole('main').getByText(label).first().click()
      await expect(page, spec.module_name).toHaveURL(new RegExp(`/${route(spec.module_name)}/[0-9a-f-]{36}`))
      await expect(page.getByRole('heading', { name: label }).first()).toBeVisible()
      made.push({ spec, label })
    }

    // a child's tab on its parent's page lists the child record made above (its form picked that parent)
    for (const kid of made.filter((m) => m.spec.tab_on)) {
      for (const [parentKey, tab] of Object.entries(kid.spec.tab_on ?? {})) {
        const parent = made.find((m) => m.spec.module_name === parentKey)
        if (!parent) continue
        await page.goto(`/${OWNER.org}/${route(parentKey)}`)
        await page.getByRole('main').getByText(parent.label).first().click()
        await page.getByRole('tab', { name: tab.tab }).click()
        await expect(page, `${parentKey} ${tab.key}`).toHaveURL(new RegExp(`tab=${tab.key}`))
        await expect(page.getByRole('main').getByText(kid.label).first(), `${kid.spec.module_name} under ${parentKey}`).toBeVisible()
      }
    }

    // a module that names its dates puts the record made above on the calendar; it opens the record
    for (const m of made.filter((x) => x.spec.calendar)) {
      await page.goto(`/${OWNER.org}/calendar?view=month`)
      const onCalendar = page.getByTestId('calendar').getByRole('button', { name: m.label }).first()
      await expect(onCalendar, `${m.spec.module_name} on the calendar`).toBeVisible()
      await onCalendar.click()
      await expect(page.getByRole('dialog').getByRole('heading', { name: m.label }).first()).toBeVisible()
      await page.keyboard.press('Escape')
    }

    for (const { spec, label } of made.reverse()) {
      await page.goto(`/${OWNER.org}/${route(spec.module_name)}`)
      await expect(page.getByRole('main').getByText(label).first()).toBeVisible({ timeout: 20_000 })
      await page.getByRole('button', { name: 'Delete' }).first().click()
      await page.getByRole('dialog').locator('#del-yes').fill('YES')
      await page.getByRole('dialog').getByRole('button', { name: 'Delete' }).click()
      await expect(page.getByRole('dialog'), `${spec.module_name} deleted`).toHaveCount(0)
    }
    expect(problems).toEqual([])
  })
})
