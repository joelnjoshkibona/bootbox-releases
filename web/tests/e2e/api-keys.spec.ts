import { expect, test } from '@playwright/test'
import { API_ORIGIN, moduleOn, OWNER, OWNER_STATE } from './env'

/*
 * API keys, in the browser: the avatar menu opens the page; a new key is shown once, with Copy; another program
 * calls the API with it (GET /api-keys/me answers which key it is, in which organization); a route not opened to keys
 * refuses it; once revoked it is refused.
 */
test.describe('API keys', () => {
  test.skip(!moduleOn('api_keys'), 'API keys is switched off (MODULE_API_KEYS)')
  test.use({ storageState: OWNER_STATE })

  test('a key is made, shown once, used by another program and revoked', async ({ page, request }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' })
    const problems: string[] = []
    page.on('pageerror', (e) => problems.push(e.message))

    await page.goto(`/${OWNER.org}`)
    await page.getByRole('button', { name: 'Account', exact: true }).click()
    await page.getByRole('menuitem', { name: 'API keys', exact: true }).click()
    await page.waitForURL(`**/${OWNER.org}/api-keys`)
    await expect(page.getByRole('heading', { level: 2, name: 'API keys', exact: true })).toBeVisible()

    await page.getByRole('button', { name: 'New key' }).click()
    const dialog = page.getByRole('dialog')
    await dialog.getByLabel('Name').fill('Nightly sync')
    await dialog.getByLabel('Requests a minute').fill('30')
    await dialog.getByRole('button', { name: 'Make key' }).click()
    const made = dialog.getByTestId('api-key-made')
    await expect(made).toContainText('it will not be shown again')
    const secret = ((await made.getByRole('textbox', { name: 'Your new key' }).textContent()) ?? '').trim()
    expect(secret).toMatch(/^\d+\|bbk_/)
    await dialog.getByRole('button', { name: 'I have copied it' }).click()
    await expect(dialog).toBeHidden()

    // listed by how it starts, never the key itself
    const row = page.getByTestId('api-keys').getByRole('listitem').filter({ hasText: 'Nightly sync' })
    await expect(row).toContainText(secret.split('|')[1].slice(0, 12))
    await expect(page.getByText(secret.split('|')[1])).toHaveCount(0)

    // another program, with the key alone (no session, no organization header)
    const headers = { Authorization: `Bearer ${secret}`, Accept: 'application/json' }
    const me = await request.get(`${API_ORIGIN}/api/api-keys/me`, { headers })
    expect(me.status()).toBe(200)
    expect((await me.json()).data).toMatchObject({ name: 'Nightly sync', organization: { name: OWNER.orgName } })
    expect((await request.get(`${API_ORIGIN}/api/users/list`, { headers })).status()).toBe(403)

    await row.getByRole('button', { name: 'Revoke' }).click()
    const confirm = page.getByRole('dialog')
    await confirm.getByRole('textbox').fill('YES')
    await confirm.getByTestId('action-confirm').click()
    await expect(page.getByText('Nightly sync')).toHaveCount(0)
    expect((await request.get(`${API_ORIGIN}/api/api-keys/me`, { headers })).status()).toBe(401)
    expect(problems).toEqual([])
  })

  test('New key waits for the routes, and a dialog taller than the window scrolls its last field clear of the footer', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' })
    // the list (with the routes open to keys) answers late: New key waits for it
    let release!: () => void
    const held = new Promise<void>((r) => (release = r))
    await page.route('**/api/api-keys', async (route) => {
      if (route.request().method() === 'GET') await held
      await route.continue()
    })
    await page.setViewportSize({ width: 1280, height: 330 })
    await page.goto(`/${OWNER.org}/api-keys`)
    const newKey = page.getByTestId('api-keys-new')
    await expect(newKey).toBeDisabled()
    release()
    await expect(newKey).toBeEnabled()
    await newKey.click()

    const dialog = page.getByRole('dialog')
    await expect(dialog.getByLabel('Name')).toBeVisible()
    // taller than the window, so the panel scrolls; its last field, scrolled to, is not under the footer
    const panel = page.locator('[data-testid=app-dialog]')
    expect(await panel.evaluate((el) => el.scrollHeight > el.clientHeight + 40)).toBe(true)
    const last = dialog.getByLabel('Requests a minute') // the form's last row, below the routes
    await panel.evaluate((el) => el.scrollTo(0, el.scrollHeight)) // scrolled to its end, as a user would
    const hit = await last.evaluate((el) => {
      const r = el.getBoundingClientRect()
      const at = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2)
      return !!at && (el === at || el.contains(at))
    })
    expect(hit).toBe(true)
    const [field, footer] = await Promise.all([last.boundingBox(), dialog.getByTestId('dialog-footer').boundingBox()])
    expect(field!.y + field!.height).toBeLessThanOrEqual(footer!.y)
  })
})
