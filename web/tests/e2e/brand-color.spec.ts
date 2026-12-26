import { expect, test, type Page } from '@playwright/test'
import { one } from './db'
import { OWNER, OWNER_STATE } from './env'
import { curtainOpen } from './curtain'

/*
 * Any brand color, contrast enforced, on the real app and API: the owner picks any color in Settings › Brand color. A bright yellow is darkened for
 * readability (the picker says so, before → after), the app follows at once, the API stores the color with the tokens
 * it derived, and the next load (boot curtain included) paints those. Then a preset puts it back.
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

const primary = (page: Page) => page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--primary').trim())
const branding = () => JSON.parse(one<{ value: string }>(`select s.value from settings s join locations l on l.id = s.organization_id where l.slug = '${ORG}' and s.key = 'branding'`)!.value)
const picker = (page: Page) => page.getByTestId('accent-picker')

test.use({ storageState: OWNER_STATE })

test('the owner picks any color: adjusted for readability, saved with its tokens, painted on the next load', async ({ page }) => {
  const problems = watch(page)
  await page.setViewportSize({ width: 1280, height: 900 })
  await page.goto(`/${ORG}/settings`)
  await expect(picker(page)).toBeVisible({ timeout: 20_000 })
  await curtainOpen(page)

  // an organization that starts on a custom color (a product's own) goes to a preset first: only then does opening Custom save
  if ((await picker(page).getByRole('radio', { name: 'Custom color' }).getAttribute('aria-checked')) === 'true') {
    await picker(page).getByRole('radio', { name: 'Blue' }).click()
    await expect.poll(() => branding().accent, { timeout: 15_000 }).toBe('blue')
    await expect(page.getByText('Saved', { exact: false })).toHaveCount(0, { timeout: 15_000 }) // its toast is gone: the ones below are the color's
  }

  // a slow server: opening Custom saves its first color, which answers while the owner's own is in the field
  let saves = 0
  await page.route('**/organization/settings', async (route) => {
    if (route.request().method() === 'PATCH' && ++saves === 1) await new Promise((r) => setTimeout(r, 2500))
    await route.continue()
  })

  // Custom opens the hex field; a bright yellow previews at once and says it was darkened
  await picker(page).getByRole('radio', { name: 'Custom color' }).click()
  const hex = page.locator('#settings-acc-hex')
  await hex.fill('#ffd400')
  await expect(page.getByTestId('accent-adjusted')).toContainText('#FFD400')
  await expect(page.getByTestId('accent-adjusted')).toContainText('#877100')
  await expect.poll(() => primary(page)).toBe('50 100% 26.5%')
  await expect(picker(page).locator('[data-check]')).toHaveCount(6)

  await expect(page.getByText('Saved', { exact: false }).first()).toBeVisible()
  await expect(hex).toHaveValue('#ffd400')

  // Enter saves it for everyone: the API stores the color and the tokens it derived (the same as the web's)
  await hex.press('Enter')
  await expect(page.getByText('Saved', { exact: false }).first()).toBeVisible()
  await expect.poll(() => branding().accent, { timeout: 15_000 }).toBe('#ffd400') // saved after the toast; a busy machine takes longer
  expect(branding().accent_tokens).toMatchObject({ value: '#ffd400', preset: false, l: '50 100% 26.5%', adjusted: { from: '#ffd400', to: '#877100' } })

  // the next load paints the stored tokens, and the boot curtain remembers the curtain pair
  await page.reload()
  await expect(picker(page)).toBeVisible({ timeout: 20_000 })
  await expect.poll(() => primary(page)).toBe('50 100% 26.5%')
  const stored = await page.evaluate(() => JSON.parse(localStorage.getItem('bootbox.accent-curtain') ?? 'null'))
  expect(stored).toEqual([branding().accent_tokens.cl, branding().accent_tokens.clfg, branding().accent_tokens.cd, branding().accent_tokens.cdfg])
  await expect(page.locator('#settings-acc-hex')).toHaveValue('#ffd400')

  // a malformed color is only a hint in the field, never sent
  await page.locator('#settings-acc-hex').fill('#12')
  await expect(picker(page)).toContainText('Use six hex digits, like #166445.')
  expect(branding().accent).toBe('#ffd400')

  // phone width, dark: no sideways scroll; then a preset puts it back
  await page.emulateMedia({ colorScheme: 'dark' })
  await page.setViewportSize({ width: 390, height: 844 })
  await page.reload()
  await expect(picker(page)).toBeVisible({ timeout: 20_000 })
  await curtainOpen(page)
  await expect.poll(() => primary(page)).toBe(branding().accent_tokens.d)
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)

  await picker(page).getByRole('radio', { name: 'Blue' }).click()
  await expect.poll(() => branding().accent, { timeout: 15_000 }).toBe('blue')
  await expect.poll(() => primary(page)).toBe('217 91% 64%')

  expect(problems).toEqual([])
})
