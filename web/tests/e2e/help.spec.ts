import { expect, test, type Page } from '@playwright/test'
import { readFileSync } from 'node:fs'
import path from 'node:path'
import { API_DIR, VIEWER_STATE, OWNER, OWNER_STATE } from './env'
import { curtainOpen } from './curtain'

/*
 * The user guide on the real app and API: Help and guides from the sidebar's foot (search, articles by module), an article with its
 * marked pictures (fetched with the session) and legend, See also, and How do I… in the top bar listing the guides for
 * the screen. Every signed-in user reads it (the viewer too). Light at 1280px and dark at 390px are kept as
 * screenshots.
 */
const ORG = OWNER.org
const SHOTS = '../test-results/e2e'
/** Every English article built into the API's help.json, of every module. */
const BUILT = new Set((JSON.parse(readFileSync(path.join(API_DIR, 'resources/help/help.json'), 'utf8')) as { id: string; lang: string }[]).filter((a) => a.lang === 'en').map((a) => a.id))

/**
 * The English articles the API serves the page for the modules that are on (a switched-off module's go): the page's own
 * list, so neither a new article nor a module switched off (MODULE_ANNOUNCEMENTS=false) needs an edit here. Each is a
 * built one. Start waiting before the page asks.
 */
function served(page: Page): Promise<number> {
  return page
    .waitForResponse((r) => {
      const u = new URL(r.url())
      return u.pathname.endsWith('/api/help') && u.searchParams.get('lang') === 'en' && !u.searchParams.has('q') && !u.searchParams.has('screen')
    })
    .then(async (r) => {
      const body = (await r.json()) as { data?: { id: string }[] } | { id: string }[]
      const ids = (Array.isArray(body) ? body : (body.data ?? [])).map((a) => a.id)
      expect(ids.length, 'the API serves articles').toBeGreaterThan(0)
      expect(ids.filter((id) => !BUILT.has(id)), 'every article served is a built one').toEqual([])
      return ids.length
    })
}
/** The page curtain and the sidebar settle before a picture. */
const settle = (page: Page) => curtainOpen(page)

function watch(page: Page): string[] {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(`pageerror: ${e.message}`))
  page.on('console', (m) => {
    if (m.type() === 'error' || m.type() === 'warning') problems.push(`${m.type()}: ${m.text()}`)
  })
  page.on('response', (r) => {
    if (r.url().includes('/api/') && r.status() >= 400) problems.push(`${r.status()} ${r.url()}`)
  })
  return problems
}

