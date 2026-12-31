import { expect, test } from '@playwright/test'
import { clearRateLimits, one } from './db'
import { OWNER, OWNER_STATE } from './env'
import { addUser } from './server'
import { signInToOrganization, submitSignIn } from './signIn'
import { said } from './said'

/*
 * An administrator sends a user a link to set a new password, on the real app and the real API. Juma is an Admin made for
 * this journey, so his changed password reaches no other one. The owner opens his page from Users, sends him a reset link
 * from More actions (the dialog says what happens first), and the page says he waits for a new password and offers to send
 * the link again; Users shows it beside his name. His account waits (Forgot password cannot help). He opens the emailed
 * link signed out, a password that breaks a rule is refused on the screen, a good one is set, and he signs in with it; the
 * link then says it was used. Signed in as an Admin, he sees why he can't send the Owner a link.
 */
const ADMIN = { name: 'Juma Hassan', username: 'juma.h', email: 'juma.hassan@kilimaretail.example', password: 'Fr3sh!Passw0rd', code: '123456' }
const ORG = { slug: OWNER.org, name: OWNER.orgName }

test('the owner sends a user a reset link, and the user sets a new password with it and signs in', async ({ browser }) => {
  clearRateLimits()
  addUser({ ...ADMIN, password: 'password', mainRole: 'admin' })
  const problems: string[] = []

  const admin = one<{ id: number; uuid: string }>(`select id, uuid from users where email = '${ADMIN.email}'`)!
  const owner = await (await browser.newContext({ storageState: OWNER_STATE, reducedMotion: 'reduce' })).newPage()
  owner.on('pageerror', (e) => problems.push(`pageerror: ${e.message}`))
  await owner.goto(`/${ORG.slug}/users/${admin.uuid}`)
  await expect(owner.getByRole('heading', { name: 'Juma Hassan' }).first()).toBeVisible({ timeout: 30_000 })
  await owner.getByRole('button', { name: 'More actions' }).click()
  const items = owner.getByRole('menuitem')
  // right before Remove from the organization, and not red
  await expect(items).toHaveText(['Send a reset link', said('users.remove.menu')])
  await expect(items.first()).not.toHaveClass(/text-destructive/)
  await items.first().click()
  const dialog = owner.getByRole('dialog')
  await expect(dialog.getByRole('heading', { name: 'Send Juma a link to set a new password?' })).toBeVisible()
  await expect(dialog).toContainText('Juma is signed out on every device')
  await expect(dialog).toContainText(`The email goes to ${ADMIN.email}. The link works once, for 7 days.`)
  await dialog.getByRole('button', { name: 'Send the link' }).click()
  await expect(owner.getByText('Juma can set a new password from the email.')).toBeVisible()
  await expect(owner.getByTestId('user-reset-sent')).toContainText('Waiting for a new password.')
  await owner.getByRole('button', { name: 'More actions' }).click()
  await expect(owner.getByRole('menuitem', { name: 'Send the link again' })).toBeEnabled()
  await owner.keyboard.press('Escape')
  expect(one<{ status_id: number }>(`select status_id from users where id = ${admin.id}`)!.status_id).not.toBe(1)
  await owner.goto(`/${ORG.slug}/users`)
  await expect(owner.getByTestId('user-row-reset')).toHaveText('Waiting for a new password')

  // the link in the email (the notification keeps what it was sent with)
  const mail = one<{ data: string }>(`select data from notifications where recipient_user_id = ${admin.id} order by id desc limit 1`)!
  const link = new URL((JSON.parse(mail.data) as { reset_url: string }).reset_url)
  expect(link.pathname).toBe('/new-password')

  const guest = await browser.newContext({ storageState: { cookies: [], origins: [] } })
  const page = await guest.newPage()
  page.on('pageerror', (e) => problems.push(`pageerror: ${e.message}`))
  await page.goto(link.pathname + link.search)
  await expect(page.getByRole('heading', { name: 'Set a new password' })).toBeVisible({ timeout: 30_000 })

  const fill = async (password: string, again = password) => {
    await page.getByLabel('New password', { exact: true }).fill(password)
    await page.getByLabel('New password again').fill(again)
    await page.getByRole('button', { name: 'Set the new password' }).click()
  }

  // the rules tick as they are met, and the screen holds them and the match itself
  await fill('short')
  await expect(page.getByRole('alert')).toHaveText('The new password does not meet every rule yet.')
  await expect(page.getByRole('list', { name: 'Password rules' }).getByRole('listitem')).toHaveCount(4)
  await fill(ADMIN.password, `${ADMIN.password}x`)
  await expect(page.getByRole('alert')).toHaveText('The two passwords are not the same.')

  await fill(ADMIN.password)
  await expect(page.getByText('Password changed')).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Sign in', level: 1 })).toBeVisible()
  expect(one<{ status_id: number }>(`select status_id from users where id = ${admin.id}`)!.status_id).toBe(1)

  // the new password signs in (the next step is the organization's own rule)
  await page.getByLabel('Email, phone or username').fill(ADMIN.email)
  await page.getByLabel('Password', { exact: true }).fill(ADMIN.password)
  await submitSignIn(page)
  await expect(page.getByRole('heading', { name: new RegExp(`Two-step verification|${said('auth.orgpick.title')}|Set up`) }).first()).toBeVisible({ timeout: 30_000 })

  // the link works once
  await page.goto(link.pathname + link.search)
  await expect(page.getByRole('heading', { name: 'This link was already used' })).toBeVisible({ timeout: 30_000 })
  await expect(page.getByRole('button', { name: 'Back to sign in' })).toBeVisible()

  // an Admin sees why he can't send the Owner a link
  const juma = await (await browser.newContext({ reducedMotion: 'reduce' })).newPage()
  juma.on('pageerror', (e) => problems.push(`pageerror: ${e.message}`))
  await signInToOrganization(juma, { username: ADMIN.username, password: ADMIN.password, code: ADMIN.code }, ORG)
  const amina = one<{ uuid: string }>(`select uuid from users where username = '${OWNER.username}'`)!
  await juma.goto(`/${ORG.slug}/users/${amina.uuid}`)
  await juma.getByRole('button', { name: 'More actions' }).click()
  const reset = juma.getByRole('menuitem', { name: /Send a reset link/ })
  await expect(reset).toBeDisabled()
  await expect(reset).toContainText("Amina's main role, Owner, is above yours.")
  const remove = juma.getByRole('menuitem', { name: /Remove from the/ })
  await expect(remove).toBeDisabled()
  await expect(remove).toContainText('The Owner can’t be removed.')

  await guest.close()
  await owner.context().close()
  await juma.context().close()
  expect(problems).toEqual([])
})
