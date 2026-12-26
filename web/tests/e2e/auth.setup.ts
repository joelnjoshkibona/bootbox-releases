import { expect, test as setup, type Page } from '@playwright/test'
import { ADMIN, ADMIN_STATE, API_ORIGIN, VIEWER, VIEWER_STATE, OWNER, OWNER_STATE } from './env'
import { signInToOrganization } from './signIn'

/*
 * Signs the demo's three users in once per run, through the real sign-in pages, and keeps each browser state for the
 * journeys (the API allows an authenticator code once per account, so signing in per
 * journey would mostly wait). The owner then turns quiet hours off as she would on Settings: notices then go out
 * at once at any hour of the run, instead of being held from 20:00 to 07:00. The owner and the viewer then press Mark all read,
 * as on the Notifications page: the bell lists unread alerts first, so each journey's new alert is at the top at
 * any hour (before about 11:05 the demo's own alerts of today are dated later than the clock and would sort above it).
 */
const ORG = { slug: OWNER.org, name: OWNER.orgName }

async function markAllRead(page: Page): Promise<void> {
  const token = await page.evaluate(() => localStorage.getItem('bootbox.token'))
  const read = await page.request.put(`${API_ORIGIN}/api/my-notifications/mark-all-read`, {
    headers: { Authorization: `Bearer ${token}`, 'X-Organization': OWNER.org, Accept: 'application/json' },
  })
  expect(read.status()).toBe(200)
}

setup('the owner signs in, turns quiet hours off and reads her notifications', async ({ page }) => {
  await signInToOrganization(page, OWNER, ORG)
  const token = await page.evaluate(() => localStorage.getItem('bootbox.token'))
  const saved = await page.request.patch(`${API_ORIGIN}/api/organization/settings`, {
    headers: { Authorization: `Bearer ${token}`, 'X-Organization': OWNER.org, Accept: 'application/json' },
    data: { quiet_hours: { on: false, from: '20:00', to: '07:00' } },
  })
  expect(saved.status()).toBe(200)
  expect((await saved.json()).data.quiet_hours.on).toBe(false)
  await markAllRead(page)
  await page.context().storageState({ path: OWNER_STATE })
})

setup('the admin signs in with his authenticator app', async ({ page }) => {
  await signInToOrganization(page, ADMIN, ORG)
  await page.context().storageState({ path: ADMIN_STATE })
})

setup('the branch viewer signs in with the emailed code and reads her notifications', async ({ page }) => {
  await signInToOrganization(page, VIEWER, ORG)
  await markAllRead(page)
  await page.context().storageState({ path: VIEWER_STATE })
})
