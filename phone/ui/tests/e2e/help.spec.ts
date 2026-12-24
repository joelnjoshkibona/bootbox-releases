import { expect, noSignal, test, type Page } from './phone-test'

/*
 * Help and guides on the phone: from Profile and from the menu, Everything you can do first, an article with its
 * phone steps, and from the menu with no signal (the guides are in the app). In on-the-phone mode there is no server at all.
 */
const MODE = process.env.E2E_DATA_MODE ?? 'connected'

async function home(page: Page): Promise<string> {
  if (MODE === 'phone') {
    await page.goto('/')
    await expect(page.getByTestId('home')).toBeVisible({ timeout: 30_000 })
    return 'this-phone'
  }
  await page.goto('/login')
  await page.getByLabel('Email, phone or username').fill('rehema.m')
  await page.getByLabel('Password', { exact: true }).fill('password')
  await page.getByRole('button', { name: /^Sign in$/ }).click()
  await page.getByRole('heading', { name: 'Two-step verification' }).waitFor({ timeout: 20_000 })
  await page.getByRole('textbox', { name: 'Two-step verification 1' }).click()
  await page.keyboard.type('123456')
  await page.waitForURL(/\/(kilima-retail|orgs)/, { timeout: 30_000 })
  if (page.url().includes('/orgs')) await page.getByText('Kilima Retail').first().click()
  await expect(page.getByTestId('home')).toBeVisible({ timeout: 20_000 })
  return 'kilima-retail'
}

test('Help and guides opens from Profile and the menu, Everything you can do first, and works with no signal', async ({ page }) => {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(e.message))
  const org = await home(page)

  await page.goto(`/${org}/profile`)
  await page.getByTestId('help-row').click()
  const list = page.getByTestId('help')
  await expect(list.locator('[data-help]').first()).toHaveAttribute('data-help', 'everything-you-can-do')

  // Everything you can do lists the phone's guides, and each opens
  await list.locator('[data-help="everything-you-can-do"]').click()
  // a page slides in over the last one, so for a moment both are there: the article is the one with its title
  const article = page.getByTestId('help-article').filter({ hasText: 'Everything you can do' })
  await expect(article).toBeVisible()
  const guides = article.locator('li [data-help]')
  const n = await guides.count()
  expect(n, 'the phone has guides besides the overview').toBeGreaterThan(0)
  const title = (await guides.first().innerText()).trim()
  await guides.first().click()
  await expect(page.getByTestId('help-article').filter({ hasText: title }).first()).toBeVisible()

  // the guides are in the app: from Home with no signal, the menu still opens them and a search finds one
  await page.goto(`/${org}`)
  await expect(page.getByTestId('home')).toBeVisible({ timeout: 20_000 })
  if (MODE !== 'phone') await noSignal(page)
  const menu = page.getByRole('button', { name: 'Open menu' })
  await menu.click()
  await page.getByRole('link', { name: 'Help and guides' }).or(page.getByRole('button', { name: 'Help and guides' })).first().click()
  await list.getByRole('searchbox').fill(title.split(' ').slice(-2).join(' '))
  await list.locator('[data-help]').first().click()
  await expect(page.getByTestId('help-article').filter({ hasText: title }).first()).toBeVisible()
  expect(problems).toEqual([])
})
