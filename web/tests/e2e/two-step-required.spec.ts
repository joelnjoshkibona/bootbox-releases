import { execFileSync } from 'node:child_process'
import { readFileSync } from 'node:fs'
import { expect, test, type Page } from '@playwright/test'
import { clearRateLimits } from './db'
import { curtainOpen } from './curtain'
import { API_DIR, API_ORIGIN, OWNER, VIEWER, apiEnv } from './env'
import { signInWithCode } from './signIn'
import { totp } from './totp'

/*
 * An organization that asks every user to use an authenticator app. Kilima Retail's Owner switches it on; Rehema, who
 * signs in with a password and an emailed code and has no app, meets the setup step before anything else of the
 * organization, outside the shell: the page she asked for waits, and the server refuses the organization's data to
 * any client meanwhile. She scans the key, types the app's code, saves her recovery codes and lands on that page,
 * where stopping the app is not offered. When her app is gone again while she works, the server's refusal brings the
 * step back at once.
 */
const ORG = { slug: OWNER.org, name: OWNER.orgName }

/** Runs PHP in the test API, the way the API itself writes (inside the organization where it is the organization's). */
function onServer(php: string) {
  execFileSync('php', ['artisan', 'tinker', '--execute', `
    $org = App\\Modules\\Kernel\\Organizations\\Organizations\\Organizations::query()->where('slug', '${ORG.slug}')->firstOrFail();
    $rehema = App\\Modules\\Kernel\\Users\\Users\\UsersModel::query()->where('username', '${VIEWER.username}')->firstOrFail();
    ${php}
  `], { cwd: API_DIR, env: { ...process.env, ...apiEnv }, stdio: 'pipe' })
}
const requireApp = (on: boolean) => onServer(`App\\Modules\\Kernel\\Organizations\\Organizations\\CurrentOrganization::instance()->run($org, fn () => App\\Modules\\Kernel\\Organizations\\Organizations\\OrganizationSettings::put('require_2fa', '${on ? 'true' : 'false'}'));`)
const removeRehemasApp = () => onServer(`
  $rehema->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null])->save();
  App\\Modules\\Kernel\\Access\\Auth\\TrustedDeviceModel::query()->where('user_id', $rehema->id)->delete();
`)

// the specs share one database: the requirement goes off and Rehema back to signing in with an emailed code
test.afterAll(() => {
  requireApp(false)
  removeRehemasApp()
})

/** Page errors, and any refused API answer other than the organization waiting for the app and the wrong code typed on purpose (with the browser's own line for each). */
function watch(page: Page): string[] {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(`pageerror: ${e.message}`))
  page.on('response', async (r) => {
    if (!r.url().includes('/api/') || r.status() < 400) return
    const body = await r.json().catch(() => null)
    const waitsForApp = r.status() === 403 && body?.reason === 'two_step_required'
    const wrongCode = r.status() === 422 && r.url().endsWith('/profile/two-factor/confirm')
    if (!waitsForApp && !wrongCode) problems.push(`${r.status()} ${r.url()}`)
  })
  page.on('console', (m) => {
    if (m.type() !== 'error' && m.type() !== 'warning') return
    if (/Failed to load resource: .* (403|422)/.test(m.text())) return // the answers above, as the browser logs them
    problems.push(`${m.type()}: ${m.text()}`)
  })
  return problems
}

