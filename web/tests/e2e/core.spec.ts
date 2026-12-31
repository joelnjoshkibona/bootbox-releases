import { expect, test, type Page } from '@playwright/test'
import { moduleOn, VIEWER_STATE, OWNER, OWNER_STATE } from './env'
import { said, saying } from './said'

/*
 * Bootbox's core, end to end on the real app and the real API: every core screen opens for the owner with no error
 * and no "Coming soon"; the viewer at the branch reaches only what is hers. A screen of a module that is switched off is
 * left out.
 */
const ORG = OWNER.org

function watch(page: Page): string[] {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(`pageerror: ${e.message}`))
  page.on('response', (r) => {
    if (r.url().includes('/api/') && r.status() >= 500) problems.push(`${r.status()} ${r.url()}`)
  })
  return problems
}

test.describe('the owner', () => {
  test.use({ storageState: OWNER_STATE })

  const SCREENS: [string, RegExp][] = [
    ...(moduleOn('dashboard') ? ([['', /Good (morning|afternoon|evening)/]] as [string, RegExp][]) : []),
    ['users', /Users/],
    ['roles', /Roles/],
    ['locations', saying('terms.locations')],
    ['approvals', /Approvals|Inbox/],
    ['delegations', /Delegations/],
    ['approval-workflows', /workflows/i],
    ['notifications', /Notifications/],
    ['settings', /Settings/],
    ['media', /Media/],
    ...(moduleOn('reports') ? ([['reports', /Reports/]] as [string, RegExp][]) : []),
    ['logs', /Logs/],
    ['activity', /Activity/],
    ['queue', /Queue/],
    ['scheduled-tasks', /Scheduled/],
  ]

  for (const [path, heading] of SCREENS) {
    test(`opens /${path || '(home)'}`, async ({ page }) => {
      const problems = watch(page)
      await page.goto(`/${ORG}/${path}`)
      await expect(page.getByRole('heading', { name: heading }).first()).toBeVisible({ timeout: 20_000 })
      await expect(page.getByText(/Coming soon/i)).toHaveCount(0)
      expect(problems).toEqual([])
    })
  }

  test('the sidebar lists the core sections', async ({ page }) => {
    await page.goto(`/${ORG}`)
    const sidebar = page.getByRole('complementary', { name: 'Main navigation' })
    for (const name of [...(moduleOn('dashboard') ? ['Dashboard'] : []), 'Users and access', said('terms.locations'), 'Approvals', ...(moduleOn('reports') ? ['Reports'] : []), 'System', 'Configuration']) {
      await expect(sidebar.getByText(name, { exact: true }).first()).toBeVisible({ timeout: 20_000 })
    }
  })
})

test.describe('the viewer at the branch', () => {
  test.use({ storageState: VIEWER_STATE })

  test('sees home and is refused the users and access screens', async ({ page }) => {
    const problems = watch(page)
    await page.goto(`/${ORG}`)
    await expect(page.getByRole('heading', { name: /Good (morning|afternoon|evening)/ })).toBeVisible({ timeout: 20_000 })
    await page.goto(`/${ORG}/users`)
    await expect(page.getByText(/No access|don.t have access/i).first()).toBeVisible({ timeout: 20_000 })
    expect(problems).toEqual([])
  })
})
