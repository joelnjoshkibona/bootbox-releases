import { execFileSync } from 'node:child_process'
import path from 'node:path'
import { closeKeyboard, cutText, expect, RUN_PREFIX, test, type Page } from './phone-test'
import { API_DIR, API_ORIGIN, API_PORT, RUN_DIR, apiEnv } from '../../../../web/tests/e2e/env'
import { totp } from '../../../../web/tests/e2e/totp'

/*
 * Lists never cut text, on a 390px phone. A user, a location and a notification have very long names (one word in them
 * longer than a row is wide), and a delegation from that user waits for the Owner. The Owner goes through the core
 * screens with lists: on each, no text ends in "…" or is clamped, none runs out of its box or past the screen's edge,
 * nothing scrolls sideways, and the long names are there whole. Only the one-line bars (the top bar, a sheet's title)
 * keep their line.
 */
test.use({ viewport: { width: 390, height: 844 } })

const ORG = 'kilima-retail'
const WORD = 'Wauzajiwavifaavyaujenziwamsokonimkuu' // no space to break at
const USER = `Mwanaisha Abdallah ${WORD} General Traders and Hardware Suppliers`
const PLACE = `Kilima ${WORD} branch at the central market roundabout, beside the bus stand`
const TITLE = `A delivery for ${USER} is waiting at the counter`
const BODY = `It came this morning with ${WORD} paperwork; count it with the driver, sign the note and put the boxes in the store before the shop opens.`
const EMAIL = 'mwanaisha.long@kilimaretail.example'

const RUN = path.join(RUN_DIR, `${RUN_PREFIX}-connected`, 'api')
const API_ENV = { ...process.env, ...apiEnv, APP_URL: API_ORIGIN.replace(String(API_PORT), String(API_PORT + 10)), DB_DATABASE: path.join(RUN, 'main.sqlite'), LOGS_DB_DATABASE: path.join(RUN, 'logs.sqlite') }
const USERS = 'App\\Modules\\Kernel\\Users\\Users\\UsersModel'
const LOCATIONS = 'App\\Modules\\Kernel\\Places\\Locations\\LocationsModel'
const USER_LOCATIONS = 'App\\Modules\\Kernel\\Users\\UserLocations\\UserLocationsModel'
const DELEGATIONS = 'App\\Modules\\Core\\Approvals\\ApprovalDelegations\\ApprovalDelegationsModel'
const NOTIFICATIONS = 'App\\Modules\\Kernel\\Messages\\Notifications\\NotificationsModel'
const STATUSES = 'App\\Modules\\Kernel\\Content\\Statuses\\StatusesModel'

/** PHP run inside the demo organization, the way the API runs it. */
function inOrganization(php: string): string {
  return execFileSync('php', ['artisan', 'tinker', '--execute', `
    $org = App\\Modules\\Kernel\\Organizations\\Organizations\\Organizations::query()->where('slug', '${ORG}')->firstOrFail();
    App\\Modules\\Kernel\\Organizations\\Organizations\\CurrentOrganization::instance()->run($org, function () use ($org) { ${php} });
  `], { cwd: API_DIR, env: API_ENV, stdio: 'pipe', encoding: 'utf8' })
}

test.beforeAll(() => {
  inOrganization(`
    $amina = ${USERS}::query()->where('username', 'amina.j')->firstOrFail();
    $place = ${LOCATIONS}::query()->create(['name' => '${PLACE}', 'code' => 'KR-LONG', 'parent_id' => $org->id, 'location_type_id' => App\\Modules\\Kernel\\Places\\LocationTypes\\LocationTypesModel::query()->where('code', 'BR')->value('id'), 'status_id' => ${STATUSES}::ACTIVE, 'created_by_id' => $amina->id]);
    $user = ${USERS}::query()->create(['name' => '${USER}', 'email' => '${EMAIL}', 'username' => 'mwanaisha.long', 'password' => 'password', 'password_set_at' => now(), 'status_id' => ${STATUSES}::ACTIVE, 'created_by_id' => $amina->id]);
    ${USER_LOCATIONS}::query()->create(['user_id' => $user->id, 'location_id' => $place->id, 'role_id' => App\\Modules\\Kernel\\Access\\Roles\\Seeders\\MainRoles::idFor('viewer'), 'is_primary' => true, 'roles' => [], 'created_by_id' => $amina->id]);
    ${DELEGATIONS}::query()->create(['delegator_user_id' => $user->id, 'delegate_user_id' => $amina->id, 'valid_from' => now()->addDays(30)->toDateString(), 'valid_to' => now()->addDays(34)->toDateString(), 'reason' => '${BODY}', 'status' => ${DELEGATIONS}::STATUS_REQUESTED, 'created_by_id' => $user->id]);
    ${NOTIFICATIONS}::factory()->create(['recipient_user_id' => $amina->id, 'recipient_email' => $amina->email, 'location_id' => $org->id, 'subject' => '${TITLE}', 'body_text' => '${BODY}', 'body_html' => null, 'status_id' => ${STATUSES}::ACTIVE, 'dispatch_status' => 'sent', 'sent_at' => now()]);
  `)
})
// the specs share one database: what this one made goes
test.afterAll(() => {
  inOrganization(`
    $user = ${USERS}::query()->where('email', '${EMAIL}')->first();
    ${DELEGATIONS}::query()->where('delegator_user_id', $user?->id)->delete();
    ${USER_LOCATIONS}::query()->where('user_id', $user?->id)->delete();
    $user?->delete();
    ${LOCATIONS}::query()->where('code', 'KR-LONG')->first()?->delete();
    ${NOTIFICATIONS}::query()->where('subject', '${TITLE}')->delete();
  `)
})

