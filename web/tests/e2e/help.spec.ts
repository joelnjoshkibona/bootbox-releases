import { expect, test, type Locator, type Page } from '@playwright/test'
import { VIEWER_STATE, OWNER, OWNER_STATE } from './env'

/*
 * The user guide on the real app and API, as a user takes it: search Help and guides for a task, open its article, see its
 * picture (fetched with the session), follow a guide related to it; and from a screen, How do I… opens that screen's
 * guide. On a phone in the dark the guide reads without scrolling sideways, with its dark picture. The viewer reads it too.
 */
const ORG = OWNER.org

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

/** The article's first picture, as drawn for the reader's theme. */
const picture = (article: Locator, theme: 'light' | 'dark') => article.locator(`.help-shot .shot-${theme} img`).first()
const width = (img: Locator) => img.evaluate((i: HTMLImageElement) => i.naturalWidth)

test.describe('the owner', () => {
  test.use({ storageState: OWNER_STATE })

  test('finds how to do a task, reads it with its picture, follows a related guide, and asks How do I… on a screen', async ({ page }) => {
    const problems = watch(page)
    await page.goto(`/${ORG}/users`)
    await page.getByRole('button', { name: 'Help and guides' }).click()
    const help = page.getByTestId('help-page')
    await help.getByRole('searchbox', { name: 'Search the guides' }).fill('export list excel')
    await expect(help.locator('[data-help-row="invite-a-user"]')).toHaveCount(0) // the search has answered
    await help.locator('[data-help-row="export-a-list"]').click()
    const article = page.getByTestId('help-article')
    await expect(article.getByRole('heading', { name: 'Export a list to Excel, CSV or PDF' })).toBeVisible()
    await expect(picture(article, 'light')).toBeVisible()
    await expect.poll(() => width(picture(article, 'light'))).toBeGreaterThan(300)

    await article.locator('[data-help-related="find-records-in-a-list"]').click()
    await expect(article.getByRole('heading', { name: 'Find what you need in a list' })).toBeVisible()

    await page.goto(`/${ORG}/users`)
    await page.getByTestId('how-do-i-button').click()
    await page.getByTestId('how-do-i').locator('[data-help-row="find-records-in-a-list"]').click()
    await expect(page).toHaveURL(new RegExp(`/${ORG}/help/find-records-in-a-list$`))
    await expect(article.getByRole('heading', { name: 'Find what you need in a list' })).toBeVisible()
    expect(problems).toEqual([])
  })

  test('reads a guide on a phone in the dark: its picture is there and nothing scrolls sideways', async ({ page }) => {
    const problems = watch(page)
    await page.setViewportSize({ width: 390, height: 844 })
    await page.emulateMedia({ colorScheme: 'dark' })
    await page.goto(`/${ORG}/help/export-a-list`)
    const article = page.getByTestId('help-article')
    await expect(picture(article, 'dark')).toBeVisible()
    await expect.poll(() => width(picture(article, 'dark'))).toBeGreaterThan(300)
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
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
