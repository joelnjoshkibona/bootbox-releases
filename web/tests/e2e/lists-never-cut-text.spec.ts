import { existsSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { expect, test, type Page } from '@playwright/test'
import { one } from './db'
import { API_ORIGIN, OWNER, OWNER_STATE } from './env'

/*
 * Lists never cut text. The owner reads the core lists at a desk (1200px) and on a phone (390px): nothing in a list
 * card ends in "…" or is clamped, no text runs out of its box, every header cell starts where its column's cells start,
 * and nothing scrolls sideways. Permissions searched for its longest group, one long word ("NotificationSubscriptions"),
 * beside short names: at 1200px the group's column takes the spare width and shows it on one line; at 390px it folds to
 * the meta line, whole. When CI generated the example Tasks module, the owner adds a task with a long name and reads
 * that list too.
 */
const ORG = OWNER.org
const HERE = path.dirname(fileURLToPath(import.meta.url))
const GROUP = 'NotificationSubscriptions'

const TASKS = existsSync(path.join(HERE, '../../src/modules/tasks/module.ts'))
const TASK = 'Count every shelf in the back store before the Monday morning delivery arrives at the branch'
const LISTS: [string, RegExp][] = [
  [`permissions?search=${GROUP}`, /Permissions/],
  ['users', /Users/],
  ['locations', /Locations/],
  ['roles', /Roles/],
  ...(TASKS ? ([['tasks', /Tasks/]] as [string, RegExp][]) : []),
]

/** The example Tasks list starts empty: the owner adds a task with a long name, once. */
async function addLongTask(page: Page): Promise<void> {
  await page.goto(`/${ORG}/tasks`)
  await expect(page.getByRole('heading', { name: 'Tasks' }).first()).toBeVisible({ timeout: 20_000 })
  await page.waitForLoadState('networkidle')
  if (await page.getByLabel(TASK, { exact: true }).count()) return
  await page.getByRole('button', { name: 'New task' }).first().click()
  await page.getByLabel('Name').fill(TASK)
  await page.getByLabel('Description').fill('Before it opens')
  await page.getByRole('dialog').getByRole('button', { name: 'Save', exact: true }).click()
  await expect(page.getByLabel(TASK, { exact: true })).toBeVisible()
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
    const rows = Array.from(card.querySelectorAll<HTMLElement>('[data-list-row]'))
    out.rows += rows.length
    for (const g of [head, ...rows]) {
      for (const c of g ? Array.from(g.children) : []) {
        const d = Math.round(c.getBoundingClientRect().right - edge)
        if (d > 1) out.wide.push(`${(c.textContent ?? '').trim().slice(0, 30)} +${d}px`)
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
    const task = TASKS && one<{ uuid: string }>(`select uuid from tasks where name = '${TASK}' and deleted_at is null`)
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
      if (TASKS) await addLongTask(page)
      for (const [list, heading] of LISTS) {
        const o = await read(page, list, heading)
        const where = `${w}px ${list}`
        expect(o.cards, `${where}: a list card`).toBeGreaterThan(0)
        expect(o.cut, `${where}: text cut with "…" or clamped`).toEqual([])
        expect(o.over, `${where}: text runs out of its box`).toEqual([])
        expect(o.drift, `${where}: a row does not line up with the header`).toEqual([])
        expect(o.wide, `${where}: a cell reaches past the card's edge`).toEqual([])
        expect(o.sideways, `${where}: the page scrolls sideways`).toBeLessThanOrEqual(0)
      }

      // Permissions searched for the long group: every row is in it
      await read(page, `permissions?search=${GROUP}`, /Permissions/)
      const rows = page.locator('main [data-list-row]')
      expect(await rows.count()).toBeGreaterThan(1)
      if (w === 1200) {
        // the names are short, so the Module column takes the spare width and the group sits whole on one line
        const st = await page.evaluate(() => {
          const head = document.querySelector('main [data-list-head]')!
          const i = Array.from(head.children).findIndex((c) => c.textContent?.trim() === 'Module')
          const row = document.querySelector('main [data-list-row]')!
          const cell = row.children[i] as HTMLElement
          const lh = parseFloat(getComputedStyle(cell).lineHeight) || 20
          return { i, col: Math.round(head.children[i]?.getBoundingClientRect().width ?? 0), text: cell?.textContent?.trim(), lines: cell ? cell.getBoundingClientRect().height / lh : 0 }
        })
        expect(st.i, 'the Module column keeps its cell').toBeGreaterThan(0)
        expect(st.text).toBe(GROUP)
        expect(st.col, 'the Module column grew past its min (130px)').toBeGreaterThan(130)
        expect(st.lines, `"${GROUP}" on one line`).toBeLessThan(1.6)
      } else {
        // the group folds to the meta line, or waits in "+N more", and is whole there
        for (const more of await page.locator('main [data-list-row] button').filter({ hasText: /^\+\d+ more$/ }).all()) await more.click()
        for (const t of await page.locator('main .lr-item').allTextContents()) expect(t).toContain(GROUP)
        expect((await page.evaluate(look)).cut).toEqual([])
      }
      expect(problems).toEqual([])
    })
  }
})
