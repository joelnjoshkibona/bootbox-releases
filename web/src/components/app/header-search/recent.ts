/** Recent searches of the global search (prototype `remember`): the last 6 distinct terms, newest first. */
export const RECENT_KEY = 'bootbox-recent-searches'
export const RECENT_MAX = 6
/** Terms shorter than this are not remembered. */
export const RECENT_MIN_LENGTH = 2

/** Reads the saved list, tolerating blocked storage and a damaged value. */
export function readRecent(): string[] {
  try {
    const v = JSON.parse(localStorage.getItem(RECENT_KEY) || '[]')
    return Array.isArray(v) ? v.filter((x): x is string => typeof x === 'string').slice(0, RECENT_MAX) : []
  } catch {
    return []
  }
}

/** Adds a term (trimmed; 2+ characters; moved to the front when already there) and saves; returns the new list. */
export function rememberSearch(term: string, current: string[] = readRecent()): string[] {
  const text = term.trim()
  if (text.length < RECENT_MIN_LENGTH) return current
  const next = [text, ...current.filter((x) => x !== text)].slice(0, RECENT_MAX)
  try {
    localStorage.setItem(RECENT_KEY, JSON.stringify(next))
  } catch {
    /* storage full or blocked: keep the in-memory list */
  }
  return next
}
