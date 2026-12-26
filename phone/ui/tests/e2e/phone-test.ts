import { _android, expect, test as base, type AndroidDevice, type Locator, type Page } from '@playwright/test'
import { readFileSync } from 'node:fs'
// the test API's port, as web/tests/e2e/env.ts has it (not imported: a phone-only product has no web/)
const API_PORT = Number(process.env.E2E_API_PORT ?? 8121)

/*
 * The phone specs' `test`. In a browser (playwright.config.ts) it is Playwright's own. On an emulator
 * (playwright.emulator.config.ts, E2E_EMULATOR=1) `page` is the installed app's WebView (scripts/emulator-build.sh):
 * before each test the app's data is cleared (as a fresh browser context would be: its sign-in, its own database) and it
 * is started; a path given to page.goto opens in the app's own server, as it does in the app.
 */
export { expect } from '@playwright/test'
export type { Page } from '@playwright/test'

export const ON_EMULATOR = process.env.E2E_EMULATOR === '1'
/** The installed app: the id the build used (phone/.env's NATIVEPHP_APP_ID, as scripts/emulator-build.sh reads it). */
function builtAppId(): string {
  try {
    const line = /^NATIVEPHP_APP_ID=(.*)$/m.exec(readFileSync(new URL('../../../.env', import.meta.url), 'utf8'))
    return line ? line[1].trim().replace(/^["']|["']$/g, '') : ''
  } catch {
    return ''
  }
}
export const APP_ID = process.env.E2E_APP_ID || builtAppId() || 'com.blutrixx.bootbox'
const APP_ORIGIN = 'http://127.0.0.1' // the app's own Laravel, as the WebView sees it (APP_URL)

/** The folder the run's API database is in (web/tests/e2e/.run/<it>-<mode>), for a spec that writes to it directly. */
export const RUN_PREFIX = ON_EMULATOR ? 'emulator' : 'phone'

let device: AndroidDevice | null = null
const FIRST_START = 120_000

/** Starts the app (already stopped) and gives its WebView's page. */
async function launch(d: AndroidDevice): Promise<Page> {
  await d.shell(`am start -W -n ${APP_ID}/com.nativephp.mobile.ui.MainActivity`)
  // a first start unpacks the app and loads PHP seven times (NativePHP's setup commands); an x86 emulator translates the ARM
  // PHP and needs about 50 s for it, a phone a few: closing it sooner cuts the setup short
  let webView = await d.webView({ pkg: APP_ID }, { timeout: FIRST_START }).catch(() => null)
  if (!webView) {
    // seen once in a release check (the WebView never came, no cause known): keep what the phone showed and said, then
    // start the app once more; a second miss fails as before
    const info = base.info()
    const shot = info.outputPath('no-webview.png')
    await d.screenshot({ path: shot })
    await info.attach('no-webview', { path: shot, contentType: 'image/png' })
    await info.attach('no-webview-logcat', { body: (await d.shell('logcat -d -t 400')).toString(), contentType: 'text/plain' })
    info.annotations.push({ type: 'retried', description: `the app's WebView did not appear in ${FIRST_START / 1000} s; the app was started again` })
    console.warn(`[phone-test] ${info.title}: no WebView in ${FIRST_START / 1000} s, starting the app again (screenshot and logcat attached)`)
    await d.shell(`am force-stop ${APP_ID}`)
    await d.shell(`am start -W -n ${APP_ID}/com.nativephp.mobile.ui.MainActivity`)
    webView = await d.webView({ pkg: APP_ID }, { timeout: 60_000 })
  }
  const page: Page = await webView.page()
  await page.waitForLoadState()
  const goto = page.goto.bind(page)
  page.goto = (url, options) => goto(url.startsWith('/') ? APP_ORIGIN + url : url, options)
  return page
}

/**
 * A cold start: the app closed and opened again. On the emulator it is that (the process is stopped; its data stays);
 * in a browser, a reload. Use the page it gives from then on.
 */
export async function coldStart(page: Page): Promise<Page> {
  if (!device) {
    await page.reload()
    return page
  }
  await device.shell(`am force-stop ${APP_ID}`)
  return launch(device)
}

/*
 * No signal: every call to the API fails as with no network, the phone's own server (/api/local) still answers. The API
 * is matched by its port: the app calls it as localhost (adb reverse), a browser as 127.0.0.1.
 */
const toApi = (url: URL) => url.port === String(API_PORT + 10)
const cut = (route: { abort: (code: string) => Promise<void> }) => route.abort('internetdisconnected')
export const noSignal = (page: Page) => page.route(toApi, cut)
export const signal = (page: Page) => page.unroute(toApi, cut)

/**
 * Sync now (sync mode), and wait until it is over: the feed answered (so this run really pulled: "nothing waiting" may
 * show before it starts) and the button is back (what came is on the phone).
 */
export async function syncNow(page: Page): Promise<void> {
  const pulled = page.waitForResponse((r) => r.url().includes('/api/sync/changes'), { timeout: 30_000 })
  await page.getByRole('button', { name: 'Sync now' }).click()
  await pulled
  await expect(page.getByRole('button', { name: 'Sync now' })).toBeEnabled({ timeout: 30_000 })
}

/**
 * A finger's tap. On the emulator a real touch on the screen (adb), where Playwright's own click would refuse: with the
 * keyboard up its check before a click sees a sheet's backdrop over the sheet's footer, though a finger reaches the
 * button (tried on the emulator). In a browser, a click.
 */
/**
 * Closes the keyboard as a user does before choosing from a picker (the field loses focus): with it up, the form
 * under it is short and the next field can sit beneath the Save bar, where a click lands on the bar. NativePHP marks
 * the body `keyboard-visible` while it is up.
 */
export async function closeKeyboard(page: Page): Promise<void> {
  await page.evaluate(() => (document.activeElement as HTMLElement | null)?.blur())
  if (ON_EMULATOR) await page.waitForFunction(() => !document.body.classList.contains('keyboard-visible'), null, { timeout: 5_000 })
}

export async function tap(target: Locator): Promise<void> {
  if (!device) return target.click()
  await target.scrollIntoViewIfNeeded()
  // a finger lands where the element is now: while the keyboard opens or closes the page moves under it, so wait until
  // the element has stood still for a moment (a tap measured mid-move lands on something else)
  let box = await target.boundingBox()
  for (let still = 0, i = 0; still < 2 && i < 30; i++) {
    await target.page().waitForTimeout(80)
    const now = await target.boundingBox()
    still = box && now && Math.abs(now.x - box.x) < 0.5 && Math.abs(now.y - box.y) < 0.5 ? still + 1 : 0
    box = now
  }
  if (!box) throw new Error('tap(): the element is not on the screen')
  const dpr = await target.page().evaluate(() => devicePixelRatio)
  // the app draws edge to edge: its WebView starts at the screen's top left
  await device.shell(`input tap ${Math.round((box.x + box.width / 2) * dpr)} ${Math.round((box.y + box.height / 2) * dpr)}`)
}

/** On the emulator: waits for text on Android's own screen (a share sheet, a permission prompt), outside the WebView. */
export async function nativeText(text: string, timeout = 15_000): Promise<void> {
  if (!device) throw new Error('nativeText() is for the emulator')
  // Android's own view of the screen (no driver app needed on the phone)
  const until = Date.now() + timeout
  for (;;) {
    const screen = (await device.shell('uiautomator dump /sdcard/bootbox-screen.xml >/dev/null && cat /sdcard/bootbox-screen.xml')).toString()
    if (screen.includes(text)) return
    if (Date.now() > until) throw new Error(`"${text}" never showed on the phone's screen`)
    await new Promise((r) => setTimeout(r, 500))
  }
}

/** A control on Android's own screen, as nativeTap() sees it: what it says and where it is (pixels). */
export interface NativeNode {
  said: string[]
  clickable: boolean
  box: { left: number; top: number; right: number; bottom: number }
}

/**
 * On the emulator: taps a control on Android's own screen (a permission prompt, the camera's shutter), found by its
 * text, content description or resource id (uiautomator), or by a test on the control, as a finger would. Waits for it.
 */
export async function nativeTap(label: string | RegExp | ((node: NativeNode, screen: { width: number; height: number }) => boolean), timeout = 15_000): Promise<void> {
  if (!device) throw new Error('nativeTap() is for the emulator')
  const until = Date.now() + timeout
  for (;;) {
    const screen = (await device.shell('uiautomator dump /sdcard/bootbox-screen.xml >/dev/null && cat /sdcard/bootbox-screen.xml')).toString()
    const nodes: NativeNode[] = (screen.match(/<node [^>]*>/g) ?? []).flatMap((node) => {
      const b = /bounds="\[(\d+),(\d+)\]\[(\d+),(\d+)\]"/.exec(node)
      return b ? [{ said: [...node.matchAll(/(?:text|content-desc|resource-id)="([^"]*)"/g)].map((m) => m[1]), clickable: /clickable="true"/.test(node), box: { left: +b[1], top: +b[2], right: +b[3], bottom: +b[4] } }] : []
    })
    const whole = { width: Math.max(...nodes.map((n) => n.box.right), 1), height: Math.max(...nodes.map((n) => n.box.bottom), 1) }
    const hit = nodes.find((n) => (typeof label === 'function' ? label(n, whole) : n.said.some((v) => (typeof label === 'string' ? v === label : label.test(v)))))
    if (hit) {
      await device.shell(`input tap ${Math.round((hit.box.left + hit.box.right) / 2)} ${Math.round((hit.box.top + hit.box.bottom) / 2)}`)
      return
    }
    if (Date.now() > until) throw new Error(`nothing on the phone's screen says ${label}`)
    await new Promise((r) => setTimeout(r, 500))
  }
}

/** On the emulator: the phone's Back button (closes a native sheet, as a user would). */
export async function pressBack(): Promise<void> {
  if (!device) throw new Error('pressBack() is for the emulator')
  await device.shell('input keyevent KEYCODE_BACK')
}

const emulator = base.extend<object, { device: AndroidDevice }>({
  device: [
    async ({}, use) => {
      // the device the config chose (ANDROID_SERIAL: an emulator unless named), never simply the first one connected
      const serial = process.env.ANDROID_SERIAL
      const d = (await _android.devices()).find((x) => (serial ? x.serial() === serial : x.serial().startsWith('emulator-')))
      if (!d) throw new Error(`No ${serial ?? 'emulator'} is connected (adb devices).`)
      // the keyboard's stylus handwriting greets a first use with a full-screen "Try out your stylus" over the app, which
      // takes the next taps: it is off on the test phone
      await d.shell('settings put secure stylus_handwriting_enabled 0')
      device = d
      await use(d)
      device = null
      await d.close()
    },
    { scope: 'worker' },
  ],
  page: async ({ device: d }, use, testInfo) => {
    await d.shell(`am force-stop ${APP_ID}`)
    await d.shell(`pm clear ${APP_ID}`)
    await use(await launch(d))
    if (testInfo.status !== testInfo.expectedStatus) {
      // Playwright's own failure screenshot does not reach a WebView: the phone's screen as it was
      const file = testInfo.outputPath('phone.png')
      await d.screenshot({ path: file })
      await testInfo.attach('phone', { path: file, contentType: 'image/png' })
    }
    await d.shell(`am force-stop ${APP_ID}`)
  },
})

export const test = ON_EMULATOR ? (emulator as unknown as typeof base) : base

/**
 * On the emulator: takes a photo with the app's camera (SmartCamera), from the moment it is opening: allows the camera
 * when Android asks, then presses the shutter (the camera's own button at the bottom center, which has no label).
 */
export async function shootPhoto(): Promise<void> {
  await nativeTap('While using the app', 8_000).catch(() => undefined) // asked once per install
  await nativeTap((n, s) => n.clickable && n.box.top > s.height * 0.75 && Math.abs((n.box.left + n.box.right) / 2 - s.width / 2) < s.width * 0.1)
}


/** What a screen's lists cut or push out of place: text ending in "…" or clamped, text out of its box, and sideways scroll. */
export interface CutText {
  cut: string[]
  over: string[]
  wide: string[]
  sideways: string[]
}

/**
 * Lists never cut text: everything on the screen but its one-line bars (the top bar, a sheet or dialog with its title)
 * is checked. A chip strip (`overflow-x-auto`) may scroll sideways in its own row; nothing else may.
 */
export async function cutText(page: Page): Promise<CutText> {
  return page.evaluate(() => {
    const out = { cut: [] as string[], over: [] as string[], wide: [] as string[], sideways: [] as string[] }
    const edge = document.documentElement.clientWidth
    const say = (e: Element) => (e.textContent ?? '').trim().replace(/\s+/g, ' ').slice(0, 50)
    for (const e of document.body.querySelectorAll<HTMLElement>('*')) {
      if (e.closest('header, [role=dialog]')) continue
      const cs = getComputedStyle(e)
      const box = e.getBoundingClientRect()
      if (cs.display === 'none' || cs.visibility === 'hidden' || box.width <= 1) continue // hidden, or only for a screen reader
      if (/(auto|scroll)/.test(cs.overflowX) && !e.classList.contains('overflow-x-auto') && e.scrollWidth > e.clientWidth + 1) out.sideways.push(say(e))
      if (![...e.childNodes].some((n) => n.nodeType === Node.TEXT_NODE && n.textContent?.trim())) continue
      if (cs.textOverflow === 'ellipsis' || (cs.webkitLineClamp && cs.webkitLineClamp !== 'none')) out.cut.push(say(e))
      if (cs.display !== 'inline' && e.scrollWidth > e.clientWidth + 1) out.over.push(say(e))
      if (box.right > edge + 1 && !e.closest('.overflow-x-auto')) out.wide.push(`${say(e)} +${Math.round(box.right - edge)}px`)
    }
    if (document.documentElement.scrollWidth > edge + 1) out.sideways.push('the page')
    return out
  })
}
