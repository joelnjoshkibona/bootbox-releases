import { execFileSync } from 'node:child_process'
import path from 'node:path'
import { closeKeyboard, expect, RUN_PREFIX, test, type Page } from './phone-test'
import { API_DIR, API_ORIGIN, API_PORT, RUN_DIR, apiEnv } from '../../../../web/tests/e2e/env'
import { totp } from '../../../../web/tests/e2e/totp'

/*
 * Users and approvals on the phone, as an Admin (Omari) while the Owner made removing a user wait for approval: a user's
 * page (the Owner and yourself cannot be removed; anyone else is asked for, and the page then says it waits), a reset
 * link (not on yourself, not on the Owner above him, and sent to Baraka: he then waits for a new password), a
 * delegation the Owner asked of him accepted on Waiting for you, his own request followed and canceled from My requests,
 * and a colleague asked to approve for him on Delegations, then ended.
 */
const ORG = 'kilima-retail'
const NOTE = 'E2E family visit'
const ASKED = 'Stock count in Arusha'
const RUN = path.join(RUN_DIR, `${RUN_PREFIX}-connected`, 'api')
const API_ENV = { ...process.env, ...apiEnv, APP_URL: API_ORIGIN.replace(String(API_PORT), String(API_PORT + 10)), DB_DATABASE: path.join(RUN, 'main.sqlite'), LOGS_DB_DATABASE: path.join(RUN, 'logs.sqlite') }

/** PHP run inside the demo organization, the way the API runs it. */
function inOrganization(php: string): string {
  return execFileSync('php', ['artisan', 'tinker', '--execute', `
    $org = App\\Modules\\Kernel\\Organizations\\Organizations\\Organizations::query()->where('slug', '${ORG}')->firstOrFail();
    App\\Modules\\Kernel\\Organizations\\Organizations\\CurrentOrganization::instance()->run($org, function () { ${php} });
  `], { cwd: API_DIR, env: API_ENV, stdio: 'pipe', encoding: 'utf8' })
}
const TYPES = 'App\\Modules\\Core\\Approvals\\RequestTypes'
const DELEGATIONS = 'App\\Modules\\Core\\Approvals\\ApprovalDelegations\\ApprovalDelegationsModel'
const USERS = 'App\\Modules\\Kernel\\Users\\Users\\UsersModel'
const BARAKA = { name: 'Baraka Mushi', email: 'baraka.mushi@kilimaretail.example' }

// the Owner switches the removal's approval on, and asks Omari to approve for her next month
test.beforeAll(() => {
  inOrganization(`
    $code = 'Users.removeFromOrganization';
    $type = ${TYPES}\\RequestTypesModel::query()->where('code', $code)->first() ?? ${TYPES}\\Services\\RequestTypesCatalog::make($code);
    $type->update(['status_id' => App\\Modules\\Kernel\\Content\\Statuses\\StatusesModel::ACTIVE]);
    $amina = ${USERS}::query()->where('username', 'amina.j')->firstOrFail();
    $omari = ${USERS}::query()->where('username', 'omari.m')->firstOrFail();
    ${DELEGATIONS}::query()->create(['delegator_user_id' => $amina->id, 'delegate_user_id' => $omari->id, 'valid_from' => now()->addDays(20)->toDateString(), 'valid_to' => now()->addDays(24)->toDateString(), 'reason' => '${NOTE}', 'status' => ${DELEGATIONS}::STATUS_REQUESTED, 'created_by_id' => $amina->id]);
    // a user of the organization for the reset link, so no other journey's user is signed out
    $baraka = ${USERS}::query()->create(['name' => '${BARAKA.name}', 'email' => '${BARAKA.email}', 'username' => 'baraka.m', 'password' => 'password', 'password_set_at' => now(), 'status_id' => App\\Modules\\Kernel\\Content\\Statuses\\StatusesModel::ACTIVE, 'created_by_id' => $amina->id]);
    App\\Modules\\Kernel\\Users\\UserLocations\\UserLocationsModel::query()->create(['user_id' => $baraka->id, 'location_id' => (int) App\\Modules\\Kernel\\Organizations\\Organizations\\CurrentOrganization::instance()->id(), 'role_id' => App\\Modules\\Kernel\\Access\\Roles\\Seeders\\MainRoles::idFor('viewer'), 'is_primary' => true, 'roles' => [], 'created_by_id' => $amina->id]);
  `)
})
// the specs share one database: the removal runs at once again, and the delegation goes
test.afterAll(() => {
  inOrganization(`
    ${TYPES}\\RequestTypesModel::query()->where('code', 'Users.removeFromOrganization')->first()?->update(['status_id' => App\\Modules\\Kernel\\Content\\Statuses\\StatusesModel::INACTIVE]);
    ${DELEGATIONS}::query()->whereIn('reason', ['${NOTE}', '${ASKED}'])->delete();
    $baraka = ${USERS}::query()->where('email', '${BARAKA.email}')->first();
    App\\Modules\\Kernel\\Users\\UserLocations\\UserLocationsModel::query()->where('user_id', $baraka?->id)->delete();
    $baraka?->delete();
  `)
})

