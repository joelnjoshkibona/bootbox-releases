import { expect, test, type Page } from '@playwright/test'
import { one } from './db'
import { API_ORIGIN, GENERATED_TASKS, OWNER, OWNER_STATE } from './env'
import { saying } from './said'

/*
 * Lists never cut text, in any of their three views. The owner reads the core lists at a desk (1200px: the fit table and
 * the full table) and on a phone (390px: cards and the fit table): nothing in a list card ends in "…" or is clamped, no
 * text runs out of its box, every header cell starts where its column's cells start, and the page never scrolls sideways.
 * Permissions searched for its longest group, one long word ("NotificationSubscriptions"), show it whole. What the owner
 * chooses for a list is still there after a reload. When CI generated the example Tasks module, the owner adds a task with
 * a long name and reads that list too.
 */
const ORG = OWNER.org
const GROUP = 'NotificationSubscriptions'

const TASK = 'Count every shelf in the back store before the Monday morning delivery arrives at the branch'
const LISTS: [string, RegExp][] = [
  [`permissions?search=${GROUP}`, /Permissions/],
  ['users', /Users/],
  ['locations', saying('terms.locations')],
  ['roles', /Roles/],
  ...(GENERATED_TASKS ? ([['tasks', /Tasks/]] as [string, RegExp][]) : []),
]

/** The example Tasks list starts empty: the owner adds a task with a long name, once. */
async function addLongTask(page: Page): Promise<void> {
  await page.goto(`/${ORG}/tasks`)
  await expect(page.getByRole('heading', { name: 'Tasks' }).first()).toBeVisible({ timeout: 20_000 })
  await page.waitForLoadState('networkidle')
  if (await page.getByRole('link', { name: TASK, exact: true }).count()) return
  await page.getByRole('button', { name: 'New task' }).first().click()
  await page.getByRole('dialog').getByLabel('Name', { exact: true }).fill(TASK)
  await page.getByLabel('Description').fill('Before it opens')
  await page.getByRole('dialog').getByRole('button', { name: 'Save', exact: true }).click()
  await expect(page.getByRole('link', { name: TASK, exact: true })).toBeVisible()
}

interface Look {
  cards: number
  rows: number
  cut: string[]
  over: string[]
  drift: string[]
  wide: string[]
  sideways: number
}

/** Everything a reader could see cut, overflowing or out of line in the page's list cards. */
function look(): Look {
  const out: Look = { cards: 0, rows: 0, cut: [], over: [], drift: [], wide: [], sideways: 0 }
  for (const card of Array.from(document.querySelectorAll<HTMLElement>('main [data-list-card]'))) {
    out.cards++
    const edge = card.getBoundingClientRect().right
    const head = card.querySelector<HTMLElement>('[data-list-head]')
    // in a table a record is a tbody, whose first line lines up with the header; the full table scrolls inside its card
    const full = !!card.querySelector('[data-view-is=full]')
    const rows = Array.from(card.querySelectorAll<HTMLElement>('[data-list-row]')).map((r) => (r as HTMLTableSectionElement).rows?.[0] ?? r)
    out.rows += rows.length
    for (const g of [head, ...rows]) {
      for (const c of g ? Array.from(g.children) : []) {
        const d = Math.round(c.getBoundingClientRect().right - edge)
        if (d > 1 && !full) out.wide.push(`${(c.textContent ?? '').trim().slice(0, 30)} +${d}px`)
      }
    }
    for (const e of Array.from(card.querySelectorAll<HTMLElement>('*'))) {
      const cs = getComputedStyle(e)
      if (cs.display === 'none') continue
      if (!Array.from(e.childNodes).some((n) => n.nodeType === 3 && n.textContent?.trim())) continue
      const t = (e.textContent ?? '').trim().slice(0, 50)
      // a select's trigger inside a cell is a control, not the list's text
      const clamp = (cs as CSSStyleDeclaration & { webkitLineClamp?: string }).webkitLineClamp
      if ((cs.textOverflow === 'ellipsis' || (clamp && clamp !== 'none')) && !e.closest('[role=combobox]')) out.cut.push(t)
      // the text's own box against the element's: a hit area drawn wider than a chip is not text running out, and a
      // label only a screen reader hears (1px wide) is not on screen
      const box = e.getBoundingClientRect()
      if (box.width <= 1) continue
      const range = document.createRange()
      range.selectNodeContents(e)
      const r = range.getBoundingClientRect()
      if (r.width && (r.right > box.right + 1 || r.left < box.left - 1)) out.over.push(`${t} (${Math.round(r.left)}-${Math.round(r.right)} in ${Math.round(box.left)}-${Math.round(box.right)})`)
    }
    if (head) {
      const hs = Array.from(head.children).map((c) => Math.round(c.getBoundingClientRect().left))
      for (const row of rows) {
        const rs = Array.from(row.children).map((c) => Math.round(c.getBoundingClientRect().left))
        hs.forEach((x, i) => {
          if (rs[i] !== undefined && Math.abs(rs[i] - x) > 1) out.drift.push(`${(head.children[i].textContent ?? '').trim() || `#${i}`} ${x}/${rs[i]}`)
        })
      }
    }
  }
  out.sideways = document.documentElement.scrollWidth - window.innerWidth
  return out
}

type View = 'full' | 'fit' | 'cards'
const NAMES: Record<View, string> = { full: 'Full table', fit: 'Fit table', cards: 'Cards' }
async function choose(page: Page, view: View): Promise<void> {
  await page.getByRole('main').getByTestId('view-btn').first().click()
  await page.getByTestId('view-panel').getByRole('radio', { name: NAMES[view], exact: true }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'Done' }).click()
  await expect(page.locator(`main [data-view-is=${view}]`).first()).toBeVisible()
}

