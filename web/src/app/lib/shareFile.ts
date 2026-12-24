/**
 * Gives a file to the user: the phone's share list when the browser has one (Chrome and Safari on a phone), else the
 * file is downloaded. It offers WhatsApp, Messages, email, Bluetooth. 'canceled' is the user closing the share list: nothing
 * went wrong, nothing is shown.
 */
export type ShareResult = 'shared' | 'downloaded' | 'canceled'

export async function shareFile(blob: Blob, name: string, title: string): Promise<ShareResult> {
  const file = new File([blob], name, { type: blob.type || 'application/octet-stream' })
  if (typeof navigator.canShare === 'function' && navigator.canShare({ files: [file] })) {
    try {
      await navigator.share({ files: [file], title })
      return 'shared'
    } catch (e) {
      if ((e as { name?: string })?.name === 'AbortError') return 'canceled'
      // the share list refused it: fall through to a download
    }
  }
  downloadFile(blob, name)
  return 'downloaded'
}

/** Saves a blob under a name (an object URL and a link, released after the click). */
export function downloadFile(blob: Blob, name: string) {
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = name
  document.body.appendChild(a)
  a.click()
  a.remove()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}
