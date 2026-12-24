/**
 * Android runtime permissions through nativephp-device-utils: POST /device/request-permissions with an id, then the
 * result arrives as the `Blutrixx\DeviceUtils\Events\PermissionsResult` native event carrying the same id. The listener is
 * attached before the request, because the event can come back faster than the request's own answer.
 */
export type PermissionResults = Record<string, boolean>

export function requestPermissions(permissions: string[], timeoutMs = 60_000): Promise<PermissionResults> {
  const id = `perm-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`
  return new Promise<PermissionResults>((resolve, reject) => {
    const onEvent = (e: Event) => {
      const detail = (e as CustomEvent).detail as { event?: string; payload?: unknown } | undefined
      if (!detail?.event?.endsWith('Events\\PermissionsResult')) return
      let payload = detail.payload as { id?: string; results?: PermissionResults } | string | undefined
      if (typeof payload === 'string') {
        try {
          payload = JSON.parse(payload) as { id?: string; results?: PermissionResults }
        } catch {
          return
        }
      }
      if (payload?.id !== id) return
      done()
      resolve(payload.results ?? {})
    }
    const timer = setTimeout(() => {
      done()
      reject(new Error(`no permission result within ${timeoutMs} ms`))
    }, timeoutMs)
    const done = () => {
      clearTimeout(timer)
      document.removeEventListener('native-event', onEvent)
    }
    document.addEventListener('native-event', onEvent)
    fetch('/device/request-permissions', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ id, permissions }) })
      .then((res) => {
        if (!res.ok) throw new Error(`request-permissions answered ${res.status}`)
      })
      .catch((err: Error) => {
        done()
        reject(err)
      })
  })
}
