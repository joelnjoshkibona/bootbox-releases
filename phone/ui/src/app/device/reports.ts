import { reactive } from 'vue'
import { appLog, maskValues, onErrorLine, readLog } from '@/app/device/log'
import { DATA_MODE } from '@/app/data'
import { API_URL, apiHooks } from '@/app/lib/api'
import { APP_BUILD, APP_VERSION } from '@/app/lib/native'

/**
 * Error reports: how an error in the app reaches the developer. The product chooses when the app is built
 * (APP_ERROR_REPORTS in phone/.env): `manual` (nothing is sent, the user exports the log), `ask` (the first error asks
 * once, Profile has the switch, nothing is sent before a yes) or `automatic` (sent without asking, and Profile says so).
 *
 * A report goes to the product's own server, or to APP_ERROR_REPORT_URL when it is set. An app with neither (its data
 * stays on the phone, or its server is not the kit's) is `manual` whatever it asked for. A report holds the error, the
 * app's version, the phone's model, the page's pattern and the last lines of the log; it names no user, and the log holds
 * nothing personal. It waits on the phone while there is no connection and never holds up the app.
 */
export type ReportMode = 'manual' | 'ask' | 'automatic'

export interface ErrorReport {
  area: string
  message: string
  times: number
  happened_at: string
  version: string
  build: string
  android: string
  phone: string
  page: string
  request_id: string
  log: string[]
}

const BUILT_MODE = (import.meta.env.VITE_ERROR_REPORTS as ReportMode | undefined) || 'manual'
const BUILT_URL = (import.meta.env.VITE_ERROR_REPORT_URL as string | undefined) || ''

const DAY_MAX = 20
const WAITING_MAX = 50
const LOG_LINES = 200
/** The lines of one report together: fifty of them still fit in the phone's storage. */
const LOG_CHARS = 20_000

const KEY = 'bootbox.error-reports'
interface Kept {
  /** The user's answer in `ask`; null until asked. */
  answer: boolean | null
  waiting: ErrorReport[]
  day: string
  sentToday: number
  /** Each error of this version: how often it happened since it was last sent, and the day that was. */
  seen: Record<string, { times: number; day: string }>
}
const fresh = (): Kept => ({ answer: null, waiting: [], day: '', sentToday: 0, seen: {} })
function read(): Kept {
  try {
    return { ...fresh(), ...(JSON.parse(localStorage.getItem(KEY) ?? '{}') as Partial<Kept>) }
  } catch {
    return fresh()
  }
}
function keep(k: Kept) {
  try {
    localStorage.setItem(KEY, JSON.stringify(k))
  } catch {
    /* the storage is full: this report is lost, the log still has the error */
  }
}

/** What Profile shows and the question reads: `asking` is true while the first error waits for the user's answer. */
export const reports = reactive({ mode: 'manual' as ReportMode, on: false, asking: false })

let where = { mode: BUILT_MODE, url: BUILT_URL }
const address = () => where.url || (DATA_MODE !== 'phone' && !apiHooks.contextHeaders ? `${API_URL}/app-errors` : '')
const pageOf: { read: () => string } = { read: () => '' }

const today = () => new Date().toISOString().slice(0, 10)
/** The same error: its area and words, whatever the time, the request's id or the milliseconds. */
const same = (area: string, message: string) => `${APP_VERSION}-${APP_BUILD} ${area} ${message.replace(/request [\w-]+|\d+ ms/g, '').slice(0, 300)}`

function phoneFacts() {
  const m = /Android ([\d.]+); ([^;)]+?)(?: Build\/|;|\))/.exec(navigator.userAgent)
  return { android: m?.[1] ?? '', phone: m?.[2] ?? '' }
}

async function lastLines(): Promise<string[]> {
  const lines = (await readLog({ limit: LOG_LINES, level: 'D' })).lines
    // an error's words may quote what the user typed; the other lines are the app's own
    .map((l) => `${l.stamp} ${l.level} ${l.tag} ${l.level === 'E' ? maskValues(l.message) : l.message}`)
  let chars = 0
  let from = lines.length
  while (from > 0 && chars + lines[from - 1].length <= LOG_CHARS) chars += lines[--from].length
  return lines.slice(from)
}

