import { useOrgStore } from '@/app/stores/org'
import { router } from '@/app/router'
import { chrome } from './chrome'

/**
 * Moving about (prototype go / back / tab). Addresses are the website's, /{org}/tasks/{uuid}, so a notification's
 * link opens the same page. The four tabs and the drawer's pages are roots (no Back arrow, the menu button instead);
 * every other page is pushed on top of where you were and has Back.
 */
export const TAB_NAMES = ['home', 'notifications'] as const // plus the modules' own tabs (app/modules.ts)

const slug = () => useOrgStore().slug ?? ''
/** /{org}{path}: orgPath('/tasks') */
export const orgPath = (path = '') => `/${slug()}${path}`

export function go(path: string, query?: Record<string, string>) {
  chrome.drawer = false
  chrome.search = false
  return router.push({ path: orgPath(path), query })
}

/** A tab or a drawer page: replaces where you are (no trail of Back arrows behind it). */
export function root(path: string) {
  chrome.drawer = false
  chrome.search = false
  return router.replace(orgPath(path))
}

/** Whether this app has a page at a path inside the organization (not "Not in the app yet"). */
export const hasPage = (path: string) => router.resolve(orgPath(path)).name !== 'page'

/** Back: one step in the history, else up to the page's parent (a pasted link has no history). */
export function back(parent: string = orgPath()) {
  if (window.history.state?.back) router.back()
  else void router.replace(parent)
}
