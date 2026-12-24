import { execFileSync } from 'node:child_process'
import path from 'node:path'
import { expect, RUN_PREFIX, test, type Page } from './phone-test'
import { API_DIR, API_ORIGIN, API_PORT, RUN_DIR, apiEnv } from '../../../../web/tests/e2e/env'
import { totp } from '../../../../web/tests/e2e/totp'

/*
 * An organization that requires two-step verification, on the phone: Rehema (a Viewer who signs in with a password and
 * an emailed code, and has no authenticator app) is working in Kilima Retail when its Owner switches the requirement
 * on. Her next request is refused, and the app holds her at the setup step, a full screen with no bottom bar or menu;
 * no other page of the organization opens past it. She sets up the app on this phone (the key with Copy and an
 * otpauth:// link, the app's code, the recovery codes) and goes on into Kilima Retail.
 */
const ORG = 'kilima-retail'
const RUN = path.join(RUN_DIR, `${RUN_PREFIX}-connected`, 'api')
const API_ENV = { ...process.env, ...apiEnv, APP_URL: API_ORIGIN.replace(String(API_PORT), String(API_PORT + 10)), DB_DATABASE: path.join(RUN, 'main.sqlite'), LOGS_DB_DATABASE: path.join(RUN, 'logs.sqlite') }

/** Runs PHP in the test API, with the demo organization and Rehema at hand. */
function onServer(php: string) {
  execFileSync('php', ['artisan', 'tinker', '--execute', `
    $org = App\\Modules\\Kernel\\Organizations\\Organizations\\Organizations::query()->where('slug', '${ORG}')->firstOrFail();
    $rehema = App\\Modules\\Kernel\\Users\\Users\\UsersModel::query()->where('username', 'rehema.m')->firstOrFail();
    ${php}
  `], { cwd: API_DIR, env: API_ENV, stdio: 'pipe' })
}
const requireApp = (on: boolean) => onServer(`App\\Modules\\Kernel\\Organizations\\Organizations\\CurrentOrganization::instance()->run($org, fn () => App\\Modules\\Kernel\\Organizations\\Organizations\\OrganizationSettings::put('require_2fa', '${on ? 'true' : 'false'}'));`)

// the specs share one database: the requirement goes off again and Rehema goes back to signing in with an emailed code
test.afterAll(() => {
  requireApp(false)
  onServer(`
    $rehema->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null])->save();
    App\\Modules\\Kernel\\Access\\Auth\\TrustedDeviceModel::query()->where('user_id', $rehema->id)->delete();
  `)
})

async function signInAsRehema(page: Page) {
  await page.goto('/login')
  await page.getByLabel('Email, phone or username').fill('rehema.m')
  await page.getByLabel('Password', { exact: true }).fill('password')
  await page.getByRole('button', { name: /^Sign in$/ }).click()
  await page.getByRole('heading', { name: 'Two-step verification' }).waitFor({ timeout: 20_000 })
  await page.getByRole('textbox', { name: 'Two-step verification 1' }).click()
  await page.keyboard.type('123456')
  await page.waitForURL(/\/(kilima-retail|orgs)/, { timeout: 30_000 })
  if (page.url().includes('/orgs')) await page.getByText('Kilima Retail').first().click()
}

