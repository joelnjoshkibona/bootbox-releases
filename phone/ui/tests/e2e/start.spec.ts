import { execFileSync } from 'node:child_process'
import { readFileSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { APP_ID, expect, ON_EMULATOR, test } from './phone-test'

/*
 * The phone's start. It happens before the web view, so only the screen shows it: screenshots of the emulator while the app
 * starts, the curtain in the product's color and a mark that moves (the light runs round it while the app gets ready),
 * with no gray or white screen before it (one that lasts: a single frame can fall between two screenshots). Then the
 * app grows in from brand/start.json's place: half a second, so it is read inside the app, frame by frame.
 */
const HERE = path.dirname(fileURLToPath(import.meta.url))
const PHONE = path.resolve(HERE, '../../..')
type Color = [number, number, number]
const curtain = (): Color[] => {
  const { light, dark } = JSON.parse(readFileSync(path.join(PHONE, 'brand/splash.json'), 'utf8')) as { light: string; dark: string }
  return [light, dark].map((h) => [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16)) as Color) // what config/mobile-splashscreen.php paints
}

test('the start: the curtain in the product\'s color, a moving mark, and no gray or white screen before it', async ({ page }) => {
  test.skip(!ON_EMULATOR, 'the start is Android\'s own screen: only the emulator has it')
  test.setTimeout(150_000)
  await expect(page.locator('body')).toBeVisible({ timeout: 60_000 }) // the fixture started the app once: this start is not its first

  const adb = (...a: string[]) => execFileSync('adb', ['-s', process.env.ANDROID_SERIAL!, ...a], { maxBuffer: 64 * 1024 * 1024 })
  /** One screenshot as Android gives it (a header, then 4 bytes a pixel); a place on it in parts of the screen. */
  const screenshot = () => {
    const raw = adb('exec-out', 'screencap')
    const [width, height] = [raw.readUInt32LE(0), raw.readUInt32LE(4)]
    const pixels = raw.subarray(raw.length - width * height * 4)
    return (x: number, y: number): Color => {
      const i = (Math.floor(y * height) * width + Math.floor(x * width)) * 4
      return [pixels[i], pixels[i + 1], pixels[i + 2]]
    }
  }
  const near = (a: Color, b: Color) => Math.abs(a[0] - b[0]) + Math.abs(a[1] - b[1]) + Math.abs(a[2] - b[2]) < 30
  const colors = curtain()
  const edges = [[0.03, 0.1], [0.97, 0.9]] as const
  const filled = (shot: ReturnType<typeof screenshot>, c: Color, at: readonly (readonly [number, number])[]) => at.every(([x, y]) => near(shot(x, y), c))

  const before: ReturnType<typeof screenshot>[] = []
  const start: ReturnType<typeof screenshot>[] = []
  // the middle of the screen: the mark moves when it is not one picture
  const middle = (shot: ReturnType<typeof screenshot>) => Array.from({ length: 900 }, (_, i) => shot(0.35 + (i % 30) * 0.01, 0.42 + Math.floor(i / 30) * 0.005).join()).join(' ')
  const pictures = () => new Set(start.map(middle)).size
  // A busy computer takes few screenshots of one start, so up to three starts are looked at together; each shows the curtain.
  for (let starts = 1; starts <= 3 && (start.length <= 3 || pictures() <= 2); starts++) {
    const had = start.length
    adb('shell', 'am', 'force-stop', APP_ID)
    adb('shell', 'am', 'start', '-n', `${APP_ID}/com.nativephp.mobile.ui.MainActivity`)
    for (const until = Date.now() + 20_000; Date.now() < until; ) {
      const shot = screenshot()
      if (colors.some((c) => filled(shot, c, edges))) start.push(shot)
      else if (start.length > had) break // the curtain is over
      else before.push(shot)
    }
    expect(start.length, `start ${starts} shows the curtain`).toBeGreaterThan(had)
  }
  expect(start.length, 'the curtain shows').toBeGreaterThan(3)
  expect(pictures(), 'the mark moves').toBeGreaterThan(2)
  const plain: Color[] = [[18, 18, 18], [31, 31, 31], [255, 255, 255]]
  expect(before.filter((shot) => plain.some((c) => filled(shot, c, [...edges, [0.5, 0.5]]))).length, 'no gray or white launch screen').toBe(0)
})

test('the app grows in from where the product chose, and the curtain is gone', async ({ page }) => {
  // the circle's size at every frame while the curtain opens (SplashOpen, --open-r)
  await page.addInitScript(() => {
    const seen: { at: string; radii: number[]; gone: boolean } = { at: '', radii: [], gone: false }
    ;(window as unknown as { __opening: typeof seen }).__opening = seen
    const look = () => {
      const curtain = document.querySelector('.splash-open')
      if (curtain?.classList.contains('is-opening')) {
        const style = getComputedStyle(curtain)
        seen.at = style.getPropertyValue('--splash-open-at').trim()
        seen.radii.push(Math.round(parseFloat(style.getPropertyValue('--open-r'))))
      } else if (seen.radii.length) seen.gone = !curtain
      if (!seen.gone) requestAnimationFrame(look)
    }
    requestAnimationFrame(look)
  })
  await page.goto('/login')
  const opening = () => page.evaluate(() => (window as unknown as { __opening: { at: string; radii: number[]; gone: boolean } }).__opening)
  await expect.poll(async () => (await opening()).gone, { timeout: 30_000 }).toBe(true)
  const { at, radii } = await opening()
  expect(at).toBe(/--splash-open-at: (\d+% \d+%)/.exec(readFileSync(path.join(PHONE, 'brand/brand.css'), 'utf8'))![1])
  expect(radii).toEqual([...radii].sort((a, b) => a - b)) // it only grows
  expect(new Set(radii).size, 'it is seen growing').toBeGreaterThan(2)
})