test('a user without an authenticator app sets one up before the organization opens', async ({ browser }) => {
  clearRateLimits()
  requireApp(true)
  const context = await browser.newContext({ storageState: { cookies: [], origins: [] }, acceptDownloads: true })
  await context.grantPermissions(['clipboard-read', 'clipboard-write'])
  const page = await context.newPage()
  const problems = watch(page)

  // Rehema signs in as always (password, emailed code) and opens Kilima Retail: the step comes first
  await signInWithCode(page, VIEWER)
  const chooser = page.getByRole('heading', { name: 'Choose an organization' })
  if (await chooser.isVisible()) await page.getByText(ORG.name).first().click()
  const step = page.getByTestId('two-step-required')
  await expect(page.getByRole('heading', { name: 'Set up two-step verification' })).toBeVisible({ timeout: 30_000 })
  await expect(page).toHaveURL(new RegExp(`/${ORG.slug}/two-step`))
  await expect(step).toContainText(`${ORG.name} asks every user to use an authenticator app. Set it up now to continue.`)
  // outside the shell: no sidebar, no top bar search; Sign out is the way out
  await expect(page.locator('aside nav, [data-sidebar]')).toHaveCount(0)
  await expect(page.getByRole('searchbox')).toHaveCount(0)
  await expect(step.getByRole('button', { name: 'Sign out' })).toBeVisible()

  // the page she asks for waits behind the step, and the server keeps the organization's data from any client meanwhile
  await page.goto(`/${ORG.slug}/profile`)
  await expect(page.getByRole('heading', { name: 'Set up two-step verification' })).toBeVisible({ timeout: 30_000 })
  await expect.poll(() => new URL(page.url()).searchParams.get('redirect')).toBe(`/${ORG.slug}/profile`)
  const token = await page.evaluate(() => localStorage.getItem('bootbox.token') ?? sessionStorage.getItem('bootbox.token'))
  const refused = await page.request.get(`${API_ORIGIN}/api/menus/mine`, { headers: { Authorization: `Bearer ${token}`, 'X-Organization': ORG.slug, Accept: 'application/json' } })
  expect(refused.status()).toBe(403)
  expect((await refused.json()).reason).toBe('two_step_required')
  await curtainOpen(page)
  await page.screenshot({ path: test.info().outputPath('two-step-required.png') })

  // 1. the key under the QR code (Copy puts it on the clipboard), 2. the app's code, Turn on
  await expect(step.getByRole('img', { name: 'QR code for your authenticator app' })).toBeVisible()
  // shown in groups of four to type it, copied whole
  const key = (await step.getByTestId('setup-key').textContent())!.replace(/\s/g, '')
  await step.getByRole('button', { name: 'Copy' }).click()
  expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(key)
  // a wrong code says so and empties the boxes
  await page.getByLabel('Digit 1').click()
  await page.keyboard.type(totp(key, Date.now() - 5 * 60_000))
  await expect(step.getByRole('alert')).toBeVisible()
  await expect(page.getByLabel('Digit 1')).toHaveValue('')
  const confirmed = page.waitForResponse((r) => r.url().endsWith('/profile/two-factor/confirm') && r.ok())
  await page.getByLabel('Digit 1').click()
  await page.keyboard.type(totp(key))
  await confirmed

  // the recovery codes, once: Copy, Download, I have saved them, which opens the page she asked for
  await expect(page.getByRole('heading', { name: 'Your recovery codes' })).toBeVisible()
  await expect(step.getByTestId('recovery-codes').locator('li')).toHaveCount(8)
  await page.screenshot({ path: test.info().outputPath('two-step-required-codes.png') })
  const download = page.waitForEvent('download')
  await step.getByRole('button', { name: 'Download' }).click()
  const file = await (await download).path()
  expect(readFileSync(file, 'utf8').trim().split('\n')).toHaveLength(8)
  await step.getByRole('button', { name: 'I have saved them' }).click()
  await expect(page).toHaveURL(new RegExp(`/${ORG.slug}/profile$`), { timeout: 30_000 })

  // on her Profile the app cannot be stopped while the organization asks for it, and the page says why
  const card = page.getByTestId('two-step')
  await expect(card).toContainText('Authenticator app')
  await expect(card.getByRole('button', { name: 'Stop using the app' })).toHaveCount(0)
  await expect(card.getByTestId('two-step-required')).toContainText(`${ORG.name} asks every user to use an authenticator app, so it stays on.`)

  // her app is gone while she works (an Owner reset it): the next request is refused and the step is back
  removeRehemasApp()
  await page.getByRole('complementary', { name: 'Main navigation' }).getByRole('button', { name: 'Dashboard' }).click()
  await expect(page.getByRole('heading', { name: 'Set up two-step verification' })).toBeVisible({ timeout: 30_000 })
  await expect(page).toHaveURL(new RegExp(`/${ORG.slug}/two-step`))

  await context.close()
  expect(problems).toEqual([])
})
