import { closeKeyboard, expect, test, type Page } from './phone-test'
import { ADMIN, OWNER, openAs } from './signIn'
import { said } from './said'
import { API_ORIGIN, API_PORT } from '../../../../web/tests/e2e/env'

/*
 * The organization on the phone, on the real API: the Owner finds Notification rules, Statuses and Locations under
 * Settings; switches a rule off and on and reads how it goes out; makes a location inside a branch, changes it, sees the
 * branch's Delete refused while it holds a location, and deletes the new one. Then saving a location waits for approval
 * for an Admin: the form says "Request to save", the request is sent, and the location stays as it was.
 */
const ORG = 'kilima-retail'
const API = `${API_ORIGIN.replace(String(API_PORT), String(API_PORT + 10))}/api`

const headersOf = async (page: Page) => ({ Authorization: `Bearer ${await page.evaluate(() => localStorage.getItem('bootbox.token') ?? sessionStorage.getItem('bootbox.token'))}`, 'X-Organization': ORG, Accept: 'application/json', 'Content-Type': 'application/json' })
async function call(headers: Record<string, string>, method: string, path: string, body?: unknown) {
  const res = await fetch(`${API}${path}`, { method, headers, body: body === undefined ? undefined : JSON.stringify(body) })
  expect(res.ok, `${method} ${path}: ${res.status}`).toBe(true)
  return res.json()
}
const sheet = (page: Page, name: string | RegExp) => page.getByRole('dialog', { name })

