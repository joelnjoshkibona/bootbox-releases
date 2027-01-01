import { IS_APP } from '@/app/lib/native'
import { requestPermissions } from './permissions'

/**
 * Scans one QR code with the phone's camera (nativephp-device-utils' SmartCamera, ML Kit; POST /device/scan). Answers
 * the code's text, or null when the user closed the scanner. Throws when the camera cannot be used (refused, in use)
 * or nothing was read in time.
 *
 * NativePHP's own Scanner.Scan is a separate plugin the shell does not include; calling it fails at once, so a product
 * scans through this.
 */
export async function scanQr(timeoutMs = 90_000): Promise<string | null> {
  if (!IS_APP) throw new Error('No camera outside the app')
  const granted = await requestPermissions(['android.permission.CAMERA']).catch(() => ({}) as Record<string, boolean>)
  if (granted['android.permission.CAMERA'] === false) throw Object.assign(new Error('The camera is not allowed'), { code: 'CAMERA_DENIED' })

  return new Promise<string | null>((resolve, reject) => {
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
      if (name.endsWith('Events\\ScanResult')) done(() => resolve(String(payload?.value ?? '')))
      else if (name.endsWith('Events\\CaptureFailed')) failure = String(payload?.reason ?? 'camera_error')
      // the plugin spells it with two l's; with one the page waits until the time runs out
      else if (name.endsWith('Events\\CaptureCancelled')) // glossary: allow
        done(() => (failure ? reject(Object.assign(new Error(`The camera could not be used: ${failure}`), { code: 'CAMERA_FAILED' })) : resolve(null)))
    }
    const timer = setTimeout(() => done(() => reject(Object.assign(new Error('Nothing was scanned'), { code: 'SCAN_TIMEOUT' }))), timeoutMs)
    // listen before asking: the result can arrive before the request answers
    document.addEventListener('native-event', onEvent)
    fetch('/device/scan', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ autoClose: true }) })
      .then((r) => r.json())
      .then((data) => {
        if (!data?.started) done(() => reject(Object.assign(new Error(data?.error || 'The scanner did not open'), { code: 'NO_SCANNER' })))
      })
      .catch((err) => done(() => reject(err)))
  })
}
