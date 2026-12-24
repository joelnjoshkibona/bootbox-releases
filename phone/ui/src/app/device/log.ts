import { APP_BUILD, APP_VERSION, IS_APP, nativeCall } from '@/app/lib/native'
import { reactive } from 'vue'

/**
 * The app's own log (B4; plugin blutrixx/nativephp-device-utils, AppLog.*). Native code keeps a text file on the phone
 * (three files of 400 KB) that works when the web view or PHP is dead, records crashes, and writes the start line itself
 * ("start 0.3.1 (build 12), Android 12, Telpo M1K, en-GB, Africa/Dar_es_Salaam"). The user exports it and chooses where it
 * goes. The app sends only error reports, and only as the product chose (app/device/reports.ts).
 *
 * RULE: never write personal content (names, notes, amounts, PINs, tokens, coordinates). Times, counts, codes and names of
 * processes only. Outside the app (a browser, the tests) the same lines are kept in memory so the screens work the same.
 */
export type Level = 'D' | 'I' | 'W' | 'E'

export interface LogLine {
  /** `2026-11-08 09:43:48.123` */
  stamp: string
  day: string
  clock: string
  level: Level
  /** The area: `app`, `update`, `lock`, `insets`, `js`, `php`, `sync` … */
  tag: string
  message: string
}
export interface LogRead {
  lines: LogLine[]
  total: number
  errors: number
}
export interface Crash {
  crashed: boolean
  at?: string
  what?: string
}

const LINE = /^(\d{4}-\d\d-\d\d) (\d\d:\d\d:\d\d)\.\d{3} ([DIWEF]) (\S+) ([\s\S]*)$/

/** One stored line as the screens read it, or null for a header or a blank line. 'F' (fatal) is shown as an error. */
export function parseLine(raw: string): LogLine | null {
  const m = LINE.exec(raw)
  if (!m) return null
  return { stamp: `${m[1]} ${m[2]}`, day: m[1], clock: m[2], level: m[3] === 'F' ? 'E' : (m[3] as Level), tag: m[4], message: m[5] }
}

