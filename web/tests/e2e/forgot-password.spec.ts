import { expect, test } from '@playwright/test'
import { clearRateLimits } from './db'
import { addUser } from './server'
import { submitSignIn } from './signIn'
import { said } from './said'

/*
 * Forgot password on the real app and the real API: the code goes out (the e2e API's fixed code), and the same screen
 * takes the code and the new password, then sends the user back to sign in, where the new password works. The user
 * is this journey's own, so the changed password reaches no other journey.
 */
const NEEMA = { name: 'Neema Kimaro', email: 'neema.kimaro@kilimaretail.example', username: 'neema.k', password: 'password', mainRole: 'viewer' as const, code: '123456' }

test('a forgotten password is reset with the emailed code, on one screen', async ({ browser }) => {
  clearRateLimits()
  addUser(NEEMA)
  const guest = await browser.newContext({ storageState: { cookies: [], origins: [] } })
  const page = await guest.newPage()
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(`pageerror: ${e.message}`))

  await page.goto('/login/forgot')
  await page.getByLabel('Email or phone').fill(NEEMA.email)
  await page.getByRole('button', { name: 'Send the code' }).click()
  await expect(page.getByRole('heading', { name: 'Enter the code' })).toBeVisible({ timeout: 30_000 })

  const fill = async (code: string, password: string, again = password) => {
    await page.getByLabel('Digit 1').click()
    await page.keyboard.type(code)
    await page.getByLabel('New password', { exact: true }).fill(password)
    await page.getByLabel('New password again').fill(again)
    await page.getByRole('button', { name: 'Set the new password' }).click()
  }

  // the screen holds the rule and the match itself; a wrong code is the API's answer
  await fill(NEEMA.code, 'short')
  await expect(page.getByRole('alert')).toHaveText('The new password does not meet every rule yet.')
  await fill(NEEMA.code, 'N3w!Password', 'N3w!Passwordd')
  await expect(page.getByRole('alert')).toHaveText('The two passwords are not the same.')
  await fill('000000', 'N3w!Password')
  await expect(page.getByRole('alert')).toContainText('That code is not right')

  await fill(NEEMA.code, 'N3w!Password')
  await expect(page.getByText('Password changed')).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Sign in', level: 1 })).toBeVisible()

  // the new password signs in (the next step is the organization's own rule)
  await page.getByLabel('Email, phone or username').fill(NEEMA.email)
  await page.getByLabel('Password', { exact: true }).fill('N3w!Password')
  await submitSignIn(page)
  await expect(page.getByRole('heading', { name: new RegExp(`Two-step verification|${said('auth.orgpick.title')}|Set up`) }).first()).toBeVisible({ timeout: 30_000 })

  await guest.close()
  expect(problems).toEqual([])
})
