import { existsSync, readFileSync, writeFileSync } from 'node:fs'
import path from 'node:path'
import { API_ORIGIN, API_PORT, RUN_DIR } from '../../../../web/tests/e2e/env'
import { totp } from '../../../../web/tests/e2e/totp'
import { closeKeyboard, expect, RUN_PREFIX, test, type Page } from './phone-test'

/*
 * Signing in on the phone, for every spec with a server (connected and sync). A test about signing in, the lock or
 * two-step signs in through the screens: signIn(), or its steps. Every other test starts signed in: openAs() signs its
 * user in through the screens once in a run and keeps the session, so no test waits for the next authenticator code (the
 * server takes each code once per account, and a new one comes every 30 seconds).
 */
const ORG = 'kilima-retail'

export interface PhoneUser {
  username: string
  /** The code of the second step: the authenticator app's, or the emailed one (123456 locally). */
  code: () => string
}
export const OWNER: PhoneUser = { username: 'amina.j', code: () => totp() }
export const ADMIN: PhoneUser = { username: 'omari.m', code: () => totp() }
export const VIEWER: PhoneUser = { username: 'rehema.m', code: () => '123456' }

/** The sign-in screen: username and password, to the second step. */
export async function typePassword(page: Page, who: PhoneUser): Promise<void> {
  await page.goto('/login')
  await page.getByLabel('Email, phone or username').fill(who.username)
  await page.getByLabel('Password', { exact: true }).fill('password')
  await closeKeyboard(page)
  await page.getByRole('button', { name: /^Sign in$/ }).click()
  await page.getByRole('heading', { name: 'Two-step verification' }).waitFor({ timeout: 30_000 })
}

/** The second step, then the organization. A code used already waits for the next one, and the test's timeout grows by as much. */
export async function typeCode(page: Page, who: PhoneUser): Promise<void> {
  const first = page.getByRole('textbox', { name: 'Two-step verification 1' })
  for (let attempt = 0; attempt < 3; attempt++) {
    const answer = page.waitForResponse((r) => r.url().endsWith('/auth/otp/confirm') && r.request().method() === 'POST', { timeout: 30_000 })
    await first.click()
    await page.keyboard.type(who.code())
    if ((await answer).ok()) break
    test.info().setTimeout(test.info().timeout + 31_000)
    await page.waitForTimeout(30_000 - (Date.now() % 30_000) + 1000)
    await first.fill('')
  }
  await page.waitForURL(new RegExp(`/(${ORG}|orgs)`), { timeout: 30_000 })
  if (page.url().includes('/orgs')) await page.getByText('Kilima Retail').first().click()
}

/** Signs in through the screens, as a user does. */
export async function signIn(page: Page, who: PhoneUser): Promise<void> {
  await typePassword(page, who)
  await typeCode(page, who)
}

/** The kept session's file: in the run's own folder, which each run starts by emptying. */
const kept = (who: PhoneUser) => path.join(RUN_DIR, `${RUN_PREFIX}-${process.env.E2E_DATA_MODE ?? 'connected'}`, 'api', `${who.username}.token`)

/** The session kept for the user, while the server still takes it (a test may have signed the user out). */
async function keptToken(who: PhoneUser): Promise<string | null> {
  if (!existsSync(kept(who))) return null
  const token = readFileSync(kept(who), 'utf8')
  const api = API_ORIGIN.replace(String(API_PORT), String(API_PORT + 10))
  const profile = await fetch(`${api}/api/profile`, { headers: { Authorization: `Bearer ${token}`, 'X-Organization': ORG, Accept: 'application/json' } })
  return profile.ok ? token : null
}

/** Opens the app on Home, signed in as the user, whoever was signed in on this phone before. */
export async function openAs(page: Page, who: PhoneUser): Promise<void> {
  const token = await keptToken(who)
  await page.goto('/login')
  await page.evaluate((value) => {
    localStorage.clear()
    sessionStorage.clear()
    if (value) localStorage.setItem('bootbox.token', value)
  }, token)
  if (token) await page.goto(`/${ORG}`)
  else await signIn(page, who)
  await expect(page.getByTestId('home')).toBeVisible({ timeout: 30_000 })
  if (!token) writeFileSync(kept(who), await page.evaluate(() => localStorage.getItem('bootbox.token') ?? sessionStorage.getItem('bootbox.token') ?? ''))
}
