export type CodeLanguage = 'json' | 'text' | 'trace'

/** json for objects and arrays, text for everything else, unless the caller names one. */
export function resolveLanguage(value: unknown, language?: CodeLanguage): CodeLanguage {
  return language ?? (value !== null && typeof value === 'object' ? 'json' : 'text')
}

/** The text a block shows and copies. Objects are pretty-printed (2 spaces); a string in json mode is pretty-printed when it parses. */
export function toCodeText(value: unknown, language?: CodeLanguage): string {
  if (value === undefined || value === null || value === '') return ''
  const lang = resolveLanguage(value, language)
  if (typeof value === 'string') {
    if (lang !== 'json') return value
    try {
      return JSON.stringify(JSON.parse(value), null, 2)
    } catch {
      return value
    }
  }
  try {
    return JSON.stringify(value, null, 2) ?? String(value)
  } catch {
    return String(value)
  }
}

/** A stack-trace frame that lives in vendor/ (framework and packages) rather than in the app. */
export function isVendorFrame(line: string): boolean {
  return /(^|[\s/\\])vendor[/\\]/.test(line)
}