const RANK: Record<Level, number> = { D: 0, I: 1, W: 2, E: 3 }
const pad = (n: number, w = 2) => String(n).padStart(w, '0')
const stamp = (d = new Date()) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}.${pad(d.getMilliseconds(), 3)}`

/** The in-memory log used outside the app. */
const memory: string[] = []
const MEMORY_MAX = 800

/** What the Logs screen shows over the user's header and what the app knows about itself. */
export const logState = reactive({ detail: false })

let queue: { level: Level; tag: string; message: string }[] = []
let timer: ReturnType<typeof setTimeout> | undefined

export async function flush(): Promise<void> {
  if (timer !== undefined) {
    clearTimeout(timer)
    timer = undefined
  }
  if (!queue.length) return
  const entries = queue.splice(0, 200)
  if (!IS_APP) {
    for (const e of entries) memory.push(`${stamp()} ${e.level} ${e.tag} ${e.message}`)
    if (memory.length > MEMORY_MAX) memory.splice(0, memory.length - MEMORY_MAX)
    return
  }
  await nativeCall('AppLog.Write', { entries })
}

/** Told of every error line as it is written (the error reports, app/device/reports.ts). */
let errorListener: ((tag: string, message: string) => void) | null = null
export const onErrorLine = (fn: typeof errorListener) => void (errorListener = fn)

function add(level: Level, tag: string, message: string) {
  queue.push({ level, tag: tag.replace(/\s+/g, '-'), message: String(message).slice(0, 2000) })
  if (level === 'E') errorListener?.(tag, String(message))
  if (level === 'E' || !IS_APP) void flush()
  else if (timer === undefined) timer = setTimeout(() => void flush(), 2000)
}

export const appLog = {
  debug: (tag: string, message: string) => add('D', tag, message),
  info: (tag: string, message: string) => add('I', tag, message),
  warn: (tag: string, message: string) => add('W', tag, message),
  error: (tag: string, message: string) => add('E', tag, message),
}

/** The latest lines, oldest first, from `level` up. */
export async function readLog(opts: { limit?: number; level?: Level } = {}): Promise<LogRead> {
  await flush()
  const level = opts.level ?? 'D'
  const limit = opts.limit ?? 500
  if (!IS_APP) {
    const all = memory.map(parseLine).filter((l): l is LogLine => l !== null)
    return { lines: all.filter((l) => RANK[l.level] >= RANK[level]).slice(-limit), total: all.length, errors: all.filter((l) => l.level === 'E').length }
  }
  const r = await nativeCall<{ entries?: string[]; total?: number; errors?: number; detail?: boolean }>('AppLog.Read', { limit, level })
  logState.detail = !!r?.detail
  const lines = (r?.entries ?? []).map(parseLine).filter((l): l is LogLine => l !== null)
  return { lines, total: r?.total ?? lines.length, errors: r?.errors ?? lines.filter((l) => l.level === 'E').length }
}

export async function clearLog(): Promise<void> {
  queue = []
  if (!IS_APP) {
    memory.length = 0
    memory.push(`${stamp()} I app log cleared by the user`) // as the app's native log does
    return
  }
  await nativeCall('AppLog.Clear')
}

/**
 * What runs before an export and before each refresh of the open log, so the log holds everything up to now: a module
 * copies what native code kept apart into the log here. Each one is given 3 s; one that fails or hangs never blocks.
 */
const beforeExport: (() => Promise<unknown>)[] = []
export const onBeforeExport = (fn: () => Promise<unknown>) => void beforeExport.push(fn)

/** Brings the log up to now: runs the modules' steps and writes what is queued. */
export async function collect(): Promise<void> {
  await Promise.all(beforeExport.map((fn) => Promise.race([fn().catch(() => undefined), new Promise((r) => setTimeout(r, 3000))])))
  await flush()
}

/** Saves the log as a text file in Downloads and opens Android's share sheet. Resolves false when nothing could be exported (a browser). */
export async function exportLog(): Promise<boolean> {
  await collect()
  if (!IS_APP) return false
  const r = await nativeCall<{ saved?: boolean }>('AppLog.Export', { share: true })
  return !!r?.saved
}

/** The crash that ended the last run, once (the native side forgets it after the first ask). */
export async function lastCrash(): Promise<Crash> {
  if (!IS_APP) return { crashed: false }
  const r = await nativeCall<Crash>('AppLog.Crash')
  return r ?? { crashed: false }
}

/** Detailed place logging is for apps that track places; Bootbox has none, so this only shows the switch's state. */
let started = false

/**
 * An error's message without the values it may quote: text in quotes and runs of four or more digits are masked, because
 * a message can carry what the user typed, and a database error's statement, which holds the values, is left out. The property the engine names ("reading 'uuid'") is code, so it stays.
 */
export function maskValues(text: string): string {
  return text
    .replace(/\bSQL: .*/g, 'SQL left out')
    .replace(/(\((?:reading|setting) )?(["'`“‘])(?:(?!["'`”’]).)*["'`”’]/g, (all, engine) => (engine ? all : '“…”'))
    .replace(/\d{4,}/g, '…')
}

/** How many places of an error's way through the code are kept: enough to leave the framework and reach the app's own. */
const PLACES = 15

/**
 * What an error was, for the log: its name and message (or "no message", its values masked), then up to 15 places it
 * passed through, as file:line:column with the function's name. A bare "Error" says nothing; the places find the code
 * (`npm run trace` turns them into files and lines).
 */
export function describeReason(reason: unknown): string {
  if (reason instanceof Error || (reason && typeof reason === 'object' && 'stack' in reason)) {
    const err = reason as Error
    // a router failure carries its kind and where it was going (a name: never an id)
    const r = reason as { type?: unknown; to?: { name?: unknown }; location?: { name?: unknown; path?: unknown } }
    const target = r.to?.name ?? r.location?.name ?? r.location?.path
    const router = typeof r.type === 'number' ? ` (router failure ${r.type}${target ? `, to ${String(target)}` : ''})` : ''
    const head = `${err.name || 'Error'}: ${maskValues(err.message || 'no message').slice(0, 200)}${router}`
    const places = String(err.stack ?? '')
      .split('\n')
      .map((l) => l.trim())
      .filter((l) => /^at .*:\d+/.test(l) || /@.*:\d+:\d+$/.test(l))
      .slice(0, PLACES)
      .map((l) => l.replace(/^at /, '').replace(/\(?(?:https?|file):\/\/[^)\s]*\/([^/)\s]+)\)?/, '$1'))
    return `${head}${places.length ? ` at ${places.join(' < ')}` : ''}`.slice(0, 1800)
  }
  if (reason === undefined || reason === null || reason === '') return 'unknown'
  return maskValues(typeof reason === 'object' ? Object.prototype.toString.call(reason) : String(reason)).slice(0, 200)
}

/**
 * What the app's own code writes to the console as an error or a warning also goes to the log: a web view's console is
 * lost on a real phone, and Vue reports a screen that failed to draw only there. An object is named by its kind, never
 * written out.
 */
function keepConsole(): void {
  for (const [kind, write] of [['error', appLog.error], ['warn', appLog.warn]] as const) {
    const own = console[kind].bind(console)
    console[kind] = (...args: unknown[]) => {
      own(...args)
      write('console', args.map(describeReason).join(' ').slice(0, 1800))
    }
  }
}

/** Called once at start-up: records JavaScript errors, unhandled rejections and (in the app) the console's errors and warnings, writes the app's own start line, flushes when the page is hidden. */
export function startAppLog(): void {
  if (started) return
  started = true
  if (IS_APP) keepConsole()
  window.addEventListener('error', (e) => appLog.error('js', e.error ? describeReason(e.error) : `${maskValues(e.message)} at ${(e.filename || '').split('/').pop()}:${e.lineno}:${e.colno}`))
  window.addEventListener('unhandledrejection', (e) => appLog.error('js', `Unhandled rejection: ${describeReason(e.reason)}`))
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) void flush()
  })
  // The native side already wrote "start …" with the device; this line adds what only the interface knows.
  appLog.info('app', `interface ${APP_VERSION}${APP_BUILD ? ` (build ${APP_BUILD})` : ''}, ${navigator.language}, ${Intl.DateTimeFormat().resolvedOptions().timeZone}`)
}

/** For tests: forget everything. */
export function resetAppLog(): void {
  queue = []
  memory.length = 0
  started = false
  if (timer !== undefined) clearTimeout(timer)
  timer = undefined
}