async function signInAsOwner(page: Page) {
  await page.goto('/login')
  await page.getByLabel('Email, phone or username').fill('amina.j')
  await page.getByLabel('Password', { exact: true }).fill('password')
  await closeKeyboard(page)
  await page.getByRole('button', { name: /^Sign in$/ }).click()
  await page.getByRole('heading', { name: 'Two-step verification' }).waitFor({ timeout: 30_000 })
  for (let attempt = 0; attempt < 3; attempt++) {
    const answer = page.waitForResponse((r) => r.url().endsWith('/auth/otp/confirm') && r.request().method() === 'POST')
    await page.getByRole('textbox', { name: 'Two-step verification 1' }).click()
    await page.keyboard.type(totp())
    if ((await answer).ok()) break
    test.info().setTimeout(test.info().timeout + 31_000)
    await page.waitForTimeout(30_000 - (Date.now() % 30_000) + 1000) // a code is taken once per 30 seconds
    await page.getByRole('textbox', { name: 'Two-step verification 1' }).fill('')
  }
  await page.waitForURL(new RegExp(`/(${ORG}|orgs)`), { timeout: 30_000 })
  if (page.url().includes('/orgs')) await page.getByText('Kilima Retail').first().click()
  await expect(page.getByTestId('home')).toBeVisible({ timeout: 30_000 })
}

/** Nothing on the screen is cut, and each of `whole` is there in full. */
async function nothingCut(page: Page, screen: string, whole: string[] = []) {
  await page.waitForLoadState('networkidle')
  for (const text of whole) await expect(page.getByText(text).first(), `${screen}: "${text.slice(0, 30)}…" shown whole`).toBeVisible({ timeout: 20_000 })
  const found = await cutText(page)
  expect(found.cut, `${screen}: text cut with "…" or clamped`).toEqual([])
  expect(found.over, `${screen}: text out of its box`).toEqual([])
  expect(found.wide, `${screen}: past the screen's edge`).toEqual([])
  expect(found.sideways, `${screen}: scrolls sideways`).toEqual([])
}

test('the Owner reads every core list on a 390px phone and no long name is cut', async ({ page }) => {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(e.message))
  await signInAsOwner(page)
  await nothingCut(page, 'Home')

  await page.goto(`/${ORG}/notifications`)
  await page.getByRole('tab', { name: 'All', exact: true }).click()
  await nothingCut(page, 'Notifications', [TITLE, BODY])

  await page.goto(`/${ORG}/users`)
  await nothingCut(page, 'Users', [USER])
  await page.locator('[data-user]').filter({ hasText: USER }).click()
  await nothingCut(page, 'A user', [PLACE]) // the user's locations

  await page.goto(`/${ORG}/locations`)
  await nothingCut(page, 'Locations', [PLACE])
  await page.getByTestId('locations').getByText(PLACE, { exact: true }).click()
  await nothingCut(page, 'A location', [USER]) // the users here

  await page.goto(`/${ORG}/approvals`)
  await nothingCut(page, 'Waiting for you', [USER])
  await page.goto(`/${ORG}/delegations`)
  await nothingCut(page, 'Delegations', [USER])

  for (const [screen, to] of [
    ['Help', 'help'],
    ['Profile', 'profile'],
    ['Settings', 'settings'],
    ['Notification rules', 'settings/notification-rules'],
    ['Statuses', 'settings/statuses'],
    ['Notification settings', 'notification-settings'],
    ['Trusted devices', 'profile/trusted-devices'],
    ['Licenses', 'licenses'],
  ]) {
    await page.goto(`/${ORG}/${to}`)
    await nothingCut(page, screen)
  }
  expect(problems).toEqual([])
})
