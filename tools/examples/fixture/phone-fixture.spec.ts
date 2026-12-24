import { existsSync, readdirSync, readFileSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { expect, tap, test, type Page } from './phone-test'
import { totp } from '../../../../web/tests/e2e/totp'

/*
 * The capability fixture on the phone: each module that opts in (phone: true) opens on the phone and takes a
 * record through its form sheet, required fields filled by kind from its generator.json, picked from the phone's own
 * sheets; a document's lines from its item catalog, and a child on its parent's tab. Skipped unless
 * tools/examples/check.sh --fixture generated them.
 */
type Column = { name: string; type: string; nullable?: boolean; length?: number; relatedModule?: string }
type Spec = { module_name: string; label: string; label_column?: string; scope?: string; phone?: boolean; columns: Column[]; lines?: object; tab_on?: Record<string, { tab: string; via?: string }> }
const HERE = path.dirname(fileURLToPath(import.meta.url))
const DIR = path.join(HERE, '../../../../tools/examples/fixture')
const specs: Spec[] = existsSync(DIR) ? readdirSync(DIR).filter((f) => f.endsWith('.generator.json')).sort().map((f) => JSON.parse(readFileSync(path.join(DIR, f), 'utf8'))).filter((s) => s.phone) : []
const route = (key: string) => key.replace(/([a-z0-9])([A-Z])/g, '$1-$2').toLowerCase()
const installed = specs.length > 0 && specs.every((s) => existsSync(path.join(HERE, `../../src/modules/${route(s.module_name)}/module.ts`)))
const ORG = 'kilima-retail'

async function signInOwner(page: Page) {
  await page.goto('/login')
  await page.getByLabel('Email, phone or username').fill('amina.j')
  await page.getByLabel('Password', { exact: true }).fill('password')
  await page.getByRole('button', { name: /^Sign in$/ }).click()
  await page.getByRole('heading', { name: 'Two-step verification' }).waitFor({ timeout: 30_000 })
  for (let attempt = 0; attempt < 3; attempt++) {
    const answer = page.waitForResponse((r) => r.url().endsWith('/auth/otp/confirm') && r.request().method() === 'POST')
    await page.getByRole('textbox', { name: 'Two-step verification 1' }).click()
    await page.keyboard.type(totp())
    if ((await answer).ok()) break
    await page.waitForTimeout(30_000 - (Date.now() % 30_000) + 1000)
    await page.getByRole('textbox', { name: 'Two-step verification 1' }).fill('')
  }
  await page.waitForURL(new RegExp(`/(${ORG}|orgs)`), { timeout: 30_000 })
  if (page.url().includes('/orgs')) await page.getByText('Kilima Retail').first().click()
  await expect(page.getByTestId('home')).toBeVisible({ timeout: 30_000 })
}

test.skip(!installed, 'the phone fixture is not generated (tools/examples/check.sh --fixture generates it)')

test('every phone module of the fixture lists and takes a record', async ({ page }) => {
  test.setTimeout(240_000)
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(e.message))
  page.on('response', (r) => r.url().includes('/api/') && r.status() >= 500 && problems.push(`${r.status()} ${r.url()}`))
  await signInOwner(page)

  for (const [n, spec] of specs.entries()) {
    const k = route(spec.module_name)
    const lc = spec.label_column ?? 'name'
    await page.goto(`/${ORG}/${k}`)
    await page.getByRole('button', { name: `New ${spec.label.toLowerCase()}` }).click()
    let label = ''
    const picked: Record<string, string> = {}
    for (const c of spec.columns) {
      // an optional column a parent's tab hangs on (tab_on.via) is filled too, so the record shows under that parent (as on the web)
      const via = Object.values(spec.tab_on ?? {}).some((t) => t.via === c.name)
      if ((c.nullable && !via) || ['workflow', 'boolean'].includes(c.type)) continue
      const field = page.getByTestId(`${k}-${c.name}`)
      if (c.type === 'string') {
        const max = c.length ?? 255
        const value = (c.name === lc ? `Phone ${n + 1} ${spec.label}` : `P${n}${c.name}`).slice(0, max).padEnd(Math.min(3, max), 'X')
        if (c.name === lc) label = value
        await field.fill(value)
      } else if (c.type === 'text') await field.fill('Phone text')
      else if (c.type === 'integer' || c.type === 'decimal') await field.fill('3')
      else if (c.type === 'enum' || c.type === 'foreignId') {
        await tap(field) // a finger: the keyboard may be up from the field before
        const option = page.getByRole('option').first()
        picked[c.name] = ((await option.textContent()) ?? '').trim()
        await option.click()
      } else if (c.type === 'date') {
        // the keyboard from the field before is closed first: the form's sheet sits on the bottom, so the field moves
        // down as the keyboard goes, and a tap measured before that lands where it was (it failed twice in a release check)
        await page.evaluate(() => (document.activeElement as HTMLElement | null)?.blur())
        const sheet = page.getByTestId('date-sheet')
        for (let i = 0; i < 3 && !(await sheet.isVisible()); i++) {
          await tap(field)
          await sheet.waitFor({ state: 'visible', timeout: 3_000 }).catch(() => undefined)
        }
        await sheet.locator('[data-date]').nth(14).click()
      }
    }
    if (spec.scope === 'location') {
      await tap(page.getByTestId(`${k}-location_id`))
      await page.getByRole('option', { name: 'Kilima Retail' }).first().click()
    }
    if (spec.lines) {
      // a line from the item catalog (the phone's copy of the item module)
      await tap(page.getByTestId('lines-field').getByRole('button', { name: 'Add lines' }))
      await page.getByTestId('catalog-item').first().click()
      await page.getByRole('textbox', { name: 'Quantity' }).fill('2')
      // an item without a price of its own takes the line's (as the web fixture types one)
      if (await page.getByTestId('line-price').isVisible()) await page.getByTestId('line-price').fill('118')
      await tap(page.getByRole('button', { name: /^Add( · |$)/ }))
      await page.getByRole('button', { name: 'Done' }).click()
      await expect(page.getByTestId('lines-field')).toContainText('1 line · 2 units')
    }
    await tap(page.getByRole('button', { name: 'Save' }))
    await expect(page.getByTestId(`${k}-list`).getByText(label), spec.module_name).toBeVisible()
    for (const [parent, tab] of Object.entries(spec.tab_on ?? {})) {
      // on the parent's page, its tab lists the child just made
      const via = spec.columns.find((c) => c.relatedModule === parent)!.name
      await page.goto(`/${ORG}/${route(parent)}`)
      await page.getByTestId(`${route(parent)}-list`).getByText(picked[via]).first().click()
      await page.getByTestId('record-page').getByRole('tab', { name: tab.tab }).click()
      await expect(page.getByTestId('record-page').getByText(label), `${spec.module_name} on ${parent}`).toBeVisible()
    }
  }
  expect(problems).toEqual([])
})