/** An error reached the log: keeps a report of it, unless the mode, the user's answer or today's limits say no. */
export async function reportError(area: string, text: string): Promise<void> {
  if (reports.mode === 'manual') return
  if (reports.mode === 'ask' && read().answer === false) return
  const message = maskValues(text).slice(0, 2000)
  const log = await lastLines().catch(() => [])
  const k = read()
  const key = same(area, message)
  const was = k.seen[key] ?? { times: 0, day: '' }
  was.times++
  k.seen[key] = was
  // only this version's errors are counted, and the newest hundred of them
  k.seen = Object.fromEntries(Object.entries(k.seen).filter(([e]) => e.startsWith(`${APP_VERSION}-${APP_BUILD} `)).slice(-100))
  const waiting = k.waiting.find((r) => same(r.area, r.message) === key)
  if (waiting) waiting.times = was.times
  else if (was.day !== today()) {
    k.waiting.push({ area, message, times: was.times, happened_at: new Date().toISOString(), version: APP_VERSION, build: APP_BUILD, ...phoneFacts(), page: pageOf.read(), request_id: /request ([\w-]{8,64})/.exec(message)?.[1] ?? '', log })
    k.waiting = k.waiting.slice(-WAITING_MAX)
  }
  keep(k)
  if (reports.mode === 'ask' && k.answer === null) reports.asking = true
  else soon()
}

let timer: ReturnType<typeof setTimeout> | undefined
const soon = (ms = 2000) => {
  clearTimeout(timer)
  timer = setTimeout(() => void sendWaiting(), ms)
}

let sending = false
/** Sends what waits, oldest first. With no connection, or a server that is down or busy, the rest waits for the next time. */
export async function sendWaiting(): Promise<void> {
  if (sending || !reports.on) return
  sending = true
  let sent = 0
  try {
    for (;;) {
      const k = read()
      if (k.day !== today()) Object.assign(k, { day: today(), sentToday: 0 })
      const r = k.waiting[0]
      if (!r || k.sentToday >= DAY_MAX) break
      const res = await fetch(address(), { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(r) }).catch(() => null)
      if (!res || res.status >= 500 || res.status === 429) {
        appLog.info('reports', `waiting: ${k.waiting.length} (${res ? res.status : 'no connection'})`)
        soon(5 * 60_000)
        break
      }
      // the user may have said no, or another error come in, while it was on its way
      const now = read()
      now.waiting = now.waiting.filter((w) => same(w.area, w.message) !== same(r.area, r.message))
      now.seen[same(r.area, r.message)] = { times: 0, day: today() }
      now.day = k.day
      now.sentToday = k.sentToday + 1
      keep(now)
      if (!res.ok) appLog.info('reports', `refused: ${res.status}`)
      else sent++
      if (!reports.on) break
    }
  } finally {
    sending = false
  }
  if (sent) appLog.info('reports', `sent: ${sent}`)
}

/** The user's answer, from the question or Profile's switch. A no also deletes what waits on the phone. */
export function allowReports(yes: boolean): void {
  if (reports.mode !== 'ask') return
  const k = read()
  k.answer = yes
  if (!yes) Object.assign(k, { waiting: [], seen: {} })
  keep(k)
  reports.on = yes
  reports.asking = false
  appLog.info('reports', yes ? 'allowed by the user' : 'turned off by the user')
  if (yes) soon(0)
}

/** Called once at start-up, after the backend is known. `page` names the open page by its pattern, never its ids. */
export function startReports(page: () => string, built = { mode: BUILT_MODE, url: BUILT_URL }): void {
  where = built
  pageOf.read = page
  reports.mode = address() ? built.mode : 'manual'
  const { answer, waiting } = read()
  reports.on = reports.mode === 'automatic' || (reports.mode === 'ask' && answer === true)
  reports.asking = reports.mode === 'ask' && answer === null && waiting.length > 0
  onErrorLine(reports.mode === 'manual' ? null : (area, message) => void reportError(area, message).catch(() => undefined))
  if (reports.mode === 'manual') return
  window.addEventListener('online', () => soon())
  soon(10_000)
}
