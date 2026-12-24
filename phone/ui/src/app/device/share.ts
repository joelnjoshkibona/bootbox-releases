import { IS_APP, nativeCall } from '@/app/lib/native'
import { skipNextLock } from '@/app/lock/lock'

/**
 * Gives a file to the user from the file viewer. In the app, Android's own share list through
 * the app's server (the web view cannot hand a file to it: phone/app/Http/Controllers/ShareFileController.php, a PDF or
 * an image); in a browser the device's share list when it has one, else a download. 'canceled' is the user closing it.
 */
export type ShareResult = 'shared' | 'downloaded' | 'canceled' | 'failed'

export async function shareBlob(blob: Blob, name: string, title: string): Promise<ShareResult> {
  if (IS_APP) {
    try {
      const form = new FormData()
      form.append('file', blob, name)
      form.append('title', title)
      const res = await fetch('/app/share-file', { method: 'POST', headers: { Accept: 'application/json' }, body: form })
      return res.ok ? 'shared' : 'failed'
    } catch {
      return 'failed'
    }
  }
  const file = new File([blob], name, { type: blob.type || 'application/octet-stream' })
  if (typeof navigator.canShare === 'function' && navigator.canShare({ files: [file] })) {
    try {
      await navigator.share({ files: [file], title })
      return 'shared'
    } catch (e) {
      if ((e as { name?: string })?.name === 'AbortError') return 'canceled'
    }
  }
  const url = URL.createObjectURL(blob)
  const a = Object.assign(document.createElement('a'), { href: url, download: name })
  document.body.appendChild(a)
  a.click()
  a.remove()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
  return 'downloaded'
}

/**
 * Gives some text to the user (recovery codes): in the app, Android's own share list (the share plugin's Share.Url,
 * which sends its `url` as the text); in a browser the device's share list when it has one. 'failed' when neither
 * is there: the screen offers Copy instead.
 */
export async function shareText(text: string, title: string): Promise<ShareResult> {
  if (IS_APP) {
    skipNextLock() // the share list is the app's own doing, not the user going away
    const r = await nativeCall<{ shared?: boolean }>('Share.Url', { title, text: '', url: text })
    return r?.shared ? 'shared' : 'failed'
  }
  if (typeof navigator.share === 'function') {
    try {
      await navigator.share({ title, text })
      return 'shared'
    } catch (e) {
      return (e as { name?: string })?.name === 'AbortError' ? 'canceled' : 'failed'
    }
  }
  return 'failed'
}

/**
 * Opens a link in the app made for it, outside this one (an otpauth:// link opens the authenticator app with the
 * account filled in): in the app, the system's link opener (the browser plugin's Browser.Open, an Android "view" of the
 * address); false when nothing on the phone opens it. In a browser the link is followed as it is.
 */
export async function openOutside(url: string): Promise<boolean> {
  if (!IS_APP) {
    window.location.assign(url)
    return true
  }
  skipNextLock()
  const r = await nativeCall<{ success?: boolean }>('Browser.Open', { url })
  return !!r?.success
}
