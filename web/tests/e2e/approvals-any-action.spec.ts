import { expect, test } from '@playwright/test'
import { one } from './db'
import { API_ORIGIN, OWNER, OWNER_STATE } from './env'
import { signInToOrganization } from './signIn'

/*
 * An Owner puts an action behind an approval, with no code: switches "Delete" on for locations; an Admin's Delete is then
 * a request; the location is still there until the Owner approves, and gone after.
 */
const ORG = OWNER.org
const NAME = 'Closed Kiosk'
const there = () => one<{ n: number }>(`select count(*) n from locations where name = '${NAME}' and deleted_at is null`)!.n

test('an Owner switches an approval on; an Admin’s delete waits for it and runs once approved', async ({ browser }) => {
  const owner = await (await browser.newContext({ storageState: OWNER_STATE, reducedMotion: 'reduce' })).newPage()
  const problems: string[] = []
  owner.on('pageerror', (e) => problems.push(e.message))
  await owner.goto(`/${ORG}/approval-workflows`)
  const token = await owner.evaluate(() => localStorage.getItem('bootbox.token'))
  const arusha = one<{ type: number; parent: number }>("select t.id type, p.id parent from locations l join location_types t on t.id = l.location_type_id join locations p on p.id = l.parent_id where l.name = 'Arusha Branch'")!
  const made = await owner.request.post(`${API_ORIGIN}/api/locations/create`, {
    headers: { Authorization: `Bearer ${token}`, 'X-Organization': ORG, Accept: 'application/json' },
    data: { name: NAME, code: 'KR-99', location_type_id: arusha.type, parent_id: arusha.parent, status_id: 1 },
  })
  expect(made.ok(), await made.text()).toBe(true)
  const uuid = (await made.json()).data.uuid as string

  const row = owner.locator('main [data-action="Locations.delete"]')
  await expect(row).toContainText('Runs at once')
  await row.getByRole('switch').click()
  await expect(row).toContainText('The owner')
  await expect(row.getByRole('switch')).toBeChecked()

  const omari = await (await browser.newContext({ reducedMotion: 'reduce' })).newPage()
  omari.on('pageerror', (e) => problems.push(e.message))
  await signInToOrganization(omari, { username: 'omari.m', password: 'password' }, { slug: ORG, name: OWNER.orgName })
  await omari.goto(`/${ORG}/locations/${uuid}`)
  await omari.getByRole('button', { name: 'More actions' }).click()
  await omari.getByRole('menuitem', { name: 'Request to delete' }).click()
  await omari.getByRole('dialog').getByRole('button', { name: 'Request to delete' }).click()
  await expect(omari.getByRole('dialog')).toContainText('This needs approval')
  await omari.getByRole('dialog').getByRole('button', { name: 'Send for approval' }).click()
  await expect(omari.getByText('Request sent').first()).toBeVisible()
  expect(there()).toBe(1)

  const request = one<{ uuid: string }>("select r.uuid from requests r join request_types t on t.id = r.request_type_id where t.code = 'Locations.delete' order by r.id desc")!
  await owner.goto(`/${ORG}/approvals/${request.uuid}`)
  await owner.getByRole('button', { name: 'Approve' }).first().click()
  await owner.getByRole('dialog').getByRole('button', { name: 'Approve' }).click()
  await expect(owner.locator('main')).toContainText('It is read-only now.')
  expect(there()).toBe(0)

  // off again: nothing else in the run waits for it
  await owner.goto(`/${ORG}/approval-workflows`)
  await row.getByRole('switch').click()
  await expect(row).toContainText('Runs at once')
  expect(problems).toEqual([])
})