async function signInAsOmari(page: Page) {
  await page.goto('/login')
  await page.getByLabel('Email, phone or username').fill('omari.m')
  await page.getByLabel('Password', { exact: true }).fill('password')
  await closeKeyboard(page)
  await page.getByRole('button', { name: /^Sign in$/ }).click()
  await page.getByRole('heading', { name: 'Two-step verification' }).waitFor({ timeout: 20_000 })
  // an authenticator code counts once: a used one waits for the next 30 seconds
  for (let attempt = 0; attempt < 3; attempt++) {
    const answer = page.waitForResponse((r) => r.request().method() === 'POST' && r.url().endsWith('/auth/otp/confirm'), { timeout: 30_000 })
    await page.getByRole('textbox', { name: 'Two-step verification 1' }).click()
    await page.keyboard.type(totp())
    if ((await answer).ok()) break
    test.info().setTimeout(test.info().timeout + 31_000)
    await page.waitForTimeout(30_000 - (Date.now() % 30_000) + 1000)
  }
  await page.waitForURL(/\/(kilima-retail|orgs)/, { timeout: 30_000 })
  if (page.url().includes('/orgs')) await page.getByText('Kilima Retail').first().click()
  await expect(page.getByTestId('home')).toBeVisible({ timeout: 20_000 })
}

const userRow = (page: Page, name: string) => page.locator('[data-user]').filter({ hasText: name })