test('the Owner looks after the notification rules, the statuses and the locations; an Admin’s change waits for approval', async ({ page }) => {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(e.message))
  page.on('response', (r) => {
    if (r.url().includes('/api/') && r.status() >= 500) problems.push(`${r.status()} ${r.url()}`)
  })
  await openAs(page, OWNER)
  const owner = await headersOf(page)

  // Settings › Notification rules: a rule switched off is off for this organization, and its sheet says how it goes out
  await page.goto(`/${ORG}/settings`)
  // Security: what requiring two-step verification does, and how many users still have no authenticator app (Rehema)
  await expect(page.getByText('Users without it are asked to set it up before they can continue.')).toBeVisible()
  await expect(page.getByTestId('twostep-lacking')).toHaveText(/^\d+ users? still needs? to\.$/)
  const rows = page.getByTestId('settings-organization')
  await rows.locator('[data-row="notification-rules"]').click()
  const rules = page.getByTestId('notification-rules')
  const rule = rules.locator('[data-rule]').filter({ has: page.locator('[role="switch"]:not([disabled])') }).first()
  const key = (await rule.getAttribute('data-rule'))!
  await rule.getByRole('switch').click()
  await expect(page.getByText('Rule off').first()).toBeVisible()
  const isOn = async () => ((await call(owner, 'GET', '/notifications/rules')).data as { key: string; on: boolean }[]).find((r) => r.key === key)?.on
  expect(await isOn()).toBe(false)
  await rule.locator('button').first().click()
  const ruleSheet = page.getByTestId('rule-sheet')
  await expect(ruleSheet).toContainText('Not sent')
  await expect(ruleSheet.locator('[data-channel]')).toHaveCount(3)
  await ruleSheet.getByRole('switch').click()
  await expect(page.getByText('Rule on').first()).toBeVisible()
  await expect(ruleSheet).not.toContainText('Not sent')
  expect(await isOn()).toBe(true)
  await page.keyboard.press('Escape')
  // sign-in and account messages are always on
  await expect(rules.locator('[data-rule^="auth."] [role="switch"]').first()).toBeDisabled()

  // Settings › Statuses: each workflow's statuses, or the word that no module has one yet
  await page.goto(`/${ORG}/settings`)
  await rows.locator('[data-row="statuses"]').click()
  await expect(page.getByTestId('statuses').locator('[data-status]').first().or(page.getByText('No statuses yet'))).toBeVisible()

  // Settings › Locations: a new one inside Arusha Branch
  await page.goto(`/${ORG}/settings`)
  await rows.locator('[data-row="locations"]').click()
  const list = page.getByTestId('locations')
  await expect(list.locator('[data-location="KR-01"]')).toContainText('Arusha Branch')
  await page.getByTestId('location-new').click()
  const form = sheet(page, said('locations.new'))
  await form.getByTestId('location-name').fill('Moshi Kiosk')
  await form.getByTestId('location-code').fill('KR-77')
  await form.getByTestId('location-inside').click()
  await sheet(page, 'Inside').getByRole('option', { name: 'Arusha Branch' }).click()
  await form.getByTestId('location-save').click()
  await expect(page.getByText(said('locations.created')).first()).toBeVisible()
  const top = page.getByTestId('location-page').getByTestId('record-top')
  await expect(top).toContainText('Moshi Kiosk')
  await expect(top).toContainText('In Arusha Branch')

  // changed: its address
  await page.getByTestId('location-edit').click()
  const edit = sheet(page, 'Edit Moshi Kiosk')
  await edit.getByLabel('Address').fill('Mawenzi Road')
  await edit.getByTestId('location-save').click()
  await expect(page.getByText('Saved').first()).toBeVisible()
  await expect(page.getByTestId('location-page')).toContainText('Mawenzi Road')

  // Arusha Branch holds it now, so its Delete is refused, in the server's words
  await page.getByTestId('location-page').getByText('In Arusha Branch').waitFor()
  await page.goto(`/${ORG}/locations`)
  await list.locator('[data-location="KR-01"]').click()
  await expect(page.getByTestId('location-page')).toContainText('Moshi Kiosk') // inside it
  await page.getByTestId('location-delete').click()
  const refused = page.getByRole('alertdialog')
  await expect(refused).toContainText("Arusha Branch can't be deleted")
  await expect(refused).toContainText('under it')
  await refused.getByRole('button', { name: 'Done' }).click()

  // the Owner's own Delete runs at once
  await page.getByTestId('location-page').getByRole('button', { name: /Moshi Kiosk/ }).click()
  // while the pages slide, the old and the new location page are both there: wait for the new one alone
  await expect(page.getByTestId('location-delete')).toHaveCount(1)
  await page.getByTestId('location-delete').click()
  await page.getByRole('alertdialog').getByRole('button', { name: 'Delete' }).click()
  await expect(page.getByText(said('locations.deleted')).first()).toBeVisible()
  const tree = async () => ((await call(owner, 'GET', '/locations/list?params[tree]=1')).data.data as { name: string; uuid: string }[])
  expect((await tree()).some((l) => l.name === 'Moshi Kiosk')).toBe(false)

  // the Owner makes changing a location wait for approval; an Admin's Save asks for it and changes nothing
  await call(owner, 'POST', '/request-types/actions/Locations.edit/active', { active: true })
  try {
    await openAs(page, ADMIN)
    const arusha = (await tree()).find((l) => l.name === 'Arusha Branch')!
    await page.goto(`/${ORG}/locations/${arusha.uuid}`)
    await page.getByTestId('location-edit').click()
    const asking = sheet(page, 'Edit Arusha Branch')
    await expect(asking.getByTestId('location-waits')).toContainText('waits for approval')
    await asking.getByTestId('location-name').fill('Arusha Branch (renamed)')
    await asking.getByRole('button', { name: 'Request to save' }).click()
    await expect(page.getByText('This needs approval').first()).toBeVisible()
    await closeKeyboard(page)
    await page.getByRole('button', { name: 'Send for approval' }).click()
    await expect(page.getByText('Request sent').first()).toBeVisible()
    await expect(asking).toHaveCount(0)
    expect((await tree()).some((l) => l.name === 'Arusha Branch')).toBe(true)
    expect((await tree()).some((l) => l.name === 'Arusha Branch (renamed)')).toBe(false)
  } finally {
    await call(owner, 'POST', '/request-types/actions/Locations.edit/active', { active: false })
  }
  expect(problems).toEqual([])
})
