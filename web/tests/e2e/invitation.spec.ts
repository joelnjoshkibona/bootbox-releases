import { expect, test } from '@playwright/test'
import { one } from './db'
import { API_ORIGIN, moduleOn, OWNER, OWNER_STATE } from './env'
import { submitSignIn } from './signIn'
import { said } from './said'

/*
 * Accept a user invitation on the real app and the real API. An owner invites a user by phone; with no SMS
 * sender the API hands back the link, as the admin would copy it. Opening that link signed out shows the
 * invitation, not the sign-in page; the user chooses a password and can then sign in with their phone number.
 */
test.skip(!moduleOn('invitations'), 'Invitations is switched off (MODULE_INVITATIONS)')
test.use({ storageState: OWNER_STATE })

test('a user invited by phone opens the link, sets a password and signs in', async ({ page, browser }) => {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(`pageerror: ${e.message}`))

  // The owner invites through the API with her own session.
  await page.goto(`/${OWNER.org}`)
  const token = await page.evaluate(() => localStorage.getItem('bootbox.token'))
  const root = one<{ uuid: string }>(`select uuid from locations where slug = '${OWNER.org}'`)!

  const phone = `07${String(Date.now()).slice(-8)}`
  const invited = await page.request.post(`${API_ORIGIN}/api/users/invite`, {
    headers: { Authorization: `Bearer ${token}`, 'X-Organization': OWNER.org, Accept: 'application/json' },
    data: { contact: phone, main_role: 'viewer', locations: [root.uuid] },
  })
  expect(invited.status()).toBe(201)
  const link = (await invited.json()).data.invite_link as string
  expect(link).toContain('/accept-invitation?token=')

  // The invited user, signed out, in their own browser.
  const guest = await browser.newContext({ storageState: { cookies: [], origins: [] } })
  const invitee = await guest.newPage()
  invitee.on('pageerror', (e) => problems.push(`pageerror: ${e.message}`))
  await invitee.goto(new URL(link).pathname + new URL(link).search)
  await expect(invitee.getByRole('heading', { name: `Join ${OWNER.orgName}` })).toBeVisible({ timeout: 30_000 })
  await expect(invitee.getByRole('heading', { name: 'Sign in', level: 1 })).toHaveCount(0)

  await invitee.getByRole('button', { name: 'Continue' }).click()
  await invitee.getByLabel('Password', { exact: true }).fill('Str0ng!Passw0rd')
  await invitee.getByRole('button', { name: 'Set password' }).click()
  await expect(invitee.getByRole('heading', { name: 'Your account is ready' })).toBeVisible()

  const user = one<{ status_id: number; password_set_at: string | null }>(`select status_id, password_set_at from users where phone = '+255${phone.slice(1)}'`)!
  expect(user.password_set_at).toBeTruthy()

  // Sign in: the identifier is filled in, the new password works (the next step is the organization's own rule).
  await invitee.getByRole('button', { name: 'Sign in' }).click()
  await expect(invitee.getByLabel('Email, phone or username')).toHaveValue(`+255${phone.slice(1)}`)
  await invitee.getByLabel('Password', { exact: true }).fill('Str0ng!Passw0rd')
  await submitSignIn(invitee)
  await expect(invitee.getByRole('heading', { name: new RegExp(`Two-step verification|${said('auth.orgpick.title')}|Set up`) }).first()).toBeVisible({ timeout: 30_000 })

  // The link works once.
  await invitee.goto(new URL(link).pathname + new URL(link).search)
  await expect(invitee.getByRole('heading', { name: 'This invitation was already used' })).toBeVisible({ timeout: 30_000 })

  await guest.close()
  expect(problems).toEqual([])
})
