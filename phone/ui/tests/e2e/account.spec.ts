import { createHmac } from 'node:crypto'
import { execFileSync } from 'node:child_process'
import path from 'node:path'
import { closeKeyboard, expect, RUN_PREFIX, test, type Page } from './phone-test'
import { API_DIR, API_ORIGIN, API_PORT, RUN_DIR, apiEnv } from '../../../../web/tests/e2e/env'

/*
 * Your account on the phone, from Profile: a new name saves at once; a new email asks for the password and changes only
 * once the code sent to it is typed; a new password; an authenticator app set up on this same phone (the key with Copy
 * and an otpauth:// link, a QR only when asked, the app's code, then the recovery codes once); while the organization
 * requires the app there is no way to stop it; new recovery codes and stopping ask the password; trusted
 * devices mark this phone and Forget all others keeps it.
 */
const RUN = path.join(RUN_DIR, `${RUN_PREFIX}-connected`, 'api')
const API_ENV = { ...process.env, ...apiEnv, APP_URL: API_ORIGIN.replace(String(API_PORT), String(API_PORT + 10)), DB_DATABASE: path.join(RUN, 'main.sqlite'), LOGS_DB_DATABASE: path.join(RUN, 'logs.sqlite') }
const NEW_PASSWORD = 'N3w!Passw0rd'
const NEW_EMAIL = 'rehema.m@kilimaretail.example'

/** Runs PHP in the test API, the way the API itself writes (inside the organization where it is the organization's). */
function onServer(php: string) {
  execFileSync('php', ['artisan', 'tinker', '--execute', `
    $org = App\\Modules\\Kernel\\Organizations\\Organizations\\Organizations::query()->where('slug', 'kilima-retail')->firstOrFail();
    $rehema = App\\Modules\\Kernel\\Users\\Users\\UsersModel::query()->where('username', 'rehema.m')->firstOrFail();
    ${php}
  `], { cwd: API_DIR, env: API_ENV, stdio: 'pipe' })
}
const requireApp = (on: boolean) => onServer(`App\\Modules\\Kernel\\Organizations\\Organizations\\CurrentOrganization::instance()->run($org, fn () => App\\Modules\\Kernel\\Organizations\\Organizations\\OrganizationSettings::put('require_2fa', '${on ? 'true' : 'false'}'));`)

// the specs share one database: Rehema goes back to how the demo has her for whatever runs after this one
test.afterAll(() => {
  requireApp(false)
  onServer(`
    $rehema->forceFill(['name' => 'Rehema Mrema', 'email' => 'rehema.mrema@kilimaretail.example', 'password' => Illuminate\\Support\\Facades\\Hash::make('password'), 'two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null])->save();
    App\\Modules\\Kernel\\Access\\Auth\\TrustedDeviceModel::query()->where('user_id', $rehema->id)->delete();
  `)
})

/** The code an authenticator app shows now for this key (RFC 6238: 30-second steps, SHA-1, 6 digits). */
function totp(key: string): string {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'
  let bits = ''
  for (const c of key.replace(/\s+/g, '').toUpperCase()) bits += alphabet.indexOf(c).toString(2).padStart(5, '0')
  const secret = Buffer.from(bits.match(/.{8}/g)!.map((b) => parseInt(b, 2)))
  const counter = Buffer.alloc(8)
  counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30_000)))
  const h = createHmac('sha1', secret).update(counter).digest()
  const o = h[h.length - 1] & 0xf
  return String((h.readUInt32BE(o) & 0x7fffffff) % 1_000_000).padStart(6, '0')
}