test.describe('the owner', () => {
  test.use({ storageState: OWNER_STATE })

  test('Help and guides: search, an article with its pictures, See also, How do I…', async ({ page }) => {
    const problems = watch(page)
    await page.setViewportSize({ width: 1280, height: 900 })
    await page.goto(`/${ORG}/users`)
    const listed = served(page)
    await page.getByRole('button', { name: 'Help and guides' }).click()
    await expect(page).toHaveURL(new RegExp(`/${ORG}/help$`))
    const articles = await listed
    const help = page.getByTestId('help-page')
    await expect(help.getByRole('heading', { name: 'Help and guides' })).toBeVisible()
    await expect(help.locator('[data-help-row]')).toHaveCount(articles)

    // every word must match; the address keeps the search
    await help.getByRole('searchbox', { name: 'Search the guides' }).fill('restore deleted')
    await expect(help.locator('[data-help-row]')).toHaveCount(1)
    await expect(page).toHaveURL(/\?q=restore/)
    await help.getByRole('searchbox', { name: 'Search the guides' }).fill('nothing like this at all')
    await expect(help.getByText('No guide matches')).toBeVisible()
    await help.getByRole('searchbox', { name: 'Search the guides' }).fill('')
    await expect(help.locator('[data-help-row]')).toHaveCount(articles)
    await settle(page)
    await page.screenshot({ path: `${SHOTS}/help__desktop-light.png`, fullPage: true })

    // an article: who can do it, its pictures loaded with the session, the legend under each
    await help.locator('[data-help-row="export-a-list"]').click()
    await expect(page).toHaveURL(new RegExp(`/${ORG}/help/export-a-list$`))
    const article = page.getByTestId('help-article')
    await expect(article.getByRole('heading', { name: 'Export a list to Excel, CSV or PDF' })).toBeVisible()
    await expect(article.getByText(/Who can do this:/)).toBeVisible()
    const pic = article.locator('.help-shot .shot-light img').first()
    await expect(pic).toBeVisible()
    await expect(article.locator('.help-shot .shot-dark img').first()).toBeHidden()
    await expect(pic).toHaveAttribute('src', /^blob:/)
    await expect.poll(() => pic.evaluate((i: HTMLImageElement) => i.naturalWidth)).toBeGreaterThan(300)
    await expect(article.locator('.help-marks li').first()).toBeVisible()
    await settle(page)
    await page.screenshot({ path: `${SHOTS}/help-article__desktop-light.png`, fullPage: true })

    // a link inside the text and See also open the other article in the app
    await article.locator('[data-help="find-records-in-a-list"]').first().click()
    await expect(page).toHaveURL(new RegExp(`/${ORG}/help/find-records-in-a-list$`))
    await expect(article.getByRole('heading', { name: /Find what you need in a list/ })).toBeVisible()
    await article.locator('[data-help-related]').first().click()
    await expect(page).not.toHaveURL(/find-records-in-a-list$/)
    await page.getByRole('button', { name: 'Back' }).click()
    await expect(page).toHaveURL(new RegExp(`/${ORG}/help$`))

    // How do I… on a screen lists that screen's guides
    await page.goto(`/${ORG}/users`)
    await page.getByTestId('how-do-i-button').click()
    const sheet = page.getByTestId('how-do-i')
    await expect(sheet.locator('[data-help-row]').first()).toBeVisible()
    await expect(sheet.locator('[data-help-row="find-records-in-a-list"]')).toBeVisible()
    await expect(sheet.locator('[data-help-row="choose-your-notifications"]')).toHaveCount(0)
    await sheet.locator('[data-help-row="find-records-in-a-list"]').click()
    await expect(page).toHaveURL(new RegExp(`/${ORG}/help/find-records-in-a-list$`))

    // a screen without guides says so, and links to all of them (an article's own page: no guide is about reading one)
    await page.goto(`/${ORG}/help/export-a-list`)
    await page.getByTestId('how-do-i-button').click()
    await expect(page.getByTestId('how-do-i').getByText('No guide for this screen yet.')).toBeVisible()
    await page.getByTestId('how-do-i').getByRole('button', { name: 'All help and guides' }).click()
    await expect(page).toHaveURL(new RegExp(`/${ORG}/help$`))

    expect(problems).toEqual([])
  })

  test('on a phone in the dark: the phone pictures, no sideways scroll', async ({ page }) => {
    const problems = watch(page)
    await page.setViewportSize({ width: 390, height: 844 })
    await page.emulateMedia({ colorScheme: 'dark' })
    const listed = served(page)
    await page.goto(`/${ORG}/help`)
    await expect(page.getByTestId('help-page').locator('[data-help-row]')).toHaveCount(await listed)
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
    await settle(page)
    await page.screenshot({ path: `${SHOTS}/help__phone-dark.png`, fullPage: true })
    await page.goto(`/${ORG}/help/export-a-list`)
    // the picture in the reader's theme: the dark one shows (the phone picture, from its <source>), the light one is hidden
    const shot = page.getByTestId('help-article').locator('.help-shot').first()
    const pic = shot.locator('.shot-dark img')
    await expect(pic).toBeVisible()
    await expect(shot.locator('.shot-light img')).toBeHidden()
    await expect.poll(() => pic.evaluate((i: HTMLImageElement) => i.currentSrc)).toMatch(/^blob:/)
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
    await settle(page)
    await page.screenshot({ path: `${SHOTS}/help-article__phone-dark.png`, fullPage: true })
    expect(problems).toEqual([])
  })
})

test.describe('the viewer', () => {
  test.use({ storageState: VIEWER_STATE })

  test('reads the guide too', async ({ page }) => {
    await page.goto(`/${ORG}/help/restore-from-trash`)
    await expect(page.getByTestId('help-article').getByRole('heading', { name: 'Bring back something you deleted' })).toBeVisible()
  })
})