test('an Admin opens users, asks to remove one, follows and cancels the request, and answers and asks for delegations', async ({ page }) => {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(e.message))
  page.on('response', (r) => {
    if (r.url().includes('/api/') && r.status() >= 500) problems.push(`${r.status()} ${r.url()}`)
  })
  await signInAsOmari(page)

  // the Owner and yourself cannot be removed: the foot says why
  await page.goto(`/${ORG}/users`)
  await userRow(page, 'Amina Juma').click()
  const userPage = page.getByTestId('user-page')
  await expect(userPage.getByTestId('record-top')).toContainText('Amina Juma')
  await expect(page.getByTestId('user-foot')).toHaveText('The Owner can’t be removed.')
  // nor sent a reset link: her main role is above his, and the foot says so
  await expect(page.getByTestId('user-reset')).toBeDisabled()
  await expect(page.getByTestId('user-reset-why')).toHaveText("Amina's main role, Owner, is above yours.")
  await page.goto(`/${ORG}/users`)
  await userRow(page, 'Omari Mwinyi').click()
  await expect(page.getByTestId('user-foot')).toHaveText('This is you.')
  await expect(page.getByTestId('user-reset')).toHaveCount(0)

  // a reset link: what it does is said first; once sent, he waits for a new password, and Users says so
  await page.goto(`/${ORG}/users`)
  await userRow(page, BARAKA.name).click()
  const reset = page.getByTestId('user-reset')
  await expect(reset).toHaveText('Send a reset link')
  await reset.click()
  const confirm = page.getByRole('alertdialog')
  await expect(confirm).toContainText('Send Baraka a link to set a new password?')
  await expect(confirm).toContainText(`can’t sign in until a new password is set from the email to ${BARAKA.email}`)
  await confirm.getByRole('button', { name: 'Send the link' }).click()
  await expect(page.getByText('Baraka can set a new password from the email.').first()).toBeVisible()
  await expect(page.getByTestId('user-status')).toHaveText('Waiting for a new password')
  await expect(page.getByTestId('user-reset-sent')).toContainText(`A link went to ${BARAKA.email}`)
  await expect(reset).toHaveText('Send the link again')
  await page.goto(`/${ORG}/users`)
  await expect(userRow(page, BARAKA.name).getByTestId('user-row-reset')).toHaveText('Waiting for a new password')

  // anyone else: their page, and removing them is asked for while it waits for approval
  await page.goto(`/${ORG}/users`)
  await userRow(page, 'Rehema Mrema').click()
  await expect(userPage.getByTestId('record-top')).toContainText('Rehema Mrema')
  await expect(userPage).toContainText('rehema.m') // how she signs in
  await expect(userPage.getByTestId('user-location').first()).toBeVisible()
  await expect(page.locator('[data-top-action="call"]')).toBeVisible()
  const remove = page.getByTestId('user-remove')
  await expect(remove).toHaveText('Request to remove')
  await remove.click()
  const gate = page.getByRole('dialog').filter({ hasText: 'This needs approval' })
  await expect(gate).toContainText('Rehema Mrema')
  await closeKeyboard(page)
  await gate.getByRole('button', { name: 'Send for approval' }).click()
  await expect(page.getByText('Request sent').first()).toBeVisible()
  await expect(page.getByTestId('user-pending')).toContainText('Removing Rehema Mrema waits for approval')
  await expect(remove).toHaveText('Waiting for approval')
  await expect(remove).toBeDisabled()
  // a request about a user opens the user's page (All, where an Admin sees every request)
  await page.goto(`/${ORG}/approvals?tab=all`)
  await page.locator('[data-testid^="waiting-"]').filter({ hasText: 'Rehema Mrema' }).first().getByRole('button').first().click()
  await expect(userPage.getByTestId('record-top')).toContainText('Rehema Mrema')

  // Waiting for you: the Owner's delegation asked of him, accepted on the spot
  await page.goto(`/${ORG}/approvals`)
  const askedCard = page.getByTestId('delegation-asked').filter({ hasText: NOTE })
  await expect(askedCard).toContainText('Amina Juma asks you to approve for them')
  await askedCard.getByRole('button', { name: 'Accept' }).click()
  await expect(page.getByText('Accepted: you approve for Amina Juma').first()).toBeVisible()
  await expect(askedCard).toHaveCount(0)

  // My requests: his request, at its step; opened, he cancels it
  await page.getByRole('button', { name: /^My requests/ }).or(page.getByRole('tab', { name: /^My requests/ })).first().click()
  const mine = page.locator('[data-request]').filter({ hasText: 'Rehema Mrema' }).first()
  await expect(mine).toContainText('step 1 of 1')
  await mine.click()
  await expect(page.getByTestId('record-top')).toContainText('Rehema Mrema')
  await expect(page.getByText('Approval steps')).toBeVisible()
  const follow = page.getByTestId('request-follow')
  await expect(follow.getByRole('button', { name: 'Send a reminder now' })).toBeVisible()
  await follow.getByRole('button', { name: 'Cancel request' }).click()
  await page.getByRole('alertdialog').getByRole('button', { name: 'Cancel request' }).click()
  await expect(page.getByText('Request canceled').first()).toBeVisible()
  await expect(follow).toHaveCount(0)

  // Delegations, from the Waiting page's header: the Owner's is Accepted; he asks Rehema, then ends it
  await page.goto(`/${ORG}/approvals`)
  await page.getByTestId('waiting-delegations').click()
  const list = page.getByTestId('delegations')
  await expect(list).toContainText('Asked of you')
  await expect(list.locator('[data-delegation]').filter({ hasText: NOTE })).toContainText('Accepted')
  await page.getByTestId('ask-colleague').click()
  const form = page.getByTestId('ask-form')
  await form.locator('[data-user]').filter({ hasText: 'Rehema Mrema' }).click()
  await page.getByTestId('ask-until').click()
  await page.getByTestId('date-sheet').getByRole('button', { name: 'Next month' }).click()
  await page.getByTestId('date-sheet').locator('[data-date$="-15"]').click()
  await form.getByLabel('A note').fill(ASKED)
  await page.getByTestId('ask-send').click()
  await expect(page.getByText('Asked: Rehema Mrema answers in Waiting for you').first()).toBeVisible()
  const ours = list.locator('[data-delegation]').filter({ hasText: ASKED })
  await expect(ours).toContainText('Asked')
  await ours.getByRole('button', { name: 'End' }).click()
  await page.getByRole('alertdialog').getByRole('button', { name: 'End it' }).click()
  await expect(page.getByText('Delegation ended').first()).toBeVisible()
  await expect(ours).toContainText('Ended')

  // Profile has Delegations too
  await page.goto(`/${ORG}/profile`)
  await page.locator('[data-row="delegations"]').click()
  await expect(page.getByTestId('delegations')).toBeVisible()
  expect(problems).toEqual([])
})
