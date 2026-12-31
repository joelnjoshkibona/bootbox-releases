import { expect, test, type Page, type Response } from '@playwright/test'
import { totp } from './totp'
import { said } from './said'

/*
 * Signing staff in through the real sign-in pages, waiting as a user would when the server says not yet. Every spec signs in
 * from 127.0.0.1, and some sign the same owner in again within seconds, so the API's own rules show up here:
 *   - the auth limiter (5 sign-ins a minute per IP) and the OTP limiter (3 codes a minute per IP) answer 429 with Retry-After;
 *   - an authenticator code is accepted once per account (replay protection): 422 until the next 30-second step.
 * Each wait extends the test's timeout by as much.
 */

const post = (path: string) => (r: Response) => r.request().method() === 'POST' && r.url().endsWith(path)

async function wait(ms: number, page: Page) {
  test.info().setTimeout(test.info().timeout + ms)
  await page.waitForTimeout(ms)
}

/** A 429's Retry-After (seconds), plus a second. */
const retryAfter = (res: Response) => (Number(res.headers()['retry-after']) || 60) * 1000 + 1000

/** Clicks "Sign in" on the filled sign-in form; a 429 from the auth limiter is waited out and the form sent again. */
export async function submitSignIn(page: Page): Promise<void> {
  for (let attempt = 0; attempt < 3; attempt++) {
    const answer = page.waitForResponse(post('/auth/login'), { timeout: 30_000 })
    await page.getByRole('button', { name: 'Sign in' }).click()
    const res = await answer
    if (res.status() !== 429) return
    await wait(retryAfter(res), page)
  }
  throw new Error('the sign-in was rate limited 3 times')
}

/**
 * Types this step's code on the "Two-step verification" screen until the server accepts it: a 422 (this step's code was used
 * already) waits for the next step, a 429 for its Retry-After. Accepted means the organization chooser or, once the owner picked
 * one with "open it every time" ticked (the chooser's default), that organization's page.
 */
export async function typeTotpUntilAccepted(page: Page): Promise<void> {
  await typeCodeUntilAccepted(page, totp)
}

/** typeTotpUntilAccepted with any code: the emailed one (a fixed 123456 locally) is typed the same way. */
export async function typeCodeUntilAccepted(page: Page, code: () => string): Promise<void> {
  const chooser = page.getByRole('heading', { name: said('auth.orgpick.title') })
  const signedIn = async () => (await chooser.isVisible()) || !new URL(page.url()).pathname.startsWith('/login')
  await expect(page.getByRole('heading', { name: 'Two-step verification' })).toBeVisible({ timeout: 30_000 })
  for (let attempt = 0; attempt < 4; attempt++) {
    const answer = page.waitForResponse(post('/auth/otp/confirm'), { timeout: 30_000 })
    await page.getByLabel('Digit 1').click()
    await page.keyboard.type(code())
    const res = await answer
    if (res.ok()) {
      await expect.poll(signedIn, { timeout: 30_000 }).toBe(true)
      return
    }
    expect([422, 429], `otp/confirm answered ${res.status()}`).toContain(res.status())
    await wait(res.status() === 429 ? retryAfter(res) : 30_000 - (Date.now() % 30_000) + 1000, page)
  }
  throw new Error('the authenticator code was not accepted in 4 tries')
}

/**
 * The sign-in page with a password and the second step: on the organization chooser or inside the user's usual
 * organization. The code is the authenticator's (TOTP), or `who.code` for someone whose second step is an emailed code.
 */
export async function signInWithCode(page: Page, who: { username: string; password: string; code?: string }): Promise<void> {
  await page.goto('/login')
  await page.getByLabel('Email, phone or username').fill(who.username)
  await page.getByLabel('Password', { exact: true }).fill(who.password)
  await submitSignIn(page)
  await typeCodeUntilAccepted(page, who.code ? () => who.code! : totp)
}

/** signInWithCode, then the organization: picked on the chooser, or opened straight away when the owner chose that. */
export async function signInToOrganization(page: Page, who: { username: string; password: string; code?: string }, org: { slug: string; name: string }): Promise<void> {
  await signInWithCode(page, who)
  const chooser = page.getByRole('heading', { name: said('auth.orgpick.title') })
  const inside = new RegExp(`^/${org.slug}(/|$)`)
  await expect.poll(async () => (await chooser.isVisible()) || inside.test(new URL(page.url()).pathname), { timeout: 30_000 }).toBe(true)
  if (await chooser.isVisible()) await page.getByText(org.name).first().click()
  await expect.poll(() => inside.test(new URL(page.url()).pathname), { timeout: 30_000 }).toBe(true)
}
