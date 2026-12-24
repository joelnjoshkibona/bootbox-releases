import { coldStart, expect, RUN_PREFIX, test, type Page } from './phone-test'
import { execFileSync } from 'node:child_process'
import path from 'node:path'
import { API_DIR, API_ORIGIN, API_PORT, RUN_DIR, apiEnv } from '../../../../web/tests/e2e/env'

/*
 * The device lock, on the emulator (or in the browser): the owner turns it on (Settings › Lock the app), the next user to open the
 * app chooses a PIN, a cold start asks for it, wrong PINs count down and the fifth signs out. The fingerprint needs
 * the phone's sensor and is not driven here.
 */
const RUN = path.join(RUN_DIR, `${RUN_PREFIX}-connected`, 'api')
const API_ENV = { ...process.env, ...apiEnv, APP_URL: API_ORIGIN.replace(String(API_PORT), String(API_PORT + 10)), DB_DATABASE: path.join(RUN, 'main.sqlite'), LOGS_DB_DATABASE: path.join(RUN, 'logs.sqlite') }

/** The owner's setting, written the way the API writes it (OrganizationSettings::put inside the organization). */
function ownerTurnsLockOn(minutes: number) {
  execFileSync('php', ['artisan', 'tinker', '--execute', `
    $org = App\\Modules\\Kernel\\Organizations\\Organizations\\Organizations::query()->where('slug', 'kilima-retail')->firstOrFail();
    App\\Modules\\Kernel\\Organizations\\Organizations\\CurrentOrganization::instance()->run($org, fn () => App\\Modules\\Kernel\\Organizations\\Organizations\\OrganizationSettings::put('app_lock_minutes', '${minutes}'));
  `], { cwd: API_DIR, env: API_ENV, stdio: 'pipe' })
}

async function signIn(page: Page) {
  await page.goto('/login')
  await page.getByLabel('Email, phone or username').fill('rehema.m')
  await page.getByLabel('Password', { exact: true }).fill('password')
  await page.getByRole('button', { name: /^Sign in$/ }).click()
  await page.getByRole('heading', { name: 'Two-step verification' }).waitFor({ timeout: 20_000 })
  await page.getByRole('textbox', { name: 'Two-step verification 1' }).click()
  await page.keyboard.type('123456')
}
const tap = async (page: Page, pin: string) => {
  for (const d of pin) await page.getByTestId(`pin-key-${d}`).click()
}

// the specs share one database: leave the lock off for whatever runs after this one
test.afterAll(() => ownerTurnsLockOn(0))

test('the lock: choose a PIN, lock, wrong PINs, a cold start, and five wrong sign out', async ({ page: first }) => {
  let page = first
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(e.message))
  ownerTurnsLockOn(1)

  await signIn(page)
  await page.waitForURL(/\/(kilima-retail|orgs)/, { timeout: 30_000 })
  if (page.url().includes('/orgs')) await page.getByText('Kilima Retail').first().click()

  // the owner turned it on and there is no PIN yet: choose one (typed twice; a mismatch starts again)
  let lock = page.getByTestId('lock')
  await expect(page.getByTestId('lock-title')).toHaveText('Choose a PIN', { timeout: 20_000 })
  await tap(page, '1111')
  await expect(page.getByTestId('lock-title')).toHaveText('Type it again')
  await tap(page, '2222')
  await expect(page.getByTestId('lock-message')).toContainText('not the same')
  await expect(page.getByTestId('lock-title')).toHaveText('Choose a PIN')
  await tap(page, '4821')
  await tap(page, '4821')
  await expect(lock).toBeHidden()
  await expect(page.getByTestId('home')).toBeVisible()

  // Profile says who set it, and Lock now locks (opened from the app, not by address: a reload is a cold start)
  await page.getByRole('button', { name: 'Profile' }).first().click()
  await expect(page.getByTestId('lock-row')).toContainText('Set by Kilima Retail: after 1 minute away')
  await page.getByTestId('lock-now').click()
  await expect(page.getByTestId('lock-title')).toHaveText('Bootbox is locked')

  // wrong PINs count down; the right one opens
  await tap(page, '0000')
  await expect(page.getByTestId('lock-message')).toContainText('Wrong PIN. 4 tries left.')
  await tap(page, '4821')
  await expect(lock).toBeHidden()

  // a cold start (the app closed and opened again; in a browser, a reload) asks for the PIN
  page = await coldStart(page)
  page.on('pageerror', (e) => problems.push(e.message))
  lock = page.getByTestId('lock')
  await expect(page.getByTestId('lock-title')).toHaveText('Bootbox is locked', { timeout: 20_000 })
  await tap(page, '4821')
  await expect(lock).toBeHidden()

  // five wrong PINs sign out and forget the PIN
  await page.getByRole('button', { name: 'Profile' }).first().click()
  await page.getByTestId('lock-now').click()
  for (let i = 0; i < 5; i++) {
    await expect(lock).toBeVisible()
    const checked = page.waitForResponse((r) => r.url().includes('/lock/verify'))
    await tap(page, '0000')
    await checked
  }
  await expect(page).toHaveURL(/\/login/, { timeout: 20_000 })
  await expect(lock).toBeHidden()
  expect(problems).toEqual([])
})
