import { expect, test } from '@playwright/test'
import { one } from './db'
import { moduleOn, OWNER, OWNER_STATE } from './env'

/*
 * The system screens an organization's Owner runs: Permissions says which roles grant a permission and who holds it;
 * a notification rule switched off stops that notification for this organization only, and sign-in messages can't be
 * switched off; an announcement sent to everyone is recorded as sent.
 */
test.describe('System screens', () => {
  test.use({ storageState: OWNER_STATE })

  const org = () => one<{ id: number }>(`select id from locations where slug = '${OWNER.org}'`)!.id
  const off = () => one<{ value: string }>(`select value from settings where key = 'notifications_off' and organization_id = ${org()}`)?.value ?? '[]'

  test('Permissions lists who holds a permission', async ({ page }) => {
    const problems: string[] = []
    page.on('pageerror', (e) => problems.push(e.message))
    await page.goto(`/${OWNER.org}/permissions`)
    await page.getByRole('combobox', { name: 'Search permissions…' }).fill('Roles.list')
    const row = page.getByRole('link', { name: 'Can list Roles' })
    await expect(row).toBeVisible()
    await row.click()
    const sheet = page.getByTestId('permission-sheet')
    await expect(sheet).toContainText('Roles.list')
    await expect(sheet.getByRole('link').first()).toBeVisible()
    expect(problems).toEqual([])
  })

  test('a rule switched off stops its notification here, and sign-in messages stay on', async ({ page }) => {
    await page.goto(`/${OWNER.org}/notifications?tab=rules`)
    const rules = page.getByTestId('notification-rules')
    await expect(rules.locator('[data-rule="auth.otp_sent"]')).toContainText('Always on')
    await expect(rules.locator('[data-rule="auth.otp_sent"]').getByRole('switch')).toHaveCount(0)

    const ready = rules.getByRole('switch', { name: 'Send: Report Ready' })
    await expect(ready).toBeChecked()
    await ready.click()
    await expect(page.getByText('Rule off')).toBeVisible()
    await expect.poll(off).toContain('report.completed')

    await page.reload()
    await expect(page.getByTestId('notification-rules').getByRole('switch', { name: 'Send: Report Ready' })).not.toBeChecked()
    await page.getByTestId('notification-rules').getByRole('switch', { name: 'Send: Report Ready' }).click()
    await expect.poll(off).not.toContain('report.completed')
  })

  test('an announcement to everyone is sent', async ({ page }) => {
    test.skip(!moduleOn('announcements'), 'Announcements is switched off (MODULE_ANNOUNCEMENTS)')
    await page.goto(`/${OWNER.org}/notifications?tab=announcements`)
    await page.getByRole('button', { name: 'Send an announcement' }).click()
    const dialog = page.getByRole('dialog')
    await dialog.getByLabel('Title').fill('Stock count on Saturday')
    await dialog.getByLabel('Message').fill('Every shop counts its stock before opening.')
    await dialog.getByRole('button', { name: 'Send', exact: true }).click()
    await expect(dialog).toBeHidden()
    await expect(page.getByText('Announcement sent')).toBeVisible()
    const item = page.getByTestId('announcements').getByRole('listitem').filter({ hasText: 'Stock count on Saturday' })
    await expect(item).toContainText('To Everyone')
    await expect(item).toContainText('Sent')
    expect(one<{ status: string }>(`select status from announcements where title = 'Stock count on Saturday'`)?.status).toBe('sent')
  })
})