async function signIn(page: Page) {
  await page.goto('/login')
  await page.getByLabel('Email, phone or username').fill('rehema.m')
  await page.getByLabel('Password', { exact: true }).fill('password')
  await closeKeyboard(page)
  await page.getByRole('button', { name: /^Sign in$/ }).click()
  await page.getByRole('heading', { name: 'Two-step verification' }).waitFor({ timeout: 20_000 })
  // "Remember this device for 30 days" is ticked: this phone becomes a trusted device
  await expect(page.getByLabel('Remember this device for 30 days')).toBeChecked()
  await page.getByRole('textbox', { name: 'Two-step verification 1' }).click()
  await page.keyboard.type('123456')
  await page.waitForURL(/\/(kilima-retail|orgs)/, { timeout: 30_000 })
  if (page.url().includes('/orgs')) await page.getByText('Kilima Retail').first().click()
  await expect(page.getByTestId('home')).toBeVisible({ timeout: 20_000 })
}

const sheet = (page: Page, name: string) => page.getByRole('dialog', { name })
const toastSays = (page: Page, text: string) => expect(page.getByText(text, { exact: true }).first()).toBeVisible()

test('your account: details with a code for a new email, a new password, an authenticator app on this phone, trusted devices', async ({ page }) => {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(e.message))
  await signIn(page)
  await page.goto('/kilima-retail/profile')

  // Your details: a new name saves at once, without the password
  await page.locator('[data-row="details"]').click()
  let details = sheet(page, 'Your details')
  await details.getByLabel('Name', { exact: true }).fill('Rehema A. Mrema')
  await expect(details.getByLabel('Your password')).toHaveCount(0)
  await details.getByRole('button', { name: 'Save', exact: true }).click()
  await toastSays(page, 'Saved')
  await expect(page.getByTestId('profile-top')).toContainText('Rehema A. Mrema')

  // a new email asks for the password, then a code sent to it; nothing changes until the code is typed
  await page.locator('[data-row="details"]').click()
  details = sheet(page, 'Your details')
  await details.getByLabel('Email', { exact: true }).fill(NEW_EMAIL)
  await closeKeyboard(page)
  await details.getByRole('button', { name: 'Send the code' }).click()
  await expect(details.getByText('Type your password to change how you sign in.')).toBeVisible()
  await details.getByLabel('Your password').fill('password')
  await closeKeyboard(page)
  await details.getByRole('button', { name: 'Send the code' }).click()
  const code = sheet(page, 'Enter the code')
  await expect(code.getByText(/We sent a 6-digit code to .+\. Nothing changes until you type it\./)).toBeVisible()
  await expect(page.getByTestId('profile-top')).not.toContainText(NEW_EMAIL)
  await code.locator('input').first().click()
  await page.keyboard.type('123456')
  await toastSays(page, 'Email changed. The old one is told')
  await expect(page.getByTestId('profile-top')).toContainText(NEW_EMAIL)

  // a new password: the rules under it, and the other phones and browsers signed out
  await page.locator('[data-row="password"]').click()
  const pw = sheet(page, 'Password')
  await expect(pw.getByText('At least 8 characters, with upper and lower case letters, a number and a symbol.')).toBeVisible()
  await pw.getByLabel('Current password').fill('password')
  await pw.getByLabel('New password', { exact: true }).fill('weak')
  await pw.getByLabel('Type the new password again').fill('weak')
  await closeKeyboard(page)
  await pw.getByRole('button', { name: 'Change password' }).click()
  await expect(pw.getByText('The new password does not meet every rule yet.')).toBeVisible()
  await pw.getByLabel('New password', { exact: true }).fill(NEW_PASSWORD)
  await pw.getByLabel('Type the new password again').fill(NEW_PASSWORD)
  await closeKeyboard(page)
  await pw.getByRole('button', { name: 'Change password' }).click()
  await toastSays(page, 'Password changed. Your other phones and browsers are signed out')

  // two-step: on by email; an authenticator app is set up on this same phone
  await page.locator('[data-row="twoStep"]').click()
  const two = page.getByTestId('twostep')
  await expect(two.getByTestId('twostep-how')).toHaveText('Code by email')
  await two.getByTestId('use-app').click()
  const key = two.getByTestId('twostep-key')
  const secret = (await key.getByTestId('setup-key').innerText()).trim()
  expect(secret.replace(/\s/g, '').length).toBeGreaterThanOrEqual(16)
  await expect(key.getByTestId('open-authenticator')).toHaveAttribute('href', new RegExp(`^otpauth://totp/.*secret=${secret.replace(/\s/g, '')}`))
  await expect(key.getByRole('img', { name: 'QR code for your authenticator app' })).toHaveCount(0)
  await key.getByRole('button', { name: 'Another device? Show a QR code' }).click()
  await expect(key.getByRole('img', { name: 'QR code for your authenticator app' })).toBeVisible()
  await key.getByRole('button', { name: 'Next' }).click()
  await two.getByTestId('twostep-code').locator('input').first().click()
  await page.keyboard.type(totp(secret))
  const codes = two.getByTestId('recovery-codes')
  await expect(codes.locator('li')).toHaveCount(8)
  await expect(two.getByRole('button', { name: 'Share' })).toBeVisible()
  await two.getByRole('button', { name: 'I have saved them' }).click()
  await toastSays(page, 'Sign-in now asks for your app’s code')
  await expect(two.getByTestId('twostep-how')).toHaveText('Authenticator app')
  await expect(two.getByTestId('stop-app')).toBeVisible()

  // the Owner asks everyone to use an authenticator app: it cannot be stopped here, and the page says why
  requireApp(true)
  await page.reload()
  await expect(two.getByTestId('twostep-required')).toContainText('Kilima Retail asks every user to use an authenticator app, so it stays on')
  await expect(two.getByTestId('stop-app')).toHaveCount(0)
  // new recovery codes ask the password (the new one)
  await two.getByTestId('new-codes').click()
  const ask = sheet(page, 'New recovery codes')
  await ask.getByLabel('Your password').fill('password')
  await closeKeyboard(page)
  await ask.getByRole('button', { name: 'Make new codes' }).click()
  await expect(ask.getByText(/password is incorrect|not right|wrong/i)).toBeVisible()
  await ask.getByLabel('Your password').fill(NEW_PASSWORD)
  await closeKeyboard(page)
  await ask.getByRole('button', { name: 'Make new codes' }).click()
  await expect(codes.locator('li')).toHaveCount(8)
  await two.getByRole('button', { name: 'I have saved them' }).click()

  // and once it is no longer required, stopping asks the password and sign-in goes back to a code by email
  requireApp(false)
  await page.reload()
  await two.getByTestId('stop-app').click()
  const stop = sheet(page, 'Stop using the app?')
  await stop.getByLabel('Your password').fill(NEW_PASSWORD)
  await closeKeyboard(page)
  await stop.getByRole('button', { name: 'Stop using the app' }).click()
  await toastSays(page, 'Sign-in asks for a code by email again')
  await expect(two.getByTestId('twostep-how')).toHaveText('Code by email')

  // trusted devices: this phone marked; Forget all others keeps it
  onServer(`App\\Modules\\Kernel\\Access\\Auth\\TrustedDeviceModel::query()->create(['user_id' => $rehema->id, 'token_hash' => hash('sha256', 'another'), 'device_name' => 'Firefox on macOS', 'ip' => '41.222.180.7', 'last_used_at' => now()->subDays(3), 'expires_at' => now()->addDays(27)]);`)
  await page.goto('/kilima-retail/profile')
  await page.locator('[data-row="trustedDevices"]').click()
  const list = page.getByTestId('devices')
  await expect(list.locator('[data-device]')).toHaveCount(2)
  const mine = list.locator('[data-mine]')
  await expect(mine).toHaveCount(1)
  await expect(mine).toContainText('This phone')
  await list.getByTestId('forget-others').click()
  await expect(page.getByRole('alertdialog')).toContainText('This phone stays trusted.')
  await page.getByRole('alertdialog').getByRole('button', { name: 'Forget them' }).click()
  await toastSays(page, 'Other devices forgotten')
  await expect(list.locator('[data-device]')).toHaveCount(1)
  await expect(list.locator('[data-mine]')).toContainText('This phone')
  expect(problems).toEqual([])
})
