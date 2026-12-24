import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { api, ApiError } from '@/app/lib/api'
import { describeReason, readLog, resetAppLog } from '@/app/device/log'
import { resetRequestLog } from '@/app/lib/requestLog'

/* A failure on a real phone is followed up from its log: the request is found in the server's log by its id, and nothing the
 * user typed, opened or is called reaches a line that is exported. */
const answer = (status: number, body: unknown = {}) => new Response(JSON.stringify(body), { status })
const lines = async () => (await readLog()).lines.map((l) => `${l.level} ${l.tag} ${l.message}`)

beforeEach(() => {
  resetAppLog()
  resetRequestLog()
})
afterEach(() => vi.unstubAllGlobals())

describe('requests in the app log', () => {
  it('a request the server failed shows its Reference, and the log has the same id and nothing personal', async () => {
    let sent = ''
    vi.stubGlobal('fetch', async (_: string, init: RequestInit) => {
      sent = (init.headers as Record<string, string>)['X-Request-ID']
      return answer(500, { message: 'Server Error' })
    })
    const token = 'a8f3Kq9Zx0'
    const failed = (await api(`/invitations/${token}/accept?name=Amina`, { method: 'POST', body: { name: 'Rehema', amount: 45000 } }).catch((e) => e)) as ApiError
    expect(sent).toMatch(/^[a-z0-9]{8}$/)
    expect(failed.message).toBe(`Server Error Reference ${sent}`)
    const [line] = await lines()
    expect(line).toMatch(new RegExp(`^W api POST /invitations/\\{id\\}/accept 500 \\d+ ms, request ${sent}$`))
    expect(line).not.toMatch(new RegExp(`${token}|Amina|Rehema|45000`))
  })

  it('no signal is a line too, and a screen that refreshes itself does not fill the log', async () => {
    vi.stubGlobal('fetch', async () => Promise.reject(new TypeError('Failed to fetch')))
    await api('/tasks/01JABCDEF/view').catch(() => undefined)
    expect((await lines())[0]).toMatch(/^W api GET \/tasks\/\{id\}\/view no connection \d+ ms, request /)
    vi.stubGlobal('fetch', async () => answer(200))
    for (let i = 0; i < 20; i++) await api('/alerts/bell')
    expect((await lines()).filter((l) => l.includes('/alerts/bell'))).toHaveLength(5) // three, the tenth, the twentieth
  })

  it('an error keeps the way to the app’s own code and loses the values it quotes', () => {
    const e = new TypeError('Cannot save "Amina Mushi" with phone 0700046102')
    e.stack = ['TypeError: x', ...Array.from({ length: 20 }, (_, i) => `    at step${i} (http://127.0.0.1/spa/assets/app.js:1:${100 + i})`)].join('\n')
    const said = describeReason(e)
    expect(said).not.toMatch(/Amina|0700046102/)
    expect(said).toContain('step0 app.js:1:100 < step1 app.js:1:101')
    expect(said).toContain('step14 app.js:1:114')
    expect(describeReason(new TypeError("Cannot read properties of undefined (reading 'uuid')"))).toContain("(reading 'uuid')")
  })
})
