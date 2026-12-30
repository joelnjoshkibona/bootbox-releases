import { existsSync, readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { expect, test, type Page } from '@playwright/test'
import { curtainOpen } from './curtain'
import { one } from './db'
import { API_ORIGIN, OWNER, OWNER_STATE } from './env'

/*
 * The user's language, on the real app and API: the owner picks Kiswahili from the avatar menu; the app speaks it at
 * once, it is kept on her profile (so a browser that never chose it starts in it after sign-in), and the API answers in
 * it whatever the browser asks. Then English again.
 */
test.use({ storageState: OWNER_STATE })

const chosen = () => one<{ language: string | null }>(`select language from users where username = '${OWNER.username}'`)?.language ?? null
const token = (): string =>
  (JSON.parse(readFileSync(OWNER_STATE, 'utf8')) as { origins: { localStorage: { name: string; value: string }[] }[] }).origins
    .flatMap((o) => o.localStorage)
    .find((e) => e.name === 'bootbox.token')!.value

async function choose(page: Page, account: string, item: string) {
  const saved = page.waitForResponse((r) => r.url().endsWith('/api/profile/language') && r.request().method() === 'PUT')
  await page.getByRole('button', { name: account, exact: true }).click()
  await page.getByRole('menuitem', { name: item, exact: true }).click()
  expect((await saved).status()).toBe(200)
}

// the owner's language goes back to none whatever happens, so the journeys after this one speak English
test.afterEach(async ({ request }) => {
  await request.put(`${API_ORIGIN}/api/profile/language`, { headers: { Authorization: `Bearer ${token()}`, Accept: 'application/json' }, data: { language: null } })
})

// a product may offer only some languages (src/product/languages.json); this journey needs both of these
const list = fileURLToPath(new URL('../../src/product/languages.json', import.meta.url))
const offered: string[] = existsSync(list) ? JSON.parse(readFileSync(list, 'utf8')) : ['en', 'sw']
test.skip(!['en', 'sw'].every((code) => offered.includes(code)), 'this product does not offer both English and Swahili')

test('the owner switches to Kiswahili from the avatar menu: kept on her profile, spoken by the API, then English again', async ({ page, request }) => {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(e.message))
  await page.setViewportSize({ width: 1280, height: 900 })
  await page.goto(`/${OWNER.org}`)
  await curtainOpen(page)

  await choose(page, 'Account', 'Language: Kiswahili')
  await expect(page.getByRole('button', { name: 'Akaunti', exact: true })).toBeVisible()
  await expect(page.locator('html')).toHaveAttribute('lang', 'sw')
  expect(chosen()).toBe('sw')

  // a browser that never chose it (this one forgets its own choice) starts in it once the profile arrives
  await page.evaluate(() => localStorage.removeItem('bootbox.language'))
  await page.reload()
  await curtainOpen(page)
  await expect(page.getByRole('button', { name: 'Akaunti', exact: true })).toBeVisible()

  // the API answers in the user's language, even to a request that asks for English
  const headers = { Authorization: `Bearer ${token()}`, Accept: 'application/json', 'X-Organization': OWNER.org, 'Accept-Language': 'en' }
  expect((await (await request.get(`${API_ORIGIN}/api/profile`, { headers })).json()).message).toBe('Maelezo ya wasifu yamepatikana')

  await choose(page, 'Akaunti', 'Lugha: English')
  await expect(page.getByRole('button', { name: 'Account', exact: true })).toBeVisible()
  await expect(page.locator('html')).toHaveAttribute('lang', 'en')
  expect(chosen()).toBe('en')
  expect(problems).toEqual([])
})
