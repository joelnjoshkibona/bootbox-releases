/** the editor's own file, fetched once; a failed fetch is forgotten so the next call tries again. */
let editor: Promise<typeof import('@/components/app/rich-text/editor')> | null = null

export function loadEditor(): Promise<typeof import('@/components/app/rich-text/editor')> {
  editor ??= import('@/components/app/rich-text/editor').catch((e) => {
    editor = null
    throw e
  })
  return editor
}

/**
 * Fetches the editor a few seconds after the page has loaded, when the browser is idle, so it is there before a form
 * needs it (and still there offline) without competing with the first screen's own requests.
 */
export function prefetchEditor(delayMs = 5000) {
  if (typeof window === 'undefined') return
  const fetchIt = () => void loadEditor().catch(() => {})
  const go = () =>
    setTimeout(() => ('requestIdleCallback' in window ? window.requestIdleCallback(fetchIt, { timeout: 10_000 }) : fetchIt()), delayMs)
  if (document.readyState === 'complete') go()
  else window.addEventListener('load', go, { once: true })
}