async function read(page: Page, list: string, heading: RegExp): Promise<Look> {
  await page.goto(`/${ORG}/${list}`)
  await expect(page.getByRole('heading', { name: heading }).first()).toBeVisible({ timeout: 20_000 })
  await expect(page.locator('main [data-list-row]').first()).toBeVisible({ timeout: 20_000 })
  // a search in the link: wait until the list shows only what it finds
  const q = new URLSearchParams(list.split('?')[1] ?? '').get('search')
  if (q) await expect.poll(async () => (await page.locator('main [data-list-row]').allTextContents()).every((t) => t.includes(q)), { timeout: 20_000 }).toBe(true)
  await page.evaluate(() => document.fonts.ready)
  return page.evaluate(look)
}

test.describe('lists never cut text', () => {
  test.use({ storageState: OWNER_STATE })

  // the generated module's own journey starts from an empty list
  test.afterAll(async ({ browser }) => {
    const task = GENERATED_TASKS && one<{ uuid: string }>(`select uuid from tasks where name = '${TASK}' and deleted_at is null`)
    if (!task) return
    const page = await browser.newPage({ storageState: OWNER_STATE })
    await page.goto(`/${ORG}`)
    const token = await page.evaluate(() => localStorage.getItem('bootbox.token'))
    const gone = await page.request.delete(`${API_ORIGIN}/api/tasks/${task.uuid}/delete`, { headers: { Authorization: `Bearer ${token}`, 'X-Organization': ORG, Accept: 'application/json' } })
    expect(gone.ok(), await gone.text()).toBe(true)
    await page.close()
  })

  for (const w of [1200, 390]) {
    test(`at ${w}px the core lists show every word whole and line up with their headers`, async ({ page }) => {
      const problems: string[] = []
      page.on('pageerror', (e) => problems.push(e.message))
      await page.setViewportSize({ width: w, height: 900 })
      if (GENERATED_TASKS) await addLongTask(page)
      for (const [list, heading] of LISTS) {
        await read(page, list, heading)
        for (const view of w === 1200 ? (['fit', 'full'] as const) : (['cards', 'fit'] as const)) {
          await choose(page, view)
          const o = await page.evaluate(look)
          const where = `${w}px ${list} (${view})`
          expect(o.rows, `${where}: rows`).toBeGreaterThan(0)
          expect(o.cut, `${where}: text cut with "…" or clamped`).toEqual([])
          expect(o.over, `${where}: text runs out of its box`).toEqual([])
          expect(o.drift, `${where}: a row does not line up with the header`).toEqual([])
          expect(o.wide, `${where}: a cell reaches past the card's edge`).toEqual([])
          expect(o.sideways, `${where}: the page scrolls sideways`).toBeLessThanOrEqual(0)
          expect((await page.locator('main [data-toolbar]').first().boundingBox())!.height, `${where}: the toolbar is one line`).toBeLessThanOrEqual(40)
        }
      }

      // Permissions searched for the long group: every record shows it whole, in its column, on its card or under the row
      await read(page, `permissions?search=${GROUP}`, /Permissions/)
      expect(await page.locator('main [data-list-row]').count()).toBeGreaterThan(1)
      // a pressed one says "Show less", so the next is again the first that is left
      const more = page.locator('main [data-list-row] button').filter({ hasText: /^\+\d+ more$/ })
      while (await more.count()) await more.first().click()
      for (const t of await page.locator('main [data-list-row]').allTextContents()) expect(t).toContain(GROUP)
      expect((await page.evaluate(look)).cut).toEqual([])
      expect(problems).toEqual([])
    })
  }

  test('what a user chooses for a list stays: its columns, their order, the row height and the view', async ({ page }) => {
    await read(page, 'permissions', /Permissions/)
    const heads = async () => (await page.locator('main thead th[scope=col]').allTextContents()).map((x) => x.trim())
    const before = await heads()
    await page.getByRole('main').getByTestId('view-btn').click()
    const panel = page.getByTestId('view-panel')
    await panel.getByRole('checkbox', { name: 'Show Module' }).click()
    await panel.getByRole('button', { name: 'Move Users up' }).click()
    // a plain list starts compact; the owner wants the taller rows
    await expect(panel.getByRole('radio', { name: 'Compact' })).toBeChecked()
    await panel.getByRole('radio', { name: 'Comfortable' }).click()
    await page.getByRole('dialog').getByRole('button', { name: 'Done' }).click()
    const mine = ['Permission', 'Name', 'Users', 'Roles']
    expect(before).not.toEqual(mine)
    await expect.poll(heads).toEqual(mine)
    await page.reload()
    await expect(page.locator('main [data-list-row]').first()).toBeVisible({ timeout: 20_000 })
    await expect.poll(heads).toEqual(mine)
    expect(await page.locator('main tbody tr').first().evaluate((r) => r.getBoundingClientRect().height)).toBeGreaterThan(50)
    await choose(page, 'cards')
    await page.reload()
    await expect(page.locator('main [data-view-is=cards]')).toBeVisible({ timeout: 20_000 })
  })
})
