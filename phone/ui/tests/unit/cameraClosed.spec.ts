import { afterEach, expect, it, vi } from 'vitest'

vi.mock('@/app/lib/native', () => ({ IS_APP: true }))
vi.mock('@/app/device/permissions', () => ({ requestPermissions: async () => ({ 'android.permission.CAMERA': true }) }))

import { takePhoto } from '@/app/device/photo'
import { scanQr } from '@/app/device/scanner'

/** What nativephp-device-utils sends, spelled as it spells it. */
const send = (event: string, payload: object = {}) =>
  document.dispatchEvent(new CustomEvent('native-event', { detail: { event: `Blutrixx\\DeviceUtils\\Events\\${event}`, payload: JSON.stringify(payload) } }))

afterEach(() => vi.unstubAllGlobals())

it.each([
  ['the camera', () => takePhoto('camera', 300)],
  ['the scanner', () => scanQr(300)],
])('closing %s ends the wait at once, and a camera that failed says so', async (_name, open) => {
  let events: [string, object?][] = [['CaptureCancelled']] // glossary: allow
  vi.stubGlobal('fetch', async () => {
    events.forEach(([event, payload]) => send(event, payload))
    return new Response(JSON.stringify({ started: true }))
  })
  const started = Date.now()
  await expect(open()).resolves.toBeNull()
  expect(Date.now() - started).toBeLessThan(200)

  events = [['CaptureFailed', { reason: 'camera_in_use' }], ['CaptureCancelled']] // glossary: allow
  await expect(open()).rejects.toMatchObject({ code: 'CAMERA_FAILED' })
})
