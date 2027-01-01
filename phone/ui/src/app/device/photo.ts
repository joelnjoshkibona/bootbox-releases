import { IS_APP } from '@/app/lib/native'
import type { PickedFile } from '@/app/data'
import { requestPermissions } from './permissions'

/**
 * a photo from the phone's camera or its gallery, for a media column (nativephp-device-utils' SmartCamera in photo
 * mode: POST /device/photo, then PhotoCaptured with the JPEG as base64). The plugin also keeps it until it is
 * acknowledged, so a photo taken while Android killed the app is not lost; this acknowledges it once the page has
 * it. Resolves null when the user closed the camera; throws when the camera cannot be used.
 *
 * Outside the app (a browser, the tests) both sources open the browser's file chooser instead.
 */
export async function takePhoto(source: 'camera' | 'gallery', timeoutMs = 120_000): Promise<PickedFile | null> {
  if (!IS_APP) return chooseFile('image/*')
  if (source === 'camera') {
    const granted = await requestPermissions(['android.permission.CAMERA']).catch(() => ({}) as Record<string, boolean>)
    if (granted['android.permission.CAMERA'] === false) throw Object.assign(new Error('The camera is not allowed'), { code: 'CAMERA_DENIED' })
  }

  const shot = await new Promise<{ base64: string; mimeType?: string; id?: string } | null>((resolve, reject) => {
    let failure = ''
    const done = (fn: () => void) => {
      clearTimeout(timer)
      document.removeEventListener('native-event', onEvent)
      fn()
    }
    const onEvent = (e: Event) => {
      const detail = (e as CustomEvent).detail
      const name = String(detail?.event ?? '')
      let payload = detail?.payload
      if (typeof payload === 'string') {
        try {
          payload = JSON.parse(payload)
        } catch {
          // keep it as it is
        }
      }
      if (name.endsWith('Events\\PhotoCaptured')) done(() => resolve({ base64: String(payload?.base64 ?? ''), mimeType: payload?.mimeType, id: payload?.id }))
      else if (name.endsWith('Events\\CaptureFailed')) failure = String(payload?.reason ?? 'camera_error')
      // the plugin spells it with two l's; with one the page waits until the time runs out
      else if (name.endsWith('Events\\CaptureCancelled')) // glossary: allow
        done(() => (failure ? reject(Object.assign(new Error(`The camera could not be used: ${failure}`), { code: 'CAMERA_FAILED' })) : resolve(null)))
    }
    const timer = setTimeout(() => done(() => resolve(null)), timeoutMs)
    // listen before asking: the photo can arrive before the request answers
    document.addEventListener('native-event', onEvent)
    fetch('/device/photo', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ source }) })
      .then((r) => r.json())
      .then((data) => {
        if (!data?.started) done(() => reject(Object.assign(new Error(data?.error || 'The camera did not open'), { code: 'NO_CAMERA' })))
      })
      .catch((err) => done(() => reject(err)))
  })
  if (!shot || !shot.base64) return null
  if (shot.id) void fetch('/device/photo/ack', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: shot.id }) }).catch(() => undefined)
  const stamp = new Date().toISOString().replace(/\D/g, '').slice(0, 14)
  return { name: `photo-${stamp}.jpg`, mime: shot.mimeType || 'image/jpeg', base64: shot.base64 }
}

/** Any file from the phone's files (a PDF); in the app and in a browser alike, the system chooser. */
export function chooseFile(accept = '*/*'): Promise<PickedFile | null> {
  return new Promise((resolve) => {
    const input = Object.assign(document.createElement('input'), { type: 'file', accept })
    input.addEventListener('change', () => {
      const file = input.files?.[0]
      if (!file) return resolve(null)
      const reader = new FileReader()
      reader.onload = () => resolve({ name: file.name, mime: file.type || 'application/octet-stream', base64: String(reader.result).split(',')[1] ?? '' })
      reader.onerror = () => resolve(null)
      reader.readAsDataURL(file)
    })
    input.addEventListener('cancel', () => resolve(null))
    input.click()
  })
}
