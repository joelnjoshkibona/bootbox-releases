import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { appLog, onErrorLine, resetAppLog } from '@/app/device/log'
import { allowReports, reports, sendWaiting, startReports, type ErrorReport } from '@/app/device/reports'

/* What leaves the phone is the product's choice and the user's consent: nothing before a yes, nothing after a no, and
 * never what the user typed. */
let sent: ErrorReport[] = []
let online = true
const settle = async () => {
  await new Promise((r) => setTimeout(r, 5))
  await sendWaiting()
}
const start = (mode: 'manual' | 'ask' | 'automatic') => startReports(() => 'tasks-view', { mode, url: '' })

beforeEach(() => {
  localStorage.clear()
  resetAppLog()
  sent = []
  online = true
  vi.stubGlobal('fetch', async (url: string, init: RequestInit) => {
    if (!online) throw new TypeError('Failed to fetch')
    expect(url).toMatch(/\/app-errors$/)
    expect(Object.keys(init.headers as object)).not.toContain('Authorization')
    sent.push(JSON.parse(String(init.body)) as ErrorReport)
    return new Response('{}', { status: 201 })
  })
})
afterEach(() => {
  onErrorLine(null)
  vi.unstubAllGlobals()
})

describe('error reports', () => {
  it('by hand: an error stays on the phone', async () => {
    start('manual')
    appLog.error('js', 'TypeError: boom')
    await settle()
    expect(sent).toEqual([])
    expect(localStorage.getItem('bootbox.error-reports')).toBeNull()
  })

  it('ask: nothing goes before a yes, the error that raised the question goes with it, and off deletes what waits', async () => {
    start('ask')
    appLog.error('js', 'TypeError: first')
    await settle()
    expect(reports.asking).toBe(true)
    expect(sent).toEqual([])

    allowReports(true)
    await settle()
    expect(sent.map((r) => r.message)).toEqual(['TypeError: first'])

    online = false
    appLog.error('js', 'TypeError: second')
    await settle()
    allowReports(false)
    online = true
    start('ask') // the app is opened again
    appLog.error('js', 'TypeError: third')
    await settle()
    expect(sent).toHaveLength(1)
    expect(reports.asking).toBe(false) // asked once, never again
  })

  it('automatic: waits for the connection, says how often, goes once a day, and masks what the user typed', async () => {
    start('automatic')
    online = false
    appLog.error('php', 'QueryException at Connection.php:824: General error: 1 no such table (Connection: sqlite, SQL: insert into tasks (title) values (Rehema Mrema))')
    for (let i = 0; i < 3; i++) appLog.error('js', 'TypeError: cannot save "Amina Mushi" 0700046102')
    await settle()
    expect(sent).toEqual([])
    online = true
    await settle()
    expect(sent).toHaveLength(2)
    expect(JSON.stringify(sent)).not.toMatch(/Amina|Rehema|0712/) // neither the message nor the log lines
    expect(sent[1]).toMatchObject({ area: 'js', times: 3, page: 'tasks-view' })
    expect(sent[1].message).toBe('TypeError: cannot save “…” …')

    appLog.error('js', 'TypeError: cannot save "Omari Said" 0700060120') // the same error, another name
    await settle()
    expect(sent).toHaveLength(2)
  })

  it('a phone in a bad way sends at most twenty a day', async () => {
    start('automatic')
    for (let i = 0; i < 30; i++) appLog.error('js', `TypeError: broken part ${'abcdefghijklmnopqrstuvwxyz0123'[i]}`)
    await settle()
    expect(sent).toHaveLength(20)
  })
})
