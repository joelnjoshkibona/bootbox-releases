import { expect, test } from '@playwright/test'
import { one } from './db'
import { API_ORIGIN, OWNER, OWNER_STATE } from './env'
import { signInToOrganization } from './signIn'

/*
 * An Owner puts creating and changing a location behind an approval. An Admin's forms then ask: the change shows what it
 * was and what it becomes, over the form; nothing is saved until the Owner approves, and then it is the Admin's.
 */
const ORG = OWNER.org
const named = (name: string) => one<{ n: number }>(`select count(*) n from locations where name = '${name}' and deleted_at is null`)!.n
const lastRequest = (code: string) => one<{ uuid: string }>(`select r.uuid from requests r join request_types t on t.id = r.request_type_id where t.code = '${code}' order by r.id desc`)!.uuid

test('an Admin’s new location and change to one wait for the Owner', async ({ browser }) => {
  const owner = await (await browser.newContext({ storageState: OWNER_STATE, reducedMotion: 'reduce' })).newPage()
  const problems: string[] = []
  owner.on('pageerror', (e) => problems.push(e.message))
  const flip = async (on: boolean) => {
    await owner.goto(`/${ORG}/approval-workflows`)
    for (const code of ['Locations.create', 'Locations.edit']) {
      const row = owner.locator(`main [data-action="${code}"]`)
      await row.getByRole('switch').click()
      await expect(row).toContainText(on ? 'The owner' : 'Runs at once')
    }
  }
  const approve = async (code: string) => {
    await owner.goto(`/${ORG}/approvals/${lastRequest(code)}`)
    await owner.getByRole('button', { name: 'Approve' }).first().click()
    await owner.getByRole('dialog').getByRole('button', { name: 'Approve' }).click()
    await expect(owner.locator('main')).toContainText('It is read-only now.')
  }
  await flip(true)

  const omari = await (await browser.newContext({ reducedMotion: 'reduce' })).newPage()
  omari.on('pageerror', (e) => problems.push(e.message))
  await signInToOrganization(omari, { username: 'omari.m', password: 'password' }, { slug: ORG, name: OWNER.orgName })

  // a new one, under Arusha Branch
  const arusha = one<{ uuid: string }>("select uuid from locations where name = 'Arusha Branch'")!.uuid
  await omari.goto(`/${ORG}/locations?form=locations.create&lock[parent_id]=${arusha}`)
  await omari.getByRole('textbox', { name: 'Name' }).fill('Asked Kiosk')
  await omari.getByRole('textbox', { name: 'Code' }).fill('KR-98')
  await omari.getByRole('button', { name: 'Request to create' }).click()
  const gate = omari.getByRole('dialog').filter({ hasText: 'This needs approval' })
  await expect(gate.getByTestId('request-changes')).toContainText('Asked Kiosk')
  await gate.getByRole('button', { name: 'Send for approval' }).click()
  await expect(omari.getByText('Request sent').first()).toBeVisible()
  expect(named('Asked Kiosk')).toBe(0)
  await approve('Locations.create')
  expect(named('Asked Kiosk')).toBe(1)

  // a change to it
  const uuid = one<{ uuid: string }>("select uuid from locations where name = 'Asked Kiosk'")!.uuid
  await omari.goto(`/${ORG}/locations/${uuid}?tab=details`)
  await omari.locator('main').getByRole('button', { name: 'Edit' }).first().click()
  await omari.getByRole('textbox', { name: 'Name' }).fill('Approved Kiosk')
  await omari.getByRole('button', { name: 'Request to save' }).click()
  await expect(gate.getByTestId('request-changes')).toContainText('Approved Kiosk')
  await gate.getByRole('button', { name: 'Send for approval' }).click() // the question is above the form, not behind it
  await expect(gate).toHaveCount(0)
  await expect(omari.getByRole('button', { name: 'Request to save' })).toHaveCount(0)
  expect(named('Approved Kiosk')).toBe(0)
  await approve('Locations.edit')
  await expect(owner.getByTestId('request-changes')).toContainText('Asked Kiosk')
  expect(named('Approved Kiosk')).toBe(1)

  await flip(false)
  // gone again: the journeys after this one count what is under Arusha Branch
  const token = await owner.evaluate(() => localStorage.getItem('bootbox.token'))
  const gone = await owner.request.delete(`${API_ORIGIN}/api/locations/${uuid}/delete`, { headers: { Authorization: `Bearer ${token}`, 'X-Organization': ORG, Accept: 'application/json' } })
  expect(gone.ok(), await gone.text()).toBe(true)
  expect(problems).toEqual([])
})