test('an organization that requires an authenticator app holds Rehema at its setup until she has one, then lets her in', async ({ page }) => {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(e.message))
  const step = page.getByTestId('tworeq')
  const tabs = page.getByRole('navigation', { name: 'Main' })

  // she works in Kilima Retail as usual while it does not require the app
  await signInAsRehema(page)
  await expect(page.getByTestId('home')).toBeVisible({ timeout: 20_000 })
  await expect(tabs).toBeVisible()

  // the Owner switches it on: nobody is signed out, and her next request brings the step, whatever asked
  requireApp(true)
  await tabs.getByRole('button', { name: 'Alerts' }).click()
  await expect(step).toBeVisible({ timeout: 20_000 })
  await expect(page).toHaveURL(new RegExp(`/setup-two-step/${ORG}`))
  await expect(page.getByRole('heading', { name: 'Set up two-step verification' })).toBeVisible()
  await expect(step.getByText('Kilima Retail asks every user to use an authenticator app. Set it up now to continue.')).toBeVisible()
  // a full screen: no bottom bar, no menu; Sign out is the way out (she belongs to no other organization)
  await expect(tabs).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Open menu' })).toHaveCount(0)
  await expect(step.getByTestId('tworeq-signout')).toBeVisible()
  await expect(step.getByTestId('tworeq-other')).toHaveCount(0)

  // no page of the organization opens past it, from a link or a reload: the app asks for none of its data
  const refused: string[] = []
  page.on('response', (r) => {
    if (r.status() === 403 && r.url().includes('/api/')) refused.push(r.url())
  })
  await page.goto(`/${ORG}/notifications`)
  await expect(step.getByTestId('tworeq-key')).toBeVisible({ timeout: 20_000 })
  await expect(tabs).toHaveCount(0)
  await page.reload()
  await expect(step.getByTestId('tworeq-key')).toBeVisible({ timeout: 20_000 })
  expect(refused).toEqual([])

  // the key for an authenticator app on this phone: Copy, and Open in authenticator app with the otpauth:// link
  const key = step.getByTestId('tworeq-key')
  await expect(key.getByRole('button', { name: 'Copy' })).toBeVisible()
  await expect(key.getByTestId('open-authenticator')).toHaveAttribute('href', /^otpauth:\/\/totp\//)
  await key.getByRole('button', { name: 'Another device? Show a QR code' }).click()
  await expect(key.getByRole('img', { name: 'QR code for your authenticator app' })).toBeVisible()
  const secret = (await key.getByTestId('setup-key').innerText()).replace(/\s+/g, '')
  await key.getByRole('button', { name: 'Next' }).click()

  // the app's code: a wrong one says so and empties the boxes; the right one turns it on
  const code = step.getByTestId('tworeq-code')
  await expect(page.getByRole('heading', { name: 'Type the code' })).toBeVisible()
  await code.getByRole('textbox', { name: 'Code from the app 1' }).click()
  await page.keyboard.type('000000')
  await expect(code.getByRole('alert')).toBeVisible()
  await code.getByRole('textbox', { name: 'Code from the app 1' }).click()
  await page.keyboard.type(totp(secret))

  // the recovery codes, once, with Copy and Share; I have saved them goes on into Kilima Retail
  const codes = step.getByTestId('tworeq-codes')
  await expect(page.getByRole('heading', { name: 'Your recovery codes' })).toBeVisible({ timeout: 20_000 })
  await expect(codes.getByTestId('recovery-codes').locator('li')).toHaveCount(8)
  await expect(codes.getByRole('button', { name: 'Copy' })).toBeVisible()
  await expect(codes.getByRole('button', { name: 'Share' })).toBeVisible()
  await codes.getByRole('button', { name: 'I have saved them' }).click()
  await expect.poll(() => new URL(page.url()).pathname).toBe(`/${ORG}/notifications`)
  await expect(tabs).toBeVisible({ timeout: 20_000 })
  await page.goto(`/${ORG}`)
  await expect(page.getByTestId('home')).toBeVisible({ timeout: 20_000 })
  await expect(step).toHaveCount(0)

  // her account now says the app gives her code, and it cannot be stopped while Kilima Retail requires it
  await page.goto(`/${ORG}/profile/two-step`)
  await expect(page.getByTestId('twostep-how')).toHaveText('Authenticator app')
  await expect(page.getByTestId('twostep-required')).toContainText('Kilima Retail asks every user to use an authenticator app, so it stays on. An Owner or Admin can change this in Settings.')
  await expect(page.getByTestId('stop-app')).toHaveCount(0)
  expect(problems).toEqual([])
})
